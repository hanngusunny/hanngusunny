<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseMonthlyEvaluation;
use App\Models\User;
use App\Models\ZaloZnsLog;
use App\Support\HtmlContent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ZaloZnsEvaluationService
{
    private const CACHE_ACCESS_TOKEN_KEY = 'sunny_zalo_oa_access_token';
    private const CACHE_REFRESH_TOKEN_KEY = 'sunny_zalo_oa_refresh_token';

    /**
     * Normalize Vietnamese phone numbers to Zalo ZNS format (84xxxxxxxxx).
     */
    public function normalizePhone(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($raw ?? ''));
        if (! is_string($digits) || $digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '84'.substr($digits, 1);
        }

        if (str_starts_with($digits, '84') && strlen($digits) === 11) {
            return $digits;
        }

        if (strlen($digits) === 9 && preg_match('/^[35789]/', $digits) === 1) {
            return '84'.$digits;
        }

        return '';
    }

    /**
     * Send a weekly evaluation ZNS message to the student's phone number and record a log entry.
     *
     * @return array{status: string, message: string, log: ?ZaloZnsLog}
     */
    public function sendWeeklyEvaluation(
        Course $course,
        User $student,
        ?User $teacher,
        CourseMonthlyEvaluation $evaluation,
        string $weekTitle,
        string $weekRange = ''
    ): array {
        $config = (array) config('services.zalo_zns', []);
        $enabled = (bool) ($config['enabled'] ?? false);
        $templateId = trim((string) ($config['template_id'] ?? ''));
        $phone = $this->normalizePhone($student->phone);

        $templateData = $this->buildTemplateData($course, $student, $teacher, $evaluation, $weekTitle, $weekRange);

        if (! $enabled) {
            return $this->recordResult($course, $student, $teacher, $evaluation, $phone, $templateId, ZaloZnsLog::STATUS_SKIPPED, null, null, 'Chưa bật tích hợp Zalo ZNS (ZALO_ZNS_ENABLED=false).', $templateData, null);
        }

        if ($templateId === '') {
            return $this->recordResult($course, $student, $teacher, $evaluation, $phone, $templateId, ZaloZnsLog::STATUS_SKIPPED, null, null, 'Chưa cấu hình Template ID Zalo ZNS.', $templateData, null);
        }

        if ($phone === '') {
            return $this->recordResult($course, $student, $teacher, $evaluation, '', $templateId, ZaloZnsLog::STATUS_SKIPPED, null, null, 'Học viên chưa có số điện thoại hợp lệ để gửi Zalo.', $templateData, null);
        }

        $accessToken = $this->resolveAccessToken($config);
        if ($accessToken === '') {
            return $this->recordResult($course, $student, $teacher, $evaluation, $phone, $templateId, ZaloZnsLog::STATUS_SKIPPED, null, null, 'Chưa cấu hình Zalo OA Access Token.', $templateData, null);
        }

        $trackingId = sprintf('eval_%d_%d', (int) $evaluation->id, time());
        $result = $this->dispatchZnsRequest($config, $accessToken, $phone, $templateId, $templateData, $trackingId);

        // Retry once with refreshed OA token if Zalo reports expired/invalid token (-216 / -124)
        if (! $result['ok'] && in_array((int) ($result['error_code'] ?? 0), [-216, -124], true)) {
            $newToken = $this->refreshAccessToken($config);
            if ($newToken !== '') {
                $result = $this->dispatchZnsRequest($config, $newToken, $phone, $templateId, $templateData, $trackingId);
            }
        }

        if ($result['ok']) {
            return $this->recordResult(
                $course,
                $student,
                $teacher,
                $evaluation,
                $phone,
                $templateId,
                ZaloZnsLog::STATUS_SENT,
                $result['msg_id'],
                0,
                null,
                $templateData,
                $result['raw_response']
            );
        }

        return $this->recordResult(
            $course,
            $student,
            $teacher,
            $evaluation,
            $phone,
            $templateId,
            ZaloZnsLog::STATUS_FAILED,
            null,
            $result['error_code'],
            $result['error_message'] ?: 'Không thể gửi tin nhắn Zalo ZNS.',
            $templateData,
            $result['raw_response']
        );
    }

    /**
     * @return array<string, string>
     */
    public function buildTemplateData(
        Course $course,
        User $student,
        ?User $teacher,
        CourseMonthlyEvaluation $evaluation,
        string $weekTitle,
        string $weekRange = ''
    ): array {
        $scoreLabels = CourseMonthlyEvaluation::scoreLabels();
        $plainComment = trim(HtmlContent::plain((string) ($evaluation->comment ?? '')));
        if ($plainComment === '') {
            $plainComment = 'Giáo viên đã hoàn tất đánh giá tuần học.';
        }
        if (mb_strlen($plainComment, 'UTF-8') > 200) {
            $plainComment = rtrim(mb_substr($plainComment, 0, 197, 'UTF-8')).'...';
        }

        $weekDisplay = trim($weekTitle);
        if ($weekRange !== '' && ! str_contains($weekDisplay, $weekRange)) {
            $weekDisplay .= " ({$weekRange})";
        }

        return [
            'student_name' => mb_substr(trim((string) $student->name), 0, 60, 'UTF-8'),
            'course_name' => mb_substr(trim((string) $course->title), 0, 80, 'UTF-8'),
            'week_title' => mb_substr($weekDisplay, 0, 80, 'UTF-8'),
            'attitude' => (string) ($scoreLabels[(int) ($evaluation->score_attitude ?? 0)] ?? '—'),
            'homework' => (string) ($scoreLabels[(int) ($evaluation->score_progress ?? 0)] ?? '—'),
            'attendance' => (string) ($scoreLabels[(int) ($evaluation->score_participation ?? 0)] ?? '—'),
            'comment' => $plainComment,
            'teacher_name' => mb_substr(trim((string) ($teacher?->name ?: 'Giáo viên Sunny')), 0, 60, 'UTF-8'),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, string>  $templateData
     * @return array{ok: bool, msg_id: ?string, error_code: ?int, error_message: ?string, raw_response: ?array<string, mixed>}
     */
    private function dispatchZnsRequest(
        array $config,
        string $accessToken,
        string $phone,
        string $templateId,
        array $templateData,
        string $trackingId
    ): array {
        $endpoint = (string) ($config['endpoint'] ?? 'https://business.openapi.zalo.me/message/template');
        $timeout = max(3, (int) ($config['timeout'] ?? 10));

        $body = [
            'phone' => $phone,
            'template_id' => $templateId,
            'template_data' => $templateData,
            'tracking_id' => $trackingId,
        ];

        $mode = trim((string) ($config['mode'] ?? ''));
        if ($mode !== '') {
            $body['mode'] = $mode;
        }

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'access_token' => $accessToken,
                    'Content-Type' => 'application/json',
                ])
                ->post($endpoint, $body);

            $json = $response->json();
            if (! is_array($json)) {
                return [
                    'ok' => false,
                    'msg_id' => null,
                    'error_code' => $response->status(),
                    'error_message' => 'Phản hồi từ Zalo ZNS không hợp lệ (HTTP '.$response->status().').',
                    'raw_response' => ['http_status' => $response->status(), 'body' => mb_substr((string) $response->body(), 0, 500)],
                ];
            }

            $errCode = isset($json['error']) ? (int) $json['error'] : -1;
            if ($response->successful() && $errCode === 0) {
                $msgId = isset($json['data']['msg_id']) ? (string) $json['data']['msg_id'] : null;

                return [
                    'ok' => true,
                    'msg_id' => $msgId,
                    'error_code' => 0,
                    'error_message' => null,
                    'raw_response' => $json,
                ];
            }

            return [
                'ok' => false,
                'msg_id' => null,
                'error_code' => $errCode,
                'error_message' => trim((string) ($json['message'] ?? 'Zalo ZNS trả về lỗi #'.$errCode)),
                'raw_response' => $json,
            ];
        } catch (\Throwable $e) {
            Log::warning('Zalo ZNS request failed', [
                'phone' => $phone,
                'template_id' => $templateId,
                'exception' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'msg_id' => null,
                'error_code' => -1,
                'error_message' => 'Lỗi kết nối Zalo ZNS: '.$e->getMessage(),
                'raw_response' => null,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function resolveAccessToken(array $config): string
    {
        $cached = trim((string) Cache::get(self::CACHE_ACCESS_TOKEN_KEY, ''));
        if ($cached !== '') {
            return $cached;
        }

        $configured = trim((string) ($config['access_token'] ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        return $this->refreshAccessToken($config);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function refreshAccessToken(array $config): string
    {
        $appId = trim((string) ($config['app_id'] ?? ''));
        $secretKey = trim((string) ($config['secret_key'] ?? ''));
        $refreshToken = trim((string) Cache::get(self::CACHE_REFRESH_TOKEN_KEY, ''))
            ?: trim((string) ($config['refresh_token'] ?? ''));

        if ($appId === '' || $secretKey === '' || $refreshToken === '') {
            return '';
        }

        $oauthEndpoint = (string) ($config['oauth_endpoint'] ?? 'https://oauth.zaloapp.com/v4/oa/access_token');
        $timeout = max(3, (int) ($config['timeout'] ?? 10));

        try {
            $response = Http::timeout($timeout)
                ->asForm()
                ->withHeaders(['secret_key' => $secretKey])
                ->post($oauthEndpoint, [
                    'refresh_token' => $refreshToken,
                    'app_id' => $appId,
                    'grant_type' => 'refresh_token',
                ]);

            $json = $response->json();
            if (! is_array($json) || empty($json['access_token'])) {
                Log::warning('Zalo OA token refresh failed', ['response' => $json]);

                return '';
            }

            $newAccess = trim((string) $json['access_token']);
            $expiresIn = max(300, (int) ($json['expires_in'] ?? 86400) - 300);
            Cache::put(self::CACHE_ACCESS_TOKEN_KEY, $newAccess, now()->addSeconds($expiresIn));

            if (! empty($json['refresh_token'])) {
                Cache::put(self::CACHE_REFRESH_TOKEN_KEY, trim((string) $json['refresh_token']), now()->addDays(85));
            }

            return $newAccess;
        } catch (\Throwable $e) {
            Log::warning('Zalo OA token refresh exception', ['exception' => $e->getMessage()]);

            return '';
        }
    }

    /**
     * @param  array<string, string>  $templateData
     * @param  array<string, mixed>|null  $rawResponse
     * @return array{status: string, message: string, log: ?ZaloZnsLog}
     */
    private function recordResult(
        Course $course,
        User $student,
        ?User $teacher,
        CourseMonthlyEvaluation $evaluation,
        string $phone,
        string $templateId,
        string $status,
        ?string $msgId,
        ?int $errorCode,
        ?string $errorMessage,
        array $templateData,
        ?array $rawResponse
    ): array {
        $log = null;

        if (ZaloZnsLog::tableReady()) {
            $log = ZaloZnsLog::query()->create([
                'course_id' => (int) $course->id,
                'user_id' => (int) $student->id,
                'teacher_id' => $teacher ? (int) $teacher->id : null,
                'evaluation_id' => (int) $evaluation->id,
                'eval_period' => (string) $evaluation->eval_month,
                'phone' => $phone,
                'template_id' => $templateId !== '' ? $templateId : null,
                'status' => $status,
                'msg_id' => $msgId,
                'error_code' => $errorCode,
                'error_message' => $errorMessage !== null ? mb_substr($errorMessage, 0, 500, 'UTF-8') : null,
                'payload_json' => json_encode($templateData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'response_json' => $rawResponse !== null ? json_encode($rawResponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'sent_at' => $status === ZaloZnsLog::STATUS_SENT ? now() : null,
            ]);
        }

        $summaryMsg = match ($status) {
            ZaloZnsLog::STATUS_SENT => 'Đã gửi tin nhắn Zalo cho học sinh.',
            ZaloZnsLog::STATUS_FAILED => 'Gửi Zalo thất bại: '.($errorMessage ?: 'Lỗi không xác định.'),
            default => $errorMessage ?: 'Chưa gửi Zalo.',
        };

        return [
            'status' => $status,
            'message' => $summaryMsg,
            'log' => $log,
        ];
    }
}
