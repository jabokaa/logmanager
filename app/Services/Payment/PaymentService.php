<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\MarketplaceEventType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class PaymentService
{
    public const DRIVER_PERCENTAGE = 0.10;

    public function __construct(
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * Paga o motorista de um pedido entregue. Pode ser chamado quantas vezes
     * for preciso: o pagamento é criado uma vez só e nunca é pago duas vezes.
     *
     * Retorna null se o pedido ainda não pode ser pago (não entregue ou sem valor).
     */
    public function payDriver(Order $order, int $maxAttempts = 3): ?Payment
    {
        if ($order->status !== MarketplaceEventType::Delivered || $order->value === null) {
            return null;
        }

        // unique(order_id) + createOrFirst: dois processos ao mesmo tempo
        // acabam com o mesmo registro, nunca com dois.
        $payment = Payment::firstOrCreate(
            ['order_id' => $order->id],
            [
                'amount' => round((float) $order->value * self::DRIVER_PERCENTAGE, 2),
                'status' => PaymentStatus::Pending,
            ],
        );

        return $this->attempt($payment, $maxAttempts);
    }

    /**
     * Tenta pagar até $maxAttempts vezes. Se todas falharem, o pagamento fica
     * "failed" e não se perde: o payments:retry tenta de novo depois.
     */
    public function attempt(Payment $payment, int $maxAttempts = 3): Payment
    {
        for ($i = 0; $i < $maxAttempts; $i++) {
            if (! $this->claim($payment)) {
                break; // já pago, ou outro processo está pagando agora
            }

            try {
                $this->gateway->pay($payment->order->external_id, (float) $payment->amount);
            } catch (Throwable $e) {
                $this->mark($payment, PaymentStatus::Failed, ['last_error' => $e->getMessage()]);

                continue;
            }

            $this->mark($payment, PaymentStatus::Paid, ['paid_at' => now(), 'last_error' => null]);
            break;
        }

        return $payment->refresh();
    }

    /**
     * Tenta de novo todos os pagamentos que ainda não foram feitos.
     *
     * @return Collection<int, Payment>
     */
    public function retryUnpaid(int $maxAttempts = 3): Collection
    {
        return Payment::whereIn('status', [PaymentStatus::Pending, PaymentStatus::Failed])
            ->with('order')
            ->get()
            ->map(fn (Payment $payment) => $this->attempt($payment, $maxAttempts));
    }

    /**
     * Reserva o pagamento para este processo com um UPDATE condicional (atômico):
     * só um processo consegue passar de pending/failed para processing.
     * Pagamento já "paid" ou "processing" não é tocado.
     */
    private function claim(Payment $payment): bool
    {
        return Payment::whereKey($payment->id)
            ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Failed])
            ->update([
                'status' => PaymentStatus::Processing,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]) === 1;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function mark(Payment $payment, PaymentStatus $status, array $extra = []): void
    {
        Payment::whereKey($payment->id)->update(['status' => $status, 'updated_at' => now()] + $extra);
    }
}
