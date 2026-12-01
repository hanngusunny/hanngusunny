<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboardController;
use App\Services\StudentCoursePageService;
use App\Services\TeacherDashboardService;
use App\Support\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardGatewayController extends Controller
{
    public function __invoke(
        Request $request,
        StudentDashboardController $studentDashboard,
        TeacherDashboardController $teacherDashboard,
        StudentCoursePageService $pages,
        TeacherDashboardService $teacherDash
    ): View|RedirectResponse {
        $user = $request->user();

        if ($user?->isGuest()) {
            return redirect()->to($user->homePath());
        }

        if ($user?->isAdmin()) {
            return redirect()->route('admin.programs.index');
        }

        if ($user?->isLearner()) {
            return $studentDashboard($request, $pages);
        }

        if ($user?->isTeacher() || $user?->role === UserRole::LECTURER) {
            return $teacherDashboard($request, $teacherDash);
        }

        return redirect()->route('profile.show');
    }
}
