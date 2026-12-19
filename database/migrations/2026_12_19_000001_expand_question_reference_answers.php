<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'study_program_session_questions',
        'course_session_questions',
        'study_program_assessment_questions',
        'course_assessment_questions',
        'study_program_knowledge_review_questions',
        'course_knowledge_review_questions',
    ];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'correct_answer')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->text('correct_answer')->nullable()->change();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            if (! Schema::hasTable($name) || ! Schema::hasColumn($name, 'correct_answer')) {
                continue;
            }
            $length = str_contains($name, 'session_questions') ? 255 : 8;
            if (DB::table($name)->whereRaw('CHAR_LENGTH(correct_answer) > ?', [$length])->exists()) {
                throw new RuntimeException('Không thể thu hẹp cột đáp án khi còn dữ liệu vượt giới hạn.');
            }
        }
        foreach ($this->tables as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'correct_answer')) {
                $length = str_contains($name, 'session_questions') ? 255 : 8;
                Schema::table($name, function (Blueprint $table) use ($length) {
                    $table->string('correct_answer', $length)->nullable()->change();
                });
            }
        }
    }
};
