<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Payment\PaymentService;
use App\Services\Payment\TesteGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(PaymentService::class);
    }

    public function test_charge_salva_o_pagamento_com_o_resultado_do_gateway(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 50]);

        $payment = $this->service->charge($order);

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame('TesteGateway', $payment->gateway);
        $this->assertSame('50.00', $payment->amount);
        $this->assertNull($payment->transaction_id);
    }

    public function test_charge_with_retry_tenta_de_novo_ate_aprovar(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 50]);

        $payment = $this->service->chargeWithRetry($order);

        $this->assertSame(PaymentStatus::Approved, $payment->status);
        $this->assertStringStartsWith('teste-', $payment->transaction_id);
        $this->assertSame(
            [PaymentStatus::Failed, PaymentStatus::Approved],
            $order->payments()->orderBy('id')->pluck('status')->all(),
        );
    }

    public function test_charge_with_retry_para_no_limite_de_tentativas(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 0]);

        $payment = $this->service->chargeWithRetry($order, maxAttempts: 3);

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame(3, $order->payments()->count());
    }

    public function test_charge_aceita_um_valor_diferente_do_pedido(): void
    {
        $order = Order::create(['external_id' => 'PED-1', 'value' => 100]);

        $payment = $this->service->charge($order, 10.0);

        $this->assertSame('10.00', $payment->amount);
    }

    public function test_service_usa_o_teste_gateway_por_padrao(): void
    {
        $this->assertInstanceOf(TesteGateway::class, app(\App\Contracts\PaymentGateway::class));
    }
}
