<?php

namespace App\Http\Controllers;

use App\Services\AdminActivityWorkspaceService;
use App\Services\AttendanceCheckService;
use App\Support\AdminPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceCheckController extends Controller
{
    public function __construct(
        private AttendanceCheckService $attendance,
        private AdminActivityWorkspaceService $workspace,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        $viewer = $request->user();

        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_ATTENDANCE_VIEW)) {
            return redirect()->to($viewer?->homePath() ?? route('dashboard'));
        }

        $courseId = (int) ($request->query('course_id') ?: $request->query('khoa', 0));
        $programId = (int) $request->query('program_id', 0);
        $week = $request->query('week') ?: $request->query('tuan');

        $payload = $this->workspace->buildAttendanceTab([
            'q' => $request->query('q'),
            'program_id' => $programId,
            'course_id' => $courseId,
            'week' => $week,
        ]);

        return view('activity_logs.figma-workspace', $payload);
    }

    public function sessionDetail(Request $request, int $sessionId): JsonResponse
    {
        $viewer = $request->user();
        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_ATTENDANCE_VIEW)) {
            return response()->json(['ok' => false, 'message' => 'Không có quyền truy cập.'], 403);
        }

        $detail = $this->workspace->buildAttendanceSessionDetail($sessionId);
        if ($detail === null) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy dữ liệu điểm danh buổi học.'], 404);
        }

        return response()->json($detail);
    }

    public function show(Request $request, int $courseId): View|RedirectResponse
    {
        $viewer = $request->user();

        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_ATTENDANCE_VIEW)) {
            return redirect()->to($viewer?->homePath() ?? route('dashboard'));
        }

        $course = $this->attendance->resolveCourse($viewer, $courseId);

        if ($course === null) {
            return redirect()->route('activity-attendance.index')->with('error', 'Không tìm thấy khóa học.');
        }

        $selectedUserId = (int) $request->query('hoc_vien', 0);
        $board = $this->attendance->buildCourseBoard($course, $selectedUserId);

        return view('activity_logs.attendance.show', [
            'course' => $board['course'],
            'students' => $board['students'],
            'selectedStudent' => $board['selectedStudent'],
            'sessionRows' => $board['sessionRows'],
            'sessionCount' => $board['sessions']->count(),
            'activityTab' => 'attendance',
            'canManageAttendance' => $viewer->canAdmin(AdminPermission::ACTIVITY_ATTENDANCE_MANAGE),
        ]);
    }

    public function toggle(Request $request, int $courseId, int $sessionId, int $userId): JsonResponse|RedirectResponse
    {
        $viewer = $request->user();

        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_ATTENDANCE_MANAGE)) {
            return $this->toggleResponse($request, false, 'Bạn chỉ có quyền xem điểm danh, không thể chỉnh sửa.', 403);
        }

        $attended = (string) $request->input('attended', '') === '1';
        $joinedAt = trim((string) $request->input('joined_at', ''));
        $result = $this->attendance->toggle(
            $viewer,
            $courseId,
            $sessionId,
            $userId,
            $attended,
            $joinedAt !== '' ? $joinedAt : null
        );

        if ($result === null) {
            return $this->toggleResponse($request, false, 'Không thể cập nhật điểm danh.', 422);
        }

        return $this->toggleResponse($request, true, $result['message'], 200, $result);
    }

    public function markAll(Request $request, int $courseId, int $userId): RedirectResponse
    {
        $viewer = $request->user();

        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_ATTENDANCE_MANAGE)) {
            return redirect()->to($viewer?->homePath() ?? route('dashboard'))
                ->with('error', 'Bạn chỉ có quyền xem điểm danh, không thể chỉnh sửa.');
        }

        $result = $this->attendance->markAllPresent($viewer, $courseId, $userId);

        if ($result === null) {
            return redirect()
                ->route('activity-attendance.show', ['courseId' => $courseId, 'hoc_vien' => $userId])
                ->with('error', 'Không thể điểm danh hàng loạt.');
        }

        return redirect()
            ->route('activity-attendance.show', ['courseId' => $courseId, 'hoc_vien' => $userId])
            ->with('success', $result['message']);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function toggleResponse(
        Request $request,
        bool $ok,
        string $message,
        int $status = 200,
        array $extra = []
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(array_merge(['ok' => $ok, 'message' => $message], $extra), $status);
        }

        $courseId = (int) $request->route('courseId');
        $userId = (int) $request->route('userId');

        return redirect()
            ->route('activity-attendance.show', ['courseId' => $courseId, 'hoc_vien' => $userId])
            ->with($ok ? 'success' : 'error', $message);
    }
}
