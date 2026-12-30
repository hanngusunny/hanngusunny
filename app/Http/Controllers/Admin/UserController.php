<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\Services\AdminMemberWorkspaceService;
use App\Support\AdminPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private AdminMemberWorkspaceService $members)
    {
    }

    public function index(Request $request): View
    {
        $payload = $this->members->buildIndexPayload([
            'tab' => $request->query('tab'),
            'role' => $request->query('role'),
            'q' => $request->query('q'),
            'status' => $request->query('status'),
            'week' => $request->query('week'),
        ], $request->user());

        return view('admin.users.index', $payload + [
            'memberService' => $this->members,
        ]);
    }

    public function teacherDetail(Request $request, int $id): JsonResponse
    {
        $teacher = User::query()->find($id);

        if (! $teacher) {
            return response()->json([
                'ok' => false,
                'message' => 'Không tìm thấy giáo viên.',
            ], 404);
        }

        return response()->json(
            $this->members->buildTeacherWeeklyDetail(
                $teacher,
                $request->query('week'),
                (int) $request->user()->id
            )
        );
    }

    public function store(StoreUserRequest $request): RedirectResponse|JsonResponse
    {
        $result = $this->members->createMember($request->validated());
        $redirectParams = array_filter([
            'tab' => $result['tab'],
            'week' => $request->input('current_week'),
        ]);
        $redirectUrl = route('admin.users.index', $redirectParams);

        if ($request->expectsJson()) {
            $request->session()->flash('member_toast', $result['message']);

            return response()->json([
                'ok' => true,
                'message' => $result['message'],
                'tab' => $result['tab'],
                'user_id' => (int) $result['user']->id,
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl)->with('member_toast', $result['message']);
    }

    public function update(UpdateUserRequest $request, int $id): RedirectResponse|JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy người dùng.'], 404);
            }

            return redirect()->route('admin.users.index')->with('error', 'Không tìm thấy người dùng.');
        }

        if (! AdminPermission::canManageAccount($request->user(), $user)) {
            $msg = 'Chỉ Quản trị viên toàn quyền mới được sửa tài khoản Quản trị viên.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return redirect()->route('admin.users.index')->with('error', $msg);
        }

        $result = $this->members->updateMember($user, $request->validated());
        $redirectParams = array_filter([
            'tab' => $result['tab'],
            'week' => $request->input('current_week'),
        ]);
        $redirectUrl = route('admin.users.index', $redirectParams);

        if ($request->expectsJson()) {
            $request->session()->flash('member_toast', $result['message']);

            return response()->json([
                'ok' => true,
                'message' => $result['message'],
                'tab' => $result['tab'],
                'user_id' => (int) $result['user']->id,
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl)->with('member_toast', $result['message']);
    }

    public function destroy(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy người dùng.'], 404);
            }

            return redirect()->route('admin.users.index')->with('error', 'Không tìm thấy người dùng.');
        }

        if (! AdminPermission::canManageAccount($request->user(), $user)) {
            $msg = 'Chỉ Quản trị viên toàn quyền mới được xóa tài khoản Quản trị viên.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return redirect()->route('admin.users.index')->with('error', $msg);
        }

        $tab = $this->members->tabForRole((string) $user->role);
        $result = $this->members->deleteMember($request->user(), $user);

        if ($request->expectsJson()) {
            if ($result['ok']) {
                $request->session()->flash('member_toast', $result['message']);
            }

            return response()->json($result + [
                'redirect_url' => route('admin.users.index', ['tab' => $tab]),
            ], $result['ok'] ? 200 : 422);
        }

        return redirect()
            ->route('admin.users.index', ['tab' => $tab])
            ->with($result['ok'] ? 'member_toast' : 'error', $result['message']);
    }

    public function toggleStatus(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy người dùng.'], 404);
            }

            return redirect()->route('admin.users.index')->with('error', 'Không tìm thấy người dùng.');
        }

        if (! AdminPermission::canManageAccount($request->user(), $user)) {
            $msg = 'Chỉ Quản trị viên toàn quyền mới được khóa/mở khóa tài khoản Quản trị viên.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return redirect()->route('admin.users.index')->with('error', $msg);
        }

        $tab = $this->members->tabForRole((string) $user->role);
        $result = $this->members->toggleStatus($request->user(), $user);

        if ($request->expectsJson()) {
            if ($result['ok']) {
                $request->session()->flash('member_toast', $result['message']);
            }

            return response()->json($result + [
                'redirect_url' => route('admin.users.index', ['tab' => $tab]),
            ], $result['ok'] ? 200 : 422);
        }

        return redirect()
            ->route('admin.users.index', ['tab' => $tab])
            ->with($result['ok'] ? 'member_toast' : 'error', $result['message']);
    }
}
