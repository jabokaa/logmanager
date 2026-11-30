<?php

namespace Tests\Feature;

use App\Enums\MarketplaceEventType;
use App\Enums\PaymentStatus;
use App\Models\MarketplaceEvent;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MarketplaceEventTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/marketplace/events';

    public function test_processa_o_payload_de_exemplo(): void
    {
        $response = $this->send($this->samplePayload());

        $response->assertStatus(202)->assertJsonPath('received', 10);

        $this->assertSame(9, MarketplaceEvent::count(), 'evt-004 repetido não deve ser salvo duas vezes');
        $this->assertOrder('PED-100', MarketplaceEventType::Delivered, 'Loja A', '150.00');
        $this->assertOrder('PED-200', MarketplaceEventType::Cancelled, 'Loja B', '80.00');
        $this->assertOrder('PED-300', MarketplaceEventType::Delivered, 'Loja C', '200.00');
    }

    public function test_informa_o_resultado_de_cada_evento(): void
    {
        $results = collect($this->send($this->samplePayload())->json('results'));

        $resultOf = fn (string $eventId) => $results->where('event_id', $eventId)->pluck('result')->all();

        $this->assertSame(['applied', 'duplicate'], $resultOf('evt-004'));
        $this->assertSame(['status_ignored'], $resultOf('evt-012'));
    }

    public function test_reenviar_eventos_ja_salvos_retorna_200(): void
    {
        $this->send($this->samplePayload())->assertStatus(202);

        $this->send($this->samplePayload())->assertStatus(200);

        $this->assertSame(9, MarketplaceEvent::count());
    }

    public function test_lote_com_algum_evento_novo_retorna_202(): void
    {
        $this->send([$this->event('evt-1', 'PED-1', 'created', '09:00', ['store' => 'Loja', 'value' => 10])]);

        $this->send([
            $this->event('evt-1', 'PED-1', 'created', '09:00', ['store' => 'Loja', 'value' => 10]),
            $this->event('evt-2', 'PED-1', 'shipped', '10:00'),
        ])->assertStatus(202);
    }

    public function test_status_com_data_atrasada_nao_atualiza_o_pedido(): void
    {
        $this->send([$this->event('evt-1', 'PED-1', 'shipped', '10:00')]);

        $this->send([$this->event('evt-2', 'PED-1', 'ready_to_ship', '09:00')])
            ->assertJsonPath('results.0.result', 'status_ignored');

        $this->assertOrder('PED-1', MarketplaceEventType::Shipped);
        $this->assertSame(2, MarketplaceEvent::count(), 'o evento atrasado continua salvo no histórico');
    }

    public function test_status_que_volta_no_fluxo_nao_atualiza_o_pedido(): void
    {
        $this->send([$this->event('evt-1', 'PED-1', 'shipped', '10:00')]);

        $this->send([$this->event('evt-2', 'PED-1', 'ready_to_ship', '11:00')])
            ->assertJsonPath('results.0.result', 'status_ignored');

        $this->assertOrder('PED-1', MarketplaceEventType::Shipped);
    }

    public function test_pedido_cancelado_nao_muda_mais_de_status(): void
    {
        $this->send([
            $this->event('evt-1', 'PED-1', 'created', '09:00', ['store' => 'Loja', 'value' => 10]),
            $this->event('evt-2', 'PED-1', 'cancelled', '09:05'),
            $this->event('evt-3', 'PED-1', 'shipped', '09:10'),
        ]);

        $this->assertOrder('PED-1', MarketplaceEventType::Cancelled);
    }

    public function test_created_atrasado_preenche_loja_e_valor_sem_mudar_o_status(): void
    {
        $this->send([$this->event('evt-1', 'PED-1', 'delivered', '12:00')]);

        $this->send([$this->event('evt-2', 'PED-1', 'created', '08:00', ['store' => 'Loja C', 'value' => 200])])
            ->assertJsonPath('results.0.result', 'status_ignored');

        $this->assertOrder('PED-1', MarketplaceEventType::Delivered, 'Loja C', '200.00');
    }

    public function test_created_cobra_o_valor_total_com_nova_tentativa_apos_falha(): void
    {
        $this->send([$this->event('evt-1', 'PED-1', 'created', '09:00', ['store' => 'Loja', 'value' => 100])]);

        $payments = Order::firstWhere('external_id', 'PED-1')->payments()->orderBy('id')->get();

        $this->assertSame([PaymentStatus::Failed, PaymentStatus::Approved], $payments->pluck('status')->all());
        $this->assertSame(['100.00', '100.00'], $payments->pluck('amount')->all());
    }

    public function test_created_duplicado_nao_cobra_de_novo(): void
    {
        $event = $this->event('evt-1', 'PED-1', 'created', '09:00', ['store' => 'Loja', 'value' => 100]);

        $this->send([$event]);
        $this->send([$event]);

        $this->assertSame(2, Order::firstWhere('external_id', 'PED-1')->payments()->count());
    }

    public function test_payload_invalido_retorna_422(): void
    {
        $this->send([
            ['event_id' => 'evt-1', 'order_id' => 'PED-1', 'type' => 'lost', 'occurred_at' => 'ontem'],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['0.type', '0.occurred_at', '0.payload']);

        $this->assertSame(0, MarketplaceEvent::count());
    }

    public function test_tipo_invalido_usa_a_mensagem_personalizada(): void
    {
        $this->send([$this->event('evt-1', 'PED-1', 'lost', '09:00')])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                '0.type' => 'O tipo do evento na posição 1 é inválido. Valores aceitos: created, ready_to_ship, shipped, delivered, cancelled.',
            ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    private function send(array $events): TestResponse
    {
        return $this->postJson(self::URL, $events);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function event(string $eventId, string $orderId, string $type, string $time, array $payload = []): array
    {
        return [
            'event_id' => $eventId,
            'order_id' => $orderId,
            'type' => $type,
            'occurred_at' => "2026-11-26T{$time}:00Z",
            'payload' => $payload,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function samplePayload(): array
    {
        return [
            $this->event('evt-001', 'PED-100', 'created', '09:00', ['store' => 'Loja A', 'value' => 150.00]),
            $this->event('evt-002', 'PED-100', 'ready_to_ship', '09:10'),
            $this->event('evt-004', 'PED-100', 'delivered', '11:00'),
            $this->event('evt-003', 'PED-100', 'shipped', '09:30'),
            $this->event('evt-004', 'PED-100', 'delivered', '11:00'),

            $this->event('evt-010', 'PED-200', 'created', '10:00', ['store' => 'Loja B', 'value' => 80.00]),
            $this->event('evt-011', 'PED-200', 'cancelled', '10:05'),
            $this->event('evt-012', 'PED-200', 'shipped', '10:20'),

            $this->event('evt-020', 'PED-300', 'delivered', '12:00'),
            $this->event('evt-021', 'PED-300', 'created', '08:00', ['store' => 'Loja C', 'value' => 200.00]),
        ];
    }

    private function assertOrder(string $externalId, MarketplaceEventType $status, ?string $store = null, ?string $value = null): void
    {
        $order = Order::firstWhere('external_id', $externalId);

        $this->assertNotNull($order, "Pedido {$externalId} não foi criado");
        $this->assertSame($status, $order->status);

        if ($store !== null) {
            $this->assertSame($store, $order->store);
            $this->assertSame($value, $order->value);
        }
    }
}
