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
                if (! Schema::hasColumn($tableName, 'assessment_kind')) {
                    $afterColumn = Schema::hasColumn($tableName, 'exam_type') ? 'exam_type' : 'duration_minutes';
                    $table->string('assessment_kind', 20)->default('test')->after($afterColumn);
                    $table->index('assessment_kind', $tableName . '_kind_idx');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['course_assessments', 'study_program_assessments'] as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'assessment_kind')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_kind_idx');
                $table->dropColumn('assessment_kind');
            });
        }
    }
};
