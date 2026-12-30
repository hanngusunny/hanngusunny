<?php

namespace App\Support;

use App\Models\User;

class AdminPermission
{
    public const PROGRAMS_MANAGE = 'programs.manage';
    public const COURSES_MANAGE = 'courses.manage';
    public const MEMBERS_VIEW = 'members.view';
    public const MEMBERS_MANAGE = 'members.manage';
    public const ACTIVITY_ACCESS = 'activity.access';
    public const ACTIVITY_COMMENTS = 'activity.comments';
    public const ACTIVITY_REFLECTIONS = 'activity.reflections';
    public const ACTIVITY_ATTENDANCE_VIEW = 'activity.attendance.view';
    public const ACTIVITY_ATTENDANCE_MANAGE = 'activity.attendance.manage';
    public const VOUCHERS_MANAGE = 'vouchers.manage';
    public const CLASSROOMS_MANAGE = 'classrooms.manage';
    public const SCHOOL_RULES_MANAGE = 'school_rules.manage';

    /**
     * Ma trận phân quyền khu vực quản trị theo bảng Phân luồng admin:
     * - admin: toàn quyền tất cả các màn + chỉnh sửa Nội quy + quản lý tài khoản admin
     * - manager_teacher: Chương trình, Khóa học, Thành viên (trừ tài khoản admin), Quản lý thành viên, Phòng học online
     * - sale: Khóa học, Thành viên (trừ tài khoản admin), Quản lý thành viên, Voucher, Phòng học online
     * - accountant: Tra cứu Thành viên (chỉ xem), Lịch sử truy cập, Check điểm danh (chỉ xem), Voucher
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        return [
            self::PROGRAMS_MANAGE => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
            ],
            self::COURSES_MANAGE => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
            ],
            self::MEMBERS_VIEW => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
                UserRole::ACCOUNTANT,
            ],
            self::MEMBERS_MANAGE => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
            ],
            self::ACTIVITY_ACCESS => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
                UserRole::ACCOUNTANT,
            ],
            self::ACTIVITY_COMMENTS => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
            ],
            self::ACTIVITY_REFLECTIONS => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
            ],
            self::ACTIVITY_ATTENDANCE_VIEW => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
                UserRole::ACCOUNTANT,
            ],
            self::ACTIVITY_ATTENDANCE_MANAGE => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
            ],
            self::VOUCHERS_MANAGE => [
                UserRole::ADMIN,
                UserRole::SALE,
                UserRole::ACCOUNTANT,
            ],
            self::CLASSROOMS_MANAGE => [
                UserRole::ADMIN,
                UserRole::MANAGER_TEACHER,
                UserRole::SALE,
            ],
            self::SCHOOL_RULES_MANAGE => [
                UserRole::ADMIN,
            ],
        ];
    }

    public static function allows(?User $user, string $permission): bool
    {
        if ($user === null) {
            return false;
        }

        $role = (string) $user->role;

        if ($role === UserRole::ADMIN) {
            return true;
        }

        $allowedRoles = self::matrix()[$permission] ?? [];

        return in_array($role, $allowedRoles, true);
    }

    /**
     * Chỉ Quản trị viên toàn quyền (admin) mới được sửa / khóa / xóa tài khoản admin.
     */
    public static function canManageAccount(?User $actor, User $target): bool
    {
        if (! self::allows($actor, self::MEMBERS_MANAGE)) {
            return false;
        }

        if ((string) $target->role === UserRole::ADMIN && ! $actor?->isFullAdmin()) {
            return false;
        }

        return true;
    }

    /**
     * Chỉ Quản trị viên toàn quyền (admin) mới được tạo hoặc gán vai trò admin.
     */
    public static function canAssignRole(?User $actor, string $role): bool
    {
        if (! self::allows($actor, self::MEMBERS_MANAGE)) {
            return false;
        }

        if ($role === UserRole::GUEST || ! in_array($role, UserRole::keys(), true)) {
            return false;
        }

        if ($role === UserRole::ADMIN && ! $actor?->isFullAdmin()) {
            return false;
        }

        return true;
    }

    public static function homeRouteFor(User $user): string
    {
        if (self::allows($user, self::PROGRAMS_MANAGE)) {
            return route('admin.programs.index');
        }
        if (self::allows($user, self::COURSES_MANAGE)) {
            return route('admin.courses.index');
        }
        if (self::allows($user, self::MEMBERS_VIEW)) {
            return route('admin.users.index');
        }
        if (self::allows($user, self::VOUCHERS_MANAGE)) {
            return route('admin.vouchers.index');
        }
        if (self::allows($user, self::ACTIVITY_ACCESS)) {
            return route('activity-logs.index');
        }
        if (self::allows($user, self::CLASSROOMS_MANAGE)) {
            return route('admin.classrooms.index');
        }

        return route('school-rules.show');
    }

    public static function roleDescription(string $role): string
    {
        return match ($role) {
            UserRole::ADMIN => 'Toàn quyền quản lý toàn bộ hệ thống',
            UserRole::MANAGER_TEACHER => 'Chương trình, Khóa học, Thành viên, Quản lý TV, Phòng học',
            UserRole::SALE => 'Khóa học, Thành viên, Quản lý TV, Voucher, Phòng học',
            UserRole::ACCOUNTANT => 'Tra cứu Thành viên, Lịch sử truy cập, Xem điểm danh, Voucher',
            default => UserRole::label($role),
        };
    }
}
