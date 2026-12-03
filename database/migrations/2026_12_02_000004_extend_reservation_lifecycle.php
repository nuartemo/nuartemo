<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            // O enum original não aceitava checked_out/returned; os valores atuais são preservados.
            $table->string('status', 20)->default('pending')->change();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_reason', 500)->nullable();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('return_notes', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->index(['status', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex(['status', 'starts_at', 'ends_at']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('checked_out_by');
            $table->dropConstrainedForeignId('returned_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['decision_reason', 'return_notes', 'cancelled_at', 'cancel_reason']);
        });
    }
};
