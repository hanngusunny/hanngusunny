<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_members')) {
            return;
        }

        $indexes = DB::select("SHOW INDEX FROM `course_members` WHERE Key_name = 'course_members_one_active_user'");
        if ($indexes !== []) {
            Schema::table('course_members', function (Blueprint $table) {
                $table->dropUnique('course_members_one_active_user');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('course_members')) {
            return;
        }

        $indexes = DB::select("SHOW INDEX FROM `course_members` WHERE Key_name = 'course_members_one_active_user'");
        if ($indexes === []) {
            Schema::table('course_members', function (Blueprint $table) {
                $table->unique('active_user_key', 'course_members_one_active_user');
            });
        }
    }
};
