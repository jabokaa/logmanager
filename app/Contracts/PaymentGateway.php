<?php

namespace App\Contracts;

use App\Exceptions\PaymentGatewayException;

interface PaymentGateway
{
    /**
     * Registra o pagamento do motorista no serviço externo.
     *
     * @throws PaymentGatewayException quando o serviço falha ou demora demais
     */
    public function pay(string $orderId, float $amount): void;
}
