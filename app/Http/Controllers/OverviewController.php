<?php

namespace App\Http\Controllers;

use App\Services\StudentOverviewService;
use App\Support\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function __invoke(Request $request, StudentOverviewService $overview): View|RedirectResponse
    {
        $user = $request->user();

        if ($user?->isGuest()) {
            return redirect()->to($user->homePath());
        }

        if ($user?->isAdmin()) {
            return redirect()->route('admin.programs.index');
        }

        if ($user?->isLearner()) {
            $data = $overview->build((int) $user->id);

            return view('overview', $data);
        }

        if ($user?->isTeacher() || $user?->role === UserRole::LECTURER) {
            return redirect()->route('dashboard');
        }

        return redirect()->route('profile.show');
    }
}
