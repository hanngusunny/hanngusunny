<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('online_rooms') || Schema::hasColumn('online_rooms', 'is_quick')) {
            return;
        }

        Schema::table('online_rooms', function (Blueprint $table) {
            $table->boolean('is_quick')->default(false)->after('waiting_room');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('online_rooms') || ! Schema::hasColumn('online_rooms', 'is_quick')) {
            return;
        }

        Schema::table('online_rooms', function (Blueprint $table) {
            $table->dropColumn('is_quick');
        });
    }
};
