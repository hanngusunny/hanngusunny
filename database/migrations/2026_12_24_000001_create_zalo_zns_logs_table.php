<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zalo_zns_logs')) {
            return;
        }

        Schema::create('zalo_zns_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('course_id')->index();
            $table->unsignedInteger('user_id')->index();
            $table->unsignedInteger('teacher_id')->nullable()->index();
            $table->unsignedInteger('evaluation_id')->nullable()->index();
            $table->string('eval_period', 20)->index();
            $table->string('phone', 32)->default('');
            $table->string('template_id', 64)->nullable();
            $table->string('status', 20)->default('pending'); // sent | failed | skipped
            $table->string('msg_id', 100)->nullable();
            $table->integer('error_code')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->longText('payload_json')->nullable();
            $table->longText('response_json')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['course_id', 'user_id', 'eval_period'], 'zalo_zns_course_user_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zalo_zns_logs');
    }
};
