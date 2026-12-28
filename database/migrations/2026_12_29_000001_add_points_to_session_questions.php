<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('study_program_session_questions') && ! Schema::hasColumn('study_program_session_questions', 'points')) {
            Schema::table('study_program_session_questions', function (Blueprint $table) {
                $table->decimal('points', 6, 2)->nullable()->after('answer_explanation');
            });
        }

        if (Schema::hasTable('study_program_session_questions') && Schema::hasColumn('study_program_session_questions', 'points')) {
            DB::table('study_program_session_questions')
                ->where('question_group', 'review')
                ->whereNull('points')
                ->update(['points' => 1]);
        }

        if (Schema::hasTable('course_session_questions') && ! Schema::hasColumn('course_session_questions', 'points')) {
            Schema::table('course_session_questions', function (Blueprint $table) {
                $table->decimal('points', 6, 2)->nullable()->after('answer_explanation');
            });
        }

        if (Schema::hasTable('course_session_questions') && Schema::hasColumn('course_session_questions', 'points')) {
            DB::table('course_session_questions')
                ->where('question_group', 'review')
                ->whereNull('points')
                ->update(['points' => 1]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_session_questions') && Schema::hasColumn('course_session_questions', 'points')) {
            Schema::table('course_session_questions', function (Blueprint $table) {
                $table->dropColumn('points');
            });
        }

        if (Schema::hasTable('study_program_session_questions') && Schema::hasColumn('study_program_session_questions', 'points')) {
            Schema::table('study_program_session_questions', function (Blueprint $table) {
                $table->dropColumn('points');
            });
        }
    }
};
