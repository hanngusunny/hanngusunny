<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Bạn không có quyền truy cập khu vực quản trị.',
                ], 403);
            }

            return redirect()->to($user?->homePath() ?? route('login'))
                ->with('error', 'Bạn không có quyền truy cập khu vực quản trị.');
        }

        if ($permission !== null && $permission !== '' && ! $user->canAdmin($permission)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Bạn không có quyền thực hiện thao tác này.',
                ], 403);
            }

            return redirect()->to($user->homePath())
                ->with('error', 'Bạn không có quyền truy cập chức năng này.');
        }

        return $next($request);
    }
}
