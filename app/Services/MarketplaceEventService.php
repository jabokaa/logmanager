<?php

namespace App\Services;

use App\Enums\MarketplaceEventType;
use App\Models\MarketplaceEvent;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MarketplaceEventService
{
    /**
     * Processa um lote de eventos em ordem cronológica (occurred_at).
     * Um evento com erro não interrompe os outros.
     *
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, EventResult>
     */
    public function processBatch(array $events): array
    {
        return collect($events)
            ->sortBy(fn (array $event) => Carbon::parse($event['occurred_at'])->getTimestamp())
            ->map(function (array $event) {
                try {
                    return $this->process($event);
                } catch (Throwable $e) {
                    Log::error('Falha ao processar evento do marketplace', ['event' => $event, 'exception' => $e]);

                    return new EventResult($event['event_id'], $event['order_id'], EventResult::ERROR, detail: $e->getMessage());
                }
            })
            ->values()
            ->all();
    }

    /**
     * Salva o evento e atualiza o pedido numa transação.
     * O pagamento do motorista é disparado pelo OrderObserver depois do commit.
     *
     * @param  array<string, mixed>  $data
     */
    public function process(array $data): EventResult
    {
        return DB::transaction(function () use ($data) {
            $order = Order::firstOrCreate(['external_id' => $data['order_id']]);

            // event_id é unique e firstOrCreate usa createOrFirst: também cobre
            // dois processos salvando o mesmo evento ao mesmo tempo.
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
                return $this->result($event, EventResult::IGNORED, EventResult::DUPLICATE, 'event_id já processado');
            }

            // Trava o pedido: dois eventos do mesmo pedido não decidem o status ao mesmo tempo.
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            $result = $this->applyToOrder($order, $event);
            $order->save();

            return $result;
        });
    }

    private function applyToOrder(Order $order, MarketplaceEvent $event): EventResult
    {
        // O "created" traz loja e valor. Mesmo atrasado (PED-300), os dados são usados.
        $filledData = false;
        if ($event->type === MarketplaceEventType::Created) {
            $order->store = $event->payload['store'] ?? $order->store;
            $order->value = $event->payload['value'] ?? $order->value;
            $filledData = $order->isDirty(['store', 'value']);
        }

        $ignored = $this->whyStatusIsIgnored($order, $event);

        if ($ignored === null) {
            $previous = $order->status?->value ?? 'nenhum';
            $order->status = $event->type;
            $order->status_changed_at = $event->occurred_at;

            return $this->result($event, EventResult::APPLIED, detail: "status {$previous} -> {$event->type->value}");
        }

        [$reason, $detail] = $ignored;

        if ($filledData) {
            return $this->result($event, EventResult::APPLIED, $reason, "loja e valor preenchidos; status mantido: {$detail}");
        }

        return $this->result($event, EventResult::IGNORED, $reason, $detail);
    }

    /**
     * @return array{0: string, 1: string}|null null quando o status deve mudar
     */
    private function whyStatusIsIgnored(Order $order, MarketplaceEvent $event): ?array
    {
        $current = $order->status;

        if ($current === null) {
            return null;
        }

        if ($current->isFinal()) {
            return [EventResult::ORDER_FINAL, "pedido já está em {$current->value}"];
        }

        if (! $event->occurred_at->greaterThan($order->status_changed_at)) {
            return [EventResult::STALE, "ocorreu antes do status atual ({$current->value} em {$order->status_changed_at->toIso8601ZuluString()})"];
        }

        if ($event->type !== MarketplaceEventType::Cancelled && $event->type->step() <= $current->step()) {
            return [EventResult::REGRESSION, "{$event->type->value} voltaria o pedido de {$current->value}"];
        }

        return null;
    }

    private function result(MarketplaceEvent $event, string $result, ?string $reason = null, ?string $detail = null): EventResult
    {
        return new EventResult($event->event_id, $event->order->external_id, $result, $reason, $detail);
    }
}
