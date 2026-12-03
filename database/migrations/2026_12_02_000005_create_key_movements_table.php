<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('key_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('key_id')->constrained('keys')->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained('reservations')->restrictOnDelete();
            $table->string('kind', 20);
            $table->timestamp('occurred_at');
            $table->foreignId('responsible_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // Cada reserva tem no máximo uma retirada e uma devolução.
            $table->unique(['reservation_id', 'kind']);
            $table->index(['key_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('key_movements');
    }
};
