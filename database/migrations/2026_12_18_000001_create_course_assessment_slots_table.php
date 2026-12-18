<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_assessment_slots', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('course_assessment_id');
            $table->date('slot_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['course_assessment_id', 'sort_order', 'slot_date'], 'course_assessment_slots_order_idx');
            $table->foreign('course_assessment_id', 'course_assessment_slots_assessment_fk')
                ->references('id')->on('course_assessments')->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_assessment_slots');
    }
};
