<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('study_program_assessments') && ! Schema::hasColumn('study_program_assessments', 'program_session_id')) {
            Schema::table('study_program_assessments', function (Blueprint $table) {
                $afterCol = Schema::hasColumn('study_program_assessments', 'assessment_kind') ? 'assessment_kind' : 'program_id';
                $table->unsignedBigInteger('program_session_id')->nullable()->after($afterCol);
                $table->index('program_session_id', 'spa_program_session_id_idx');
            });
        }

        if (Schema::hasTable('course_assessments') && ! Schema::hasColumn('course_assessments', 'course_session_id')) {
            Schema::table('course_assessments', function (Blueprint $table) {
                $afterCol = Schema::hasColumn('course_assessments', 'assessment_kind') ? 'assessment_kind' : 'course_id';
                $table->unsignedBigInteger('course_session_id')->nullable()->after($afterCol);
                $table->index('course_session_id', 'ca_course_session_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_assessments') && Schema::hasColumn('course_assessments', 'course_session_id')) {
            Schema::table('course_assessments', function (Blueprint $table) {
                $table->dropIndex('ca_course_session_id_idx');
                $table->dropColumn('course_session_id');
            });
        }

        if (Schema::hasTable('study_program_assessments') && Schema::hasColumn('study_program_assessments', 'program_session_id')) {
            Schema::table('study_program_assessments', function (Blueprint $table) {
                $table->dropIndex('spa_program_session_id_idx');
                $table->dropColumn('program_session_id');
            });
        }
    }
};
