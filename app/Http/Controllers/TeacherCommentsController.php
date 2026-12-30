<?php

namespace App\Http\Controllers;

use App\Services\AdminActivityWorkspaceService;
use App\Support\AdminPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeacherCommentsController extends Controller
{
    public function __construct(
        private AdminActivityWorkspaceService $workspace,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        $viewer = $request->user();

        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_COMMENTS)) {
            return redirect()->to($viewer?->homePath() ?? route('dashboard'));
        }

        $courseId = (int) ($request->query('course_id') ?: $request->query('khoa', 0));
        $programId = (int) $request->query('program_id', 0);
        $week = $request->query('week') ?: $request->query('tuan');

        $payload = $this->workspace->buildTeacherCommentsTab([
            'q' => $request->query('q'),
            'program_id' => $programId,
            'course_id' => $courseId,
            'week' => $week,
            'page' => (int) $request->query('page', 1),
        ]);

        return view('activity_logs.figma-workspace', $payload);
    }

    public function detail(Request $request): JsonResponse
    {
        $viewer = $request->user();
        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_COMMENTS)) {
            return response()->json(['ok' => false, 'message' => 'Không có quyền truy cập.'], 403);
        }

        $kind = trim((string) $request->query('kind', 'weekly'));
        $id = (int) $request->query('id', 0);

        $detail = $this->workspace->buildTeacherCommentDetail($kind, $id);
        if ($detail === null) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy nhận xét giáo viên.'], 404);
        }

        return response()->json($detail);
    }
}
