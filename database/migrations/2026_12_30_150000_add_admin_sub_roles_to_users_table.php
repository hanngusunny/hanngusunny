<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                "ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(32) NOT NULL DEFAULT 'student'"
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                "UPDATE `users` SET `role` = 'admin' WHERE `role` IN ('sale', 'manager_teacher')"
            );
            DB::statement(
                "ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','teacher','student','accountant','study_abroad_student','lecturer','guest') NOT NULL DEFAULT 'student'"
            );
        }
    }
};
