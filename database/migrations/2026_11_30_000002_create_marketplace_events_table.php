<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique(); // garante idempotência: o mesmo evento não é salvo duas vezes
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->timestamp('occurred_at');
            $table->json('payload');
            $table->timestamps();

            $table->index(['order_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_events');
    }
};
