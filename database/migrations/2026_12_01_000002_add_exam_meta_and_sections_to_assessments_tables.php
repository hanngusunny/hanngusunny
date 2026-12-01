<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['study_program_assessments', 'course_assessments'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'exam_type')) {
                    $table->string('exam_type', 40)->nullable()->after('duration_minutes');
                }
                if (! Schema::hasColumn($tableName, 'pass_score')) {
                    $table->unsignedSmallInteger('pass_score')->nullable()->after('exam_type');
                }
                if (! Schema::hasColumn($tableName, 'max_attempts')) {
                    $table->unsignedTinyInteger('max_attempts')->default(1)->after('pass_score');
                }
                if (! Schema::hasColumn($tableName, 'sections_json')) {
                    $table->text('sections_json')->nullable()->after('max_attempts');
                }
                if (! Schema::hasColumn($tableName, 'preparation_notes')) {
                    $table->text('preparation_notes')->nullable()->after('sections_json');
                }
                if (! Schema::hasColumn($tableName, 'important_notes')) {
                    $table->text('important_notes')->nullable()->after('preparation_notes');
                }
            });
        }

        if (Schema::hasTable('study_program_assessment_questions') && ! Schema::hasColumn('study_program_assessment_questions', 'section_key')) {
            Schema::table('study_program_assessment_questions', function (Blueprint $table) {
                $table->string('section_key', 64)->nullable()->after('assessment_id');
                $table->index(['assessment_id', 'section_key'], 'spaq_assessment_section');
            });
        }

        if (Schema::hasTable('course_assessment_questions') && ! Schema::hasColumn('course_assessment_questions', 'section_key')) {
            Schema::table('course_assessment_questions', function (Blueprint $table) {
                $table->string('section_key', 64)->nullable()->after('course_assessment_id');
                $table->index(['course_assessment_id', 'section_key'], 'caq_assessment_section');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_assessment_questions') && Schema::hasColumn('course_assessment_questions', 'section_key')) {
            Schema::table('course_assessment_questions', function (Blueprint $table) {
                $table->dropIndex('caq_assessment_section');
                $table->dropColumn('section_key');
            });
        }

        if (Schema::hasTable('study_program_assessment_questions') && Schema::hasColumn('study_program_assessment_questions', 'section_key')) {
            Schema::table('study_program_assessment_questions', function (Blueprint $table) {
                $table->dropIndex('spaq_assessment_section');
                $table->dropColumn('section_key');
            });
        }

        foreach (['course_assessments', 'study_program_assessments'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $cols = array_values(array_filter(
                ['exam_type', 'pass_score', 'max_attempts', 'sections_json', 'preparation_notes', 'important_notes'],
                static fn (string $col): bool => Schema::hasColumn($tableName, $col)
            ));

            if ($cols !== []) {
                Schema::table($tableName, function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
