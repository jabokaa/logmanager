<?php

namespace Tests\Feature\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\MarketplaceEventType;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class OrderObserverTest extends TestCase
{
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    public function test_paga_10_por_cento_quando_o_pedido_vira_delivered(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 150, 'status' => MarketplaceEventType::Shipped]);

        $order->update(['status' => MarketplaceEventType::Delivered]);

        $this->assertSame([['PED-1', 15.0]], $this->gateway->calls);
    }

    public function test_nao_paga_em_outros_status(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 150, 'status' => MarketplaceEventType::Created]);

        $order->update(['status' => MarketplaceEventType::Shipped]);
        $order->update(['status' => MarketplaceEventType::Cancelled]);

        $this->assertSame([], $this->gateway->calls);
    }

    public function test_delivered_sem_valor_so_paga_quando_o_valor_chega(): void
    {
        $order = Order::create(['external_id' => 'PED-1']);
        $order->update(['status' => MarketplaceEventType::Delivered]);

        $this->assertSame([], $this->gateway->calls);

        $order->update(['value' => 200]);

        $this->assertSame([['PED-1', 20.0]], $this->gateway->calls);
    }

    public function test_outras_atualizacoes_do_pedido_entregue_nao_pagam_de_novo(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 100, 'status' => MarketplaceEventType::Shipped]);
        $order->update(['status' => MarketplaceEventType::Delivered]);

        $order->update(['store' => 'Outra loja']);
        $order->update(['value' => 300]);

        $this->assertCount(1, $this->gateway->calls);
    }
}
