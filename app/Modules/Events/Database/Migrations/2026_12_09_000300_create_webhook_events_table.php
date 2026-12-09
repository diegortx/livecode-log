<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id(); // também serve como ordem de chegada (arrival sequence)
            $table->string('event_id')->unique(); // garantia final contra duplicidade
            $table->string('order_id');
            $table->string('type', 20);
            $table->timestamp('occurred_at', 6);
            $table->json('payload');
            $table->string('outcome', 10)->nullable();   // applied | ignored | error
            $table->string('reason', 40)->nullable();    // terminal_state, invalid_transition...
            $table->json('notes')->nullable();           // out_of_order, payload_mismatch...
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'occurred_at']); // replay busca todos os eventos do pedido
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
