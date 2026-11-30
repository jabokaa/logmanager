<?php

namespace App\Observers;

use App\Enums\MarketplaceEventType;
use App\Models\Order;
use App\Services\Payment\PaymentService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Roda só depois do commit da transação: o gateway não é chamado
 * com a transação aberta, e se ela for desfeita nada é cobrado.
 */
class OrderObserver implements ShouldHandleEventsAfterCommit
{
    public const DELIVERED_PERCENTAGE = 0.10;

    public function __construct(
        private readonly PaymentService $payments,
    ) {}

    public function updated(Order $order): void
    {
        if ($order->status !== MarketplaceEventType::Delivered || $order->value === null) {
            return;
        }

        // Paga quando o status vira delivered. Se o "created" chegar depois do
        // "delivered", o valor só é preenchido depois: paga nesse momento.
        // (getOriginal não serve aqui: depois do commit ele já tem o valor novo.)
        if (! $order->wasChanged('status') && ! $order->wasChanged('value')) {
            return;
        }

        $amount = round((float) $order->value * self::DELIVERED_PERCENTAGE, 2);

        $this->payments->chargeWithRetry($order, $amount);
    }
}
