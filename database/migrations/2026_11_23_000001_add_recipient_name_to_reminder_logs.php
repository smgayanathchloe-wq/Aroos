<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who each SMS/email was for, so the delivery history can show names (vendors and crew have no guest/pledge link). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminder_logs', function (Blueprint $table) {
            $table->string('recipient_name')->nullable()->after('recipient');
            $table->index(['reminder_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('reminder_logs', function (Blueprint $table) {
            $table->dropIndex(['reminder_id', 'status']);
            $table->dropColumn('recipient_name');
        });
    }
};
