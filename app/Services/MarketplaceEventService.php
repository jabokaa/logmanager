<?php

namespace App\Services;

use App\Enums\MarketplaceEventType;
use App\Enums\PaymentStatus;
use App\Models\MarketplaceEvent;
use App\Models\Order;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MarketplaceEventService
{
    public const RESULT_APPLIED = 'applied';

    public const RESULT_DUPLICATE = 'duplicate';

    public const RESULT_STATUS_IGNORED = 'status_ignored';

    public function __construct(
        private readonly PaymentService $payments,
    ) {}

    /**
     * Processa um lote de eventos em ordem cronológica.
     *
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, array{event_id: string, order_id: string, result: string}>
     */
    public function processBatch(array $events): array
    {
        return collect($events)
            ->sortBy(fn (array $event) => Carbon::parse($event['occurred_at'])->getTimestamp())
            ->map(fn (array $event) => [
                'event_id' => $event['event_id'],
                'order_id' => $event['order_id'],
                'result' => $this->process($event),
            ])
            ->values()
            ->all();
    }

    /**
     * Salva o evento e atualiza o pedido.
     *
     * @param  array<string, mixed>  $data
     */
    public function process(array $data): string
    {
        $orderToCharge = null;

        $result = DB::transaction(function () use ($data, &$orderToCharge) {
            $order = Order::firstOrCreate(['external_id' => $data['order_id']]);

            // firstOrCreate usa createOrFirst por baixo, então também cobre
            // duas requisições salvando o mesmo event_id ao mesmo tempo.
            $event = MarketplaceEvent::firstOrCreate(
                ['event_id' => $data['event_id']],
                [
                    'order_id' => $order->id,
                    'type' => $data['type'],
                    'occurred_at' => Carbon::parse($data['occurred_at']),
                    'payload' => $data['payload'] ?? [],
                ],
            );

            if (! $event->wasRecentlyCreated) {
                return self::RESULT_DUPLICATE;
            }

            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            $result = $this->applyToOrder($order, $event);
            $order->save();

            // O "created" traz o valor do pedido: é o momento de cobrar.
            if ($event->type === MarketplaceEventType::Created) {
                $orderToCharge = $order;
            }

            return $result;
        });

        // Cobra fora da transação: o evento e o pedido já estão salvos
        // mesmo que o gateway falhe ou demore.
        if ($orderToCharge && ! $this->isPaid($orderToCharge)) {
            $this->payments->chargeWithRetry($orderToCharge);
        }

        return $result;
    }

    private function isPaid(Order $order): bool
    {
        return $order->payments()->where('status', PaymentStatus::Approved)->exists();
    }

    private function applyToOrder(Order $order, MarketplaceEvent $event): string
    {
        // Os dados do pedido vêm no "created", mesmo que ele chegue depois de outros eventos.
        if ($event->type === MarketplaceEventType::Created) {
            $order->store = $event->payload['store'] ?? $order->store;
            $order->value = $event->payload['value'] ?? $order->value;
        }

        if (! $this->shouldChangeStatus($order, $event)) {
            return self::RESULT_STATUS_IGNORED;
        }

        $order->status = $event->type;
        $order->status_changed_at = $event->occurred_at;

        return self::RESULT_APPLIED;
    }

    private function shouldChangeStatus(Order $order, MarketplaceEvent $event): bool
    {
        if ($order->status === null) {
            return true;
        }

        // Pedido entregue ou cancelado não muda mais (ex.: "shipped" depois de "cancelled").
        if ($order->status->isFinal()) {
            return false;
        }

        // Evento atrasado: aconteceu antes da última mudança de status.
        if (! $event->occurred_at->greaterThan($order->status_changed_at)) {
            return false;
        }

        // Cancelamento vale a partir de qualquer status não final.
        if ($event->type === MarketplaceEventType::Cancelled) {
            return true;
        }

        // Não volta no fluxo (ex.: "ready_to_ship" depois de "shipped").
        return $event->type->step() > $order->status->step();
    }
}
