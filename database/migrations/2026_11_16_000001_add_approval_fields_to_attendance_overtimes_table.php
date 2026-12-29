<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_overtimes', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('overtime_minutes');
            $table->foreignId('approved_by_user_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by_user_id');
            $table->foreignId('rejected_by_user_id')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by_user_id');
            $table->string('decision_note', 500)->nullable()->after('rejected_at');

            $table->index('status');
        });

        // Existing history stays visible in overtime tables / balances.
        DB::table('attendance_overtimes')->update(['status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('attendance_overtimes', function (Blueprint $table) {
            $table->dropForeign(['approved_by_user_id']);
            $table->dropForeign(['rejected_by_user_id']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status',
                'approved_by_user_id',
                'approved_at',
                'rejected_by_user_id',
                'rejected_at',
                'decision_note',
            ]);
        });
    }
};
