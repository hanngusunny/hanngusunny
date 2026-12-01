<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_sessions') && ! Schema::hasColumn('course_sessions', 'record_videos')) {
            Schema::table('course_sessions', function (Blueprint $table) {
                $table->text('record_videos')->nullable()->after('record_video_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_sessions') && Schema::hasColumn('course_sessions', 'record_videos')) {
            Schema::table('course_sessions', function (Blueprint $table) {
                $table->dropColumn('record_videos');
            });
        }
    }
};
