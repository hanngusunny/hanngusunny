<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_assessments') && ! Schema::hasColumn('course_assessments', 'is_selected')) {
            Schema::table('course_assessments', function (Blueprint $table) {
                $table->boolean('is_selected')->default(true)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_assessments') && Schema::hasColumn('course_assessments', 'is_selected')) {
            Schema::table('course_assessments', function (Blueprint $table) {
                $table->dropColumn('is_selected');
            });
        }
    }
};
