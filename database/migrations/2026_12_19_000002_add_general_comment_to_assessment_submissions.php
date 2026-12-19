<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_assessment_submissions', function (Blueprint $table) {
            $table->text('general_comment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('course_assessment_submissions', function (Blueprint $table) {
            $table->dropColumn('general_comment');
        });
    }
};
