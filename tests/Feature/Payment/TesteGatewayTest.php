<?php

namespace Tests\Feature\Payment;

use App\Models\Order;
use App\Services\Payment\TesteGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TesteGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_falha_na_primeira_chamada_e_aprova_as_seguintes(): void
    {
        $gateway = new TesteGateway;
        $order = Order::create(['external_id' => 'PED-1', 'value' => 100]);

        $this->assertFalse($gateway->pay($order, 100)->success);
        $this->assertTrue($gateway->pay($order, 100)->success);
        $this->assertTrue($gateway->pay($order, 100)->success);
    }

    public function test_a_primeira_falha_e_por_pedido(): void
    {
        $gateway = new TesteGateway;
        $first = Order::create(['external_id' => 'PED-1', 'value' => 100]);
        $second = Order::create(['external_id' => 'PED-2', 'value' => 100]);

        $gateway->pay($first, 100);

        $this->assertFalse($gateway->pay($second, 100)->success);
    }

    public function test_recusa_valor_zero_sem_gastar_a_primeira_tentativa(): void
    {
        $gateway = new TesteGateway;
        $order = Order::create(['external_id' => 'PED-1']);

        $this->assertFalse($gateway->pay($order, 0)->success);
        $this->assertFalse($gateway->pay($order, 100)->success, 'a falha simulada ainda deve acontecer');
        $this->assertTrue($gateway->pay($order, 100)->success);
    }
}
