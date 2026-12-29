<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_assessment_submissions') || Schema::hasColumn('course_assessment_submissions', 'general_comment')) {
            return;
        }

        Schema::table('course_assessment_submissions', function (Blueprint $table) {
            $table->text('general_comment')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('course_assessment_submissions') || ! Schema::hasColumn('course_assessment_submissions', 'general_comment')) {
            return;
        }

        Schema::table('course_assessment_submissions', function (Blueprint $table) {
            $table->dropColumn('general_comment');
        });
    }
};
