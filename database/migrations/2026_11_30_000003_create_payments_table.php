<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pagamento do motorista: no máximo um por pedido.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // unique: é o banco que garante que o mesmo pedido nunca tem dois pagamentos.
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            // Usado pelo payments:retry para achar o que ainda não foi pago.
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
