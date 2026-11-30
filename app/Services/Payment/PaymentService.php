<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;

class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * Tenta cobrar até $maxAttempts vezes, parando na primeira aprovação.
     * Cada tentativa fica salva na tabela payments.
     * Sem $amount, cobra o valor total do pedido.
     */
    public function chargeWithRetry(Order $order, ?float $amount = null, int $maxAttempts = 3): Payment
    {
        for ($attempt = 1; ; $attempt++) {
            $payment = $this->charge($order, $amount);

            if ($payment->status === PaymentStatus::Approved || $attempt >= $maxAttempts) {
                return $payment;
            }
        }
    }

    /**
     * Registra o pagamento como pendente, chama o gateway e salva o status final.
     * Sem $amount, cobra o valor total do pedido.
     */
    public function charge(Order $order, ?float $amount = null): Payment
    {
        $amount ??= (float) $order->value;

        // Salvo antes de chamar o gateway: se o gateway falhar no meio, fica o registro "pending".
        $payment = $order->payments()->create([
            'gateway' => class_basename($this->gateway),
            'amount' => $amount,
            'status' => PaymentStatus::Pending,
        ]);

        $result = $this->gateway->pay($order, $amount);

        $payment->update([
            'status' => $result->success ? PaymentStatus::Approved : PaymentStatus::Failed,
            'transaction_id' => $result->transactionId,
            'message' => $result->message,
        ]);

        return $payment;
    }
}
