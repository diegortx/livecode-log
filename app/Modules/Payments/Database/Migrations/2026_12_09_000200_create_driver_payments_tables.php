<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_payments', function (Blueprint $table) {
            $table->id();
            $table->string('order_id')->unique(); // 1 pagamento por pedido, garantido pelo banco
            $table->unsignedBigInteger('amount_cents')->nullable(); // nulo enquanto awaiting_value
            $table->string('status', 20)->index(); // retry busca por status
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // Trilha de auditoria: uma linha por chamada ao gateway (investigar reclamação de motorista).
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_payment_id')->constrained('driver_payments');
            $table->unsignedInteger('attempt_number');
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('started_at', 6);
            $table->timestamp('finished_at', 6)->nullable();
            $table->string('outcome', 20)->nullable(); // paid | failed | timeout | null (em andamento)
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['driver_payment_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('driver_payments');
    }
};
