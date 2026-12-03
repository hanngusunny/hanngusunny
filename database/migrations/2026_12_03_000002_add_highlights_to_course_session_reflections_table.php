<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_session_reflections') && ! Schema::hasColumn('course_session_reflections', 'highlights')) {
            Schema::table('course_session_reflections', function (Blueprint $table) {
                $table->json('highlights')->nullable()->after('session_rating');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_session_reflections') && Schema::hasColumn('course_session_reflections', 'highlights')) {
            Schema::table('course_session_reflections', function (Blueprint $table) {
                $table->dropColumn('highlights');
            });
        }
    }
};
