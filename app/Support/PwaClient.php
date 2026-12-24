<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class PwaClient
{
    public static function mark(?Request $request = null): void
    {
        self::clear($request);
    }

    public static function clear(?Request $request = null): void
    {
        $request ??= request();

        if ($request->hasSession()) {
            $request->session()->forget('pwa_client');
        }
    }

    public static function active(?Request $request = null): bool
    {
        return false;
    }

    public static function roomUrl(int $roomId, ?User $user = null, ?Request $request = null): string
    {
        return route('classroom.room', $roomId);
    }

    public static function leaveUrl(?User $user = null, ?Request $request = null): string
    {
        $user ??= request()->user();

        return $user instanceof User ? $user->homePath() : route('dashboard');
    }

    public static function homeFallback(?Request $request = null): string
    {
        $user = ($request ?? request())->user();

        return $user instanceof User ? $user->homePath() : route('overview');
    }

    public static function intendedUrl(?Request $request = null): string
    {
        $request ??= request();
        $path = ltrim($request->path(), '/');

        if ($path === 'app' || $path === 'app/trang-chu') {
            return route('overview');
        }

        if (str_contains($path, 'kiem-tra')) {
            return route('student.assessments');
        }

        if (str_contains($path, 'nhan-xet')) {
            return route('student.evaluations');
        }

        if (str_contains($path, 'ho-so')) {
            return route('profile.show');
        }

        if (str_contains($path, 'buoi') || str_contains($path, 'khoa-hoc')) {
            return route('dashboard');
        }

        return $request->fullUrl();
    }
}
