<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_assessment_submissions')
            || Schema::hasColumn('course_assessment_submissions', 'attempts_count')) {
            return;
        }

        Schema::table('course_assessment_submissions', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts_count')->default(1)->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('course_assessment_submissions')
            || ! Schema::hasColumn('course_assessment_submissions', 'attempts_count')) {
            return;
        }

        Schema::table('course_assessment_submissions', function (Blueprint $table) {
            $table->dropColumn('attempts_count');
        });
    }
};
