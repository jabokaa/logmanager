<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Gateway de teste: não chama nenhum serviço externo.
 *
 * Simulação: a primeira chamada de cada pedido sempre falha
 * e as chamadas seguintes do mesmo pedido são aprovadas.
 */
class TesteGateway implements PaymentGateway
{
    public function pay(Order $order, float $amount): PaymentResult
    {
        if ($amount <= 0) {
            return new PaymentResult(
                success: false,
                message: "Pedido {$order->external_id} sem valor para cobrar.",
            );
        }

        // Cache::add só grava se a chave não existir e devolve true nesse caso,
        // ou seja, é true apenas na primeira chamada deste pedido.
        if (Cache::add($this->attemptKey($order), true)) {
            return new PaymentResult(
                success: false,
                message: "Falha simulada na primeira tentativa do pedido {$order->external_id}.",
            );
        }

        return new PaymentResult(
            success: true,
            transactionId: 'teste-'.Str::uuid(),
            message: "Pagamento de {$amount} aprovado para o pedido {$order->external_id}.",
        );
    }

    private function attemptKey(Order $order): string
    {
        return "teste-gateway:first-attempt:{$order->id}";
    }
}
