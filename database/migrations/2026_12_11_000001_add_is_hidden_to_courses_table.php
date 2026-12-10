<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courses', 'is_hidden')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->boolean('is_hidden')->default(false)->after('status');
            });
        }

        if (! Schema::hasColumn('course_sessions', 'is_makeup')) {
            Schema::table('course_sessions', function (Blueprint $table) {
                $table->boolean('is_makeup')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courses', 'is_hidden')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->dropColumn('is_hidden');
            });
        }

        if (Schema::hasColumn('course_sessions', 'is_makeup')) {
            Schema::table('course_sessions', function (Blueprint $table) {
                $table->dropColumn('is_makeup');
            });
        }
    }
};
