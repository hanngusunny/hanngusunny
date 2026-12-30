<?php

namespace App\Http\Controllers;

use App\Services\AdminActivityWorkspaceService;
use App\Support\AdminPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentReflectionsController extends Controller
{
    public function __construct(
        private AdminActivityWorkspaceService $workspace,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        $viewer = $request->user();

        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_REFLECTIONS)) {
            return redirect()->to($viewer?->homePath() ?? route('dashboard'));
        }

        $courseId = (int) ($request->query('course_id') ?: $request->query('khoa', 0));
        $programId = (int) $request->query('program_id', 0);
        $week = $request->query('week') ?: $request->query('tuan');

        $payload = $this->workspace->buildStudentFeedbackTab([
            'q' => $request->query('q'),
            'program_id' => $programId,
            'course_id' => $courseId,
            'week' => $week,
        ]);

        return view('activity_logs.figma-workspace', $payload);
    }

    public function detail(Request $request, int $reflectionId): JsonResponse
    {
        $viewer = $request->user();
        if ($viewer === null || ! $viewer->canAdmin(AdminPermission::ACTIVITY_REFLECTIONS)) {
            return response()->json(['ok' => false, 'message' => 'Không có quyền truy cập.'], 403);
        }

        $detail = $this->workspace->buildStudentFeedbackDetail($reflectionId);
        if ($detail === null) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy phản hồi học sinh.'], 404);
        }

        return response()->json($detail);
    }
}
