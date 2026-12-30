<?php

namespace App\Support;

use App\Models\User;

class UserRole
{
    public const ADMIN = 'admin';
    public const MANAGER_TEACHER = 'manager_teacher';
    public const SALE = 'sale';
    public const ACCOUNTANT = 'accountant';
    public const TEACHER = 'teacher';
    public const STUDENT = 'student';
    public const STUDY_ABROAD_STUDENT = 'study_abroad_student';
    public const LECTURER = 'lecturer';
    public const GUEST = 'guest';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::ADMIN => 'Quản trị viên',
            self::MANAGER_TEACHER => 'Quản lý giáo viên',
            self::SALE => 'Sale',
            self::ACCOUNTANT => 'Kế toán',
            self::TEACHER => 'Giáo viên',
            self::STUDENT => 'Học sinh',
            self::STUDY_ABROAD_STUDENT => 'Du học sinh',
            self::LECTURER => 'Giảng viên',
            self::GUEST => 'Khách',
        ];
    }

    /**
     * @return list<string>
     */
    public static function adminRoles(): array
    {
        return [
            self::ADMIN,
            self::MANAGER_TEACHER,
            self::SALE,
            self::ACCOUNTANT,
        ];
    }

    public static function isAdminRole(string $role): bool
    {
        return in_array($role, self::adminRoles(), true);
    }

    /**
     * Các vai trò được phép gán khi tạo / sửa tài khoản bởi $actor.
     * Chỉ Quản trị viên toàn quyền (admin) mới được gán vai trò admin.
     *
     * @return array<string, string>
     */
    public static function assignableRolesFor(?User $actor): array
    {
        $roles = [];
        $allowFullAdmin = $actor?->isFullAdmin() === true;

        foreach (self::labels() as $roleKey => $roleLabel) {
            if ($roleKey === self::GUEST) {
                continue;
            }
            if ($roleKey === self::ADMIN && ! $allowFullAdmin) {
                continue;
            }
            $roles[$roleKey] = $roleLabel;
        }

        return $roles;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_values(array_filter(array_keys(self::labels()), static fn (string $role): bool => $role !== self::GUEST));
    }

    public static function label(string $role): string
    {
        return self::labels()[$role] ?? 'Học sinh';
    }

    public static function hasStudentCode(string $role): bool
    {
        return in_array($role, [self::STUDENT, self::STUDY_ABROAD_STUDENT], true);
    }

    /**
     * @return list<string>
     */
    public static function teachingRoles(): array
    {
        return [self::ADMIN, self::MANAGER_TEACHER, self::TEACHER, self::LECTURER];
    }

    /**
     * @return list<string>
     */
    public static function learnerRoles(): array
    {
        return [self::STUDENT, self::STUDY_ABROAD_STUDENT];
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            'active' => 'Hoạt động',
            'inactive' => 'Ngưng hoạt động',
        ];
    }
}
