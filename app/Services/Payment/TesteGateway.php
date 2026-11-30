<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Exceptions\PaymentGatewayException;
use Illuminate\Support\Facades\Cache;

/**
 * Gateway falso: falha na primeira chamada de cada pedido
 * e funciona da segunda em diante.
 */
class TesteGateway implements PaymentGateway
{
    public function pay(string $orderId, float $amount): void
    {
        // Cache::add só grava se a chave não existir e devolve true nesse caso,
        // ou seja, é true apenas na primeira chamada deste pedido.
        if (Cache::add("teste-gateway:first-attempt:{$orderId}", true)) {
            throw new PaymentGatewayException("Falha simulada na primeira chamada do pedido {$orderId}.");
        }
    }
}
