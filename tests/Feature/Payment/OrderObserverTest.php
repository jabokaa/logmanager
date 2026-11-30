<?php

namespace Tests\Feature\Payment;

use App\Enums\MarketplaceEventType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_paga_10_por_cento_quando_o_pedido_vira_delivered(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 150, 'status' => MarketplaceEventType::Shipped]);

        $order->update(['status' => MarketplaceEventType::Delivered]);

        $amounts = $order->payments()->pluck('amount')->all();
        $this->assertContains('15.00', $amounts);
    }

    public function test_nao_paga_quando_o_status_muda_para_outro_que_nao_delivered(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 150, 'status' => MarketplaceEventType::Created]);

        $order->update(['status' => MarketplaceEventType::Shipped]);

        $this->assertSame(0, $order->payments()->count());
    }

    public function test_delivered_sem_valor_so_paga_quando_o_valor_chega(): void
    {
        $order = Order::create(['external_id' => 'PED-1']);
        $order->update(['status' => MarketplaceEventType::Delivered]);

        $this->assertSame(0, $order->payments()->count());

        $order->update(['value' => 200]);

        $this->assertSame(['20.00'], $order->payments()->where('status', PaymentStatus::Approved)->pluck('amount')->all());
    }

    public function test_nao_paga_de_novo_em_outras_atualizacoes_do_pedido_entregue(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 100, 'status' => MarketplaceEventType::Shipped]);
        $order->update(['status' => MarketplaceEventType::Delivered]);
        $count = $order->payments()->count();

        $order->update(['store' => 'Outra loja']);

        $this->assertSame($count, $order->payments()->count());
    }
}
