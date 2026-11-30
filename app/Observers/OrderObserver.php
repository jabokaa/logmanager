<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Payment\PaymentService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Roda só depois do commit: o gateway não é chamado com a transação aberta,
 * e se a transação for desfeita nada é pago.
 */
class OrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly PaymentService $payments,
    ) {}

    public function updated(Order $order): void
    {
        // Status virou delivered, ou o valor chegou (o "created" atrasado do PED-300).
        // payDriver confere se o pedido está entregue e tem valor, e é idempotente.
        if ($order->wasChanged('status') || $order->wasChanged('value')) {
            $this->payments->payDriver($order);
        }
    }
}
