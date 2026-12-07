<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $questionTables = [
            'study_program_session_questions',
            'study_program_assessment_questions',
            'study_program_knowledge_review_questions',
            'course_session_questions',
            'course_assessment_questions',
            'course_knowledge_review_questions',
        ];

        $legacyTypes = ['word_select', 'image_hotspot', 'image_label_drop', ''];

        DB::transaction(function () use ($questionTables, $legacyTypes): void {
            // 1. Normalize alias types ('essay', 'text') -> 'fill'
            foreach ($questionTables as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'question_type')) {
                    continue;
                }

                DB::table($table)
                    ->whereIn('question_type', ['essay', 'text'])
                    ->update(['question_type' => 'fill']);
            }

            // 2. Delete answers & drafts referencing legacy/invalid course questions before deleting those questions
            $courseQuestionAnswerLinks = [
                [
                    'questions' => 'course_session_questions',
                    'answers' => ['course_session_quiz_answers'],
                ],
                [
                    'questions' => 'course_knowledge_review_questions',
                    'answers' => ['course_knowledge_review_answers'],
                ],
                [
                    'questions' => 'course_assessment_questions',
                    'answers' => ['course_assessment_answers', 'course_assessment_answer_drafts'],
                ],
            ];

            foreach ($courseQuestionAnswerLinks as $link) {
                $qTable = $link['questions'];
                if (! Schema::hasTable($qTable) || ! Schema::hasColumn($qTable, 'question_type')) {
                    continue;
                }

                $legacyIds = DB::table($qTable)
                    ->where(function ($query) use ($legacyTypes): void {
                        $query->whereIn('question_type', $legacyTypes)
                            ->orWhereNull('question_type');
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                if ($legacyIds === []) {
                    continue;
                }

                foreach ($link['answers'] as $answerTable) {
                    if (Schema::hasTable($answerTable) && Schema::hasColumn($answerTable, 'question_id')) {
                        DB::table($answerTable)->whereIn('question_id', $legacyIds)->delete();
                    }
                }
            }

            // 3. Delete legacy/invalid questions across all 6 question tables
            foreach ($questionTables as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'question_type')) {
                    continue;
                }

                DB::table($table)
                    ->where(function ($query) use ($legacyTypes): void {
                        $query->whereIn('question_type', $legacyTypes)
                            ->orWhereNull('question_type');
                    })
                    ->delete();
            }

            // 4. Preserve historical finalized assessment grades for listening/phat_am
            //    where submission status is already 'graded' and points_earned was stored without teacher_graded_at.
            if (
                Schema::hasTable('course_assessment_answers')
                && Schema::hasTable('course_assessment_questions')
                && Schema::hasTable('course_assessment_submissions')
                && Schema::hasColumn('course_assessment_answers', 'teacher_graded_at')
            ) {
                $historicalRows = DB::table('course_assessment_answers as a')
                    ->join('course_assessment_questions as q', 'q.id', '=', 'a.question_id')
                    ->join('course_assessment_submissions as s', function ($join): void {
                        $join->on('s.course_assessment_id', '=', 'a.course_assessment_id')
                            ->on('s.user_id', '=', 'a.user_id');
                    })
                    ->whereIn('q.question_type', ['listening', 'phat_am'])
                    ->where('s.status', 'graded')
                    ->whereNotNull('a.points_earned')
                    ->whereNull('a.teacher_graded_at')
                    ->select(['a.id', 's.graded_at', 'a.updated_at'])
                    ->get();

                $now = now();
                foreach ($historicalRows as $row) {
                    DB::table('course_assessment_answers')
                        ->where('id', (int) $row->id)
                        ->update([
                            'teacher_graded_at' => $row->graded_at ?? $row->updated_at ?? $now,
                        ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Data cleanup migration: removed legacy/invalid question rows cannot be automatically restored.
    }
};
