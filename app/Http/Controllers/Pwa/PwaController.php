<?php

namespace App\Http\Controllers\Pwa;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\CourseMember;
use App\Models\CourseSession;
use App\Models\CourseSessionAttendance;
use App\Models\OnlineRoom;
use App\Models\OnlineRoomParticipant;
use App\Models\User;
use App\Services\ClassroomService;
use App\Services\OnlineRoomService;
use App\Services\PwaCourseService;
use App\Services\StudentCourseNavService;
use App\Services\StudentSessionCatalogService;
use App\Services\UserActivityService;
use App\Support\ClassroomConfig;
use App\Support\PwaClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PwaController extends Controller
{
    public function __construct(
        private ClassroomService $classroom,
        private OnlineRoomService $rooms,
        private StudentSessionCatalogService $catalog,
        private StudentCourseNavService $studentNav,
        private ClassroomConfig $config,
    ) {
    }

    public function loginForm(Request $request): RedirectResponse
    {
        PwaClient::clear($request);

        if (Auth::check()) {
            return redirect()->to(Auth::user()->homePath());
        }

        return redirect()->route('login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $user = User::findByLogin($request->string('login')->trim()->toString());

        if (! $user || ! Auth::getProvider()->validateCredentials($user, [
            'password' => $request->string('password')->toString(),
        ])) {
            return redirect()->route('login')
                ->withInput($request->only('login', 'remember'))
                ->with('error', 'Số điện thoại hoặc mật khẩu không đúng.');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        app(UserActivityService::class)->startLoginSession($user, $request);
        PwaClient::clear($request);

        return redirect()->intended($user->homePath());
    }

    public function home(Request $request): RedirectResponse
    {
        PwaClient::clear($request);

        return redirect()->to($request->user()->homePath());
    }

    public function courses(Request $request): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if ($user->isLearner()) {
            return redirect()->to($this->studentNav->dashboardUrlForStudent((int) $user->id));
        }

        if ($user->isTeacher()) {
            return redirect()->route('teacher.course.index');
        }

        if ($user->canAdmin(\App\Support\AdminPermission::COURSES_MANAGE)) {
            return redirect()->route('admin.courses.index');
        }

        return redirect()->to($user->homePath());
    }

    public function courseLevel(Request $request, int $level): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if ($user->isLearner()) {
            return redirect()->route('dashboard', ['trinh-do' => $level]);
        }

        return $this->courses($request);
    }

    public function courseTeacher(Request $request, int $course): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if ($user->isTeacher()) {
            return redirect()->route('teacher.course.show', $course);
        }

        if ($user->canAdmin(\App\Support\AdminPermission::COURSES_MANAGE)) {
            return redirect()->route('admin.courses.show', $course);
        }

        return $this->courses($request);
    }

    public function courseSession(Request $request, string $code): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();
        $code = trim($code);

        if ($code === '') {
            return $this->courses($request);
        }

        $session = CourseSession::query()
            ->with(['course', 'programSession'])
            ->where('public_code', $code)
            ->first();

        if ($user->isTeacher()) {
            if ($session !== null && $session->course !== null && (int) $session->course->teacher_id === (int) $user->id) {
                return redirect()->route('teacher.course.show', [
                    'id' => (int) $session->course_id,
                    'buoi' => (int) $session->id,
                ]);
            }

            return redirect()->route('teacher.course.index');
        }

        if ($user->isLearner()) {
            $muc = trim((string) $request->query('muc', ''));
            $tab = match ($muc) {
                PwaCourseService::MUC_INFO => StudentCourseNavService::TAB_OVERVIEW,
                StudentCourseNavService::TAB_PRE,
                StudentCourseNavService::TAB_POST,
                StudentCourseNavService::TAB_KNOWLEDGE_REVIEW => $muc,
                default => null,
            };

            $levelId = 0;
            if ($session !== null && $session->course !== null) {
                $level = $this->studentNav->resolveLevelContext($session->course, $session);
                $levelId = (int) ($level['level_id'] ?? 0);
            }
            if ($levelId <= 0) {
                $levelId = $this->studentNav->resolveActiveLevelId((int) $user->id);
            }

            return redirect()->to($this->studentNav->dashboardSessionUrl($levelId, $code, $tab));
        }

        return $this->courses($request);
    }

    public function zoom(Request $request): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if ($user->canAdmin(\App\Support\AdminPermission::CLASSROOMS_MANAGE)) {
            return redirect()->route('admin.classrooms.index');
        }

        if ($user->isAdmin()) {
            return redirect()->to($user->homePath());
        }

        if ($user->isLearner()) {
            return redirect()->route('overview');
        }

        return redirect()->route('classroom.index');
    }

    public function assessments(Request $request): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if ($user->isLearner()) {
            return redirect()->to($this->studentNav->assessmentsUrlForStudent((int) $user->id));
        }

        if ($user->isTeacher()) {
            return redirect()->route('teacher.grading');
        }

        return redirect()->to($user->homePath());
    }

    public function assessmentShow(Request $request, int $id): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if (! $user->isLearner()) {
            return $this->assessments($request);
        }

        return redirect()->route('student.assessment.show', $id);
    }

    public function profile(Request $request): RedirectResponse
    {
        PwaClient::clear($request);

        return redirect()->route('profile.show');
    }

    public function evaluations(Request $request): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if (! $user?->isLearner()) {
            return redirect()->route('profile.show');
        }

        $query = array_filter([
            'tuan' => trim((string) $request->query('tuan', '')),
        ], static fn (string $v): bool => $v !== '');

        return redirect()->route('student.evaluations', $query);
    }

    public function join(Request $request): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();
        $publicCode = trim((string) $request->input('public_code', ''));
        $roomId = (int) $request->input('room_id', 0);

        if ($user->isLearner() && $publicCode !== '') {
            return $this->joinStudentSession($publicCode, $user, $request);
        }

        if ($roomId > 0) {
            return $this->enterRoom($roomId, $user, $request);
        }

        return redirect()->to($user->homePath())->with('error', 'Chưa đến giờ vào lớp.');
    }

    public function room(Request $request, int $id): RedirectResponse
    {
        PwaClient::clear($request);

        return redirect()->route('classroom.room', $id);
    }

    public function leave(Request $request, int $id): RedirectResponse
    {
        PwaClient::clear($request);
        $user = $request->user();

        if ($user !== null) {
            app(OnlineRoomParticipant::class)->leaveRoom($id, (int) $user->id);

            if ($user->isLearner()) {
                $reviewPrompt = app(\App\Services\ClassroomService::class)->resolveStudentReviewPrompt($id, $user);
                if ($reviewPrompt !== null && ! empty($reviewPrompt['ended'])) {
                    return redirect()->route('dashboard', ['buoi' => $reviewPrompt['public_code']])
                        ->with('prompt_session_review_code', $reviewPrompt['public_code'])
                        ->with('success', 'Bạn đã rời lớp học.');
                }
            }
        }

        return redirect()->to($user?->homePath() ?? route('login'))->with('success', 'Bạn đã rời lớp học.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user) {
            app(UserActivityService::class)->endLoginSession($user, $request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Bạn đã đăng xuất.');
    }

    public function manifest(): Response
    {
        $rootUrl = rtrim(url('/'), '/').'/';
        $icon180 = $this->versionedAsset('assets/images/pwa-icon-180.png');
        $icon192 = $this->versionedAsset('assets/images/pwa-icon-192.png');
        $icon512 = $this->versionedAsset('assets/images/pwa-icon-512.png');
        $maskable192 = $this->versionedAsset('assets/images/pwa-icon-maskable-192.png');
        $maskable512 = $this->versionedAsset('assets/images/pwa-icon-maskable-512.png');

        return response()->json([
            'id' => $rootUrl,
            'name' => 'Hàn Ngữ SUNNY',
            'short_name' => 'Hàn Ngữ SUNNY',
            'description' => 'Nền tảng học tập tiếng Hàn trực tuyến của Hàn Ngữ SUNNY',
            'start_url' => $rootUrl,
            'scope' => $rootUrl,
            'display' => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation' => 'any',
            'background_color' => '#EFF5FD',
            'theme_color' => '#EFF5FD',
            'lang' => 'vi',
            'dir' => 'ltr',
            'icons' => [
                [
                    'src' => $icon180,
                    'sizes' => '180x180',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $icon192,
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $icon512,
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $maskable192,
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
                [
                    'src' => $maskable512,
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json; charset=UTF-8',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function serviceWorker(): Response
    {
        $coreAssets = [
            'assets/css/office-shell.css',
            'assets/css/office-page.css',
            'assets/css/sunny-ds.css',
            'assets/css/sunny-inputs.css',
            'assets/css/guest-login.css',
            'assets/css/student-mobile-figma.css',
            'assets/js/student-mobile-figma.js',
            'assets/js/pwa-register.js',
            'assets/js/pwa-install.js',
            'assets/images/pwa-icon-180.png',
            'assets/images/pwa-icon-192.png',
            'assets/images/pwa-icon-512.png',
            'assets/images/pwa-icon-maskable-192.png',
            'assets/images/pwa-icon-maskable-512.png',
            'assets/images/sunny-logo-icon.svg',
        ];

        $fingerprintParts = [];
        $precacheUrls = [route('pwa.manifest.root')];

        foreach ($coreAssets as $relative) {
            $full = public_path($relative);
            $mtime = is_file($full) ? (int) @filemtime($full) : 0;
            $fingerprintParts[] = $relative.':'.$mtime;
            if ($mtime > 0) {
                $precacheUrls[] = $this->versionedAsset($relative);
            }
        }

        $cacheName = 'sunny-web-'.substr(md5(implode('|', $fingerprintParts)), 0, 12);
        $shell = json_encode($precacheUrls, JSON_UNESCAPED_SLASHES);
        $rootPath = rtrim((string) (parse_url(url('/'), PHP_URL_PATH) ?: ''), '/').'/';

        $js = <<<JS
const CACHE = '{$cacheName}';
const SHELL = {$shell};

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE)
      .then((cache) => Promise.allSettled(SHELL.map((url) => cache.add(new Request(url, { cache: 'reload' })))))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys
          .filter((key) => (key.startsWith('sunny-pwa-') || key.startsWith('sunny-web-')) && key !== CACHE)
          .map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

const offlinePage = () => new Response(
  `<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#EFF5FD"><title>Đang ngoại tuyến · Hàn Ngữ SUNNY</title><style>*{box-sizing:border-box}html,body{margin:0;min-height:100vh;min-height:100dvh;background:#EFF5FD;color:#313B47;font:500 16px/1.5 "Nunito","Inter Tight",system-ui,sans-serif}body{display:grid;place-items:center;padding:calc(20px + env(safe-area-inset-top,0px)) calc(16px + env(safe-area-inset-right,0px)) calc(24px + env(safe-area-inset-bottom,0px)) calc(16px + env(safe-area-inset-left,0px))}.card{width:min(420px,100%);background:#fff;border:1px solid #E4E8ED;border-radius:20px;box-shadow:0 4px 0 #E4E8ED;padding:28px 22px;text-align:center}h1{margin:0 0 10px;font-size:22px;line-height:1.3;color:#171C22}p{margin:0 0 20px;color:#62758D;font-size:15px}button{width:100%;min-height:48px;padding:12px 24px;border:0;border-radius:12px;background:#FF7614;color:#fff;font:700 16px/1.4 inherit;box-shadow:0 4px 0 #E95308;cursor:pointer}button:active{transform:translateY(2px);box-shadow:0 2px 0 #E95308}</style></head><body><main class="card"><h1>Bạn đang ngoại tuyến</h1><p>Vui lòng kiểm tra kết nối mạng để tải lịch học, khóa học và bài tập mới nhất.</p><button type="button" onclick="location.reload()">Thử lại</button></main></body></html>`,
  {
    status: 503,
    headers: {
      'Content-Type': 'text/html; charset=UTF-8',
      'Cache-Control': 'no-store'
    }
  }
);

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  if (req.headers.has('range')) return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (url.searchParams.has('ping')) return;
  if (url.pathname.endsWith('/sw.js')) return;
  if (url.pathname.includes('/lop-hoc-online/')) return;
  if (url.pathname.includes('/activity/pulse')) return;
  if (url.pathname.startsWith('/api/')) return;

  const accept = req.headers.get('accept') || '';
  const isNavigation = req.mode === 'navigate' || (req.destination === 'document' && accept.includes('text/html'));

  if (isNavigation) {
    event.respondWith(
      fetch(req).catch(() => offlinePage())
    );
    return;
  }

  const isStaticAsset =
    url.pathname.includes('/assets/') ||
    url.pathname.includes('/build/') ||
    url.pathname.endsWith('/manifest.webmanifest') ||
    url.pathname.endsWith('/manifest.json');

  if (!isStaticAsset) return;

  event.respondWith(
    fetch(req)
      .then((res) => {
        if (res && res.ok && res.type === 'basic') {
          const copy = res.clone();
          caches.open(CACHE).then((cache) => cache.put(req, copy)).catch(() => {});
        }
        return res;
      })
      .catch(() => caches.match(req).then((cached) => cached || Response.error()))
  );
});
JS;

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => $rootPath,
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    public function legacyServiceWorker(): Response
    {
        $appPath = parse_url(url('/app'), PHP_URL_PATH) ?: '/app';

        $js = <<<JS
self.addEventListener('install', (event) => {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys
          .filter((key) => key.startsWith('sunny-pwa-'))
          .map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});
JS;

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => $appPath,
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    private function versionedAsset(string $relative): string
    {
        $full = public_path($relative);
        $v = is_file($full) ? (int) @filemtime($full) : 1;

        return asset($relative).'?v='.$v;
    }

    private function joinStudentSession(string $publicCode, User $user, Request $request): RedirectResponse
    {
        $session = CourseSession::query()
            ->with(['course.teacher', 'course.room'])
            ->where('public_code', $publicCode)
            ->first();

        if ($session === null) {
            return redirect()->to($user->homePath())->with('error', 'Buổi học không tồn tại.');
        }

        $userId = (int) $user->id;
        $courseId = (int) $session->course_id;

        if (! CourseMember::isMemberOf($courseId, $userId)) {
            return redirect()->to($user->homePath())->with('error', 'Bạn không thuộc khóa học này.');
        }

        $active = CourseMember::activeCourseFor($userId);

        if ($active === null || (int) $active->id !== $courseId) {
            return redirect()->to($user->homePath())->with('error', 'Không tìm thấy khóa học.');
        }

        $row = $this->catalog->toStudentRow($session, $userId);
        $all = $this->catalog->forStudentCourse($courseId, $userId);
        $nearestId = $this->catalog->nearestSessionId($all);
        $row['is_viewable'] = $row['phase'] === 'ended' || ((int) $row['id'] === $nearestId && $nearestId > 0);

        if (empty($row['is_viewable'])) {
            return redirect()->to($user->homePath())->with('error', 'Buổi học này chưa mở.');
        }

        if (empty($row['is_joinable'])) {
            return redirect()->to($user->homePath())->with('error', 'Buổi học chưa đến giờ hoặc đã kết thúc.');
        }

        CourseSessionAttendance::markPresent((int) $session->id, $userId);

        $course = $session->course;

        if ($course === null) {
            return redirect()->to($user->homePath())->with('error', 'Không thể mở phòng học.');
        }

        try {
            $room = $this->rooms->ensure($course);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->to($user->homePath())->with('error', 'Không thể mở phòng học.');
        }

        if (! $room instanceof OnlineRoom) {
            return redirect()->to($user->homePath())->with('error', 'Không thể mở phòng học.');
        }

        return $this->enterRoom((int) $room->id, $user, $request);
    }

    private function enterRoom(int $roomId, User $user, Request $request): RedirectResponse
    {
        $room = $this->classroom->findRoom($roomId);

        if ($room === null || ! $this->classroom->canAccessLobby($room, $user)) {
            return redirect()->to($user->homePath())->with('error', 'Không có quyền vào phòng học.');
        }

        if (filled($room->room_password) && (string) $request->input('room_password') !== (string) $room->room_password) {
            return redirect()->route('classroom.lobby', $roomId)->with('error', 'Mật khẩu phòng không đúng.');
        }

        $participants = app(OnlineRoomParticipant::class);
        $alreadyIn = $participants->onlineParticipant($roomId, (int) $user->id, $this->config->presenceTimeout()) !== null;
        $onlineCount = $participants->countOnline($roomId, $this->config->presenceTimeout());
        $max = max(1, (int) ($room->max_participants ?: 50));

        if (! $alreadyIn && $onlineCount >= $max) {
            return redirect()->route('classroom.lobby', $roomId)->with('error', 'Phòng đã đầy ('.$max.' người). Vui lòng thử lại sau.');
        }

        if ($this->classroom->requiresApproval($room, $user)) {
            $result = $this->classroom->handleWaitingRoomEnter($room, $user);
            $redirect = redirect()->to($result['redirect'] ?? route('classroom.lobby', $roomId));

            if (! empty($result['message'])) {
                $redirect->with($result['tone'] ?? 'success', $result['message']);
            }

            return $redirect;
        }

        $this->classroom->enter($room, $user);

        return redirect()->route('classroom.room', $room->id);
    }
}
