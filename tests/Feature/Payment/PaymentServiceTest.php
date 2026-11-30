<?php

namespace Tests\Feature\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\MarketplaceEventType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    public function test_paga_10_por_cento_do_pedido_entregue(): void
    {
        $payment = $this->service()->payDriver($this->deliveredOrder(150));

        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('15.00', $payment->amount);
        $this->assertSame(1, $payment->attempts);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame([['PED-1', 15.0]], $this->gateway->calls);
    }

    public function test_nao_paga_pedido_nao_entregue_ou_sem_valor(): void
    {
        $notDelivered = Order::create(['external_id' => 'PED-1', 'value' => 100, 'status' => MarketplaceEventType::Shipped]);
        $withoutValue = Order::create(['external_id' => 'PED-2', 'status' => MarketplaceEventType::Delivered]);

        $this->assertNull($this->service()->payDriver($notDelivered));
        $this->assertNull($this->service()->payDriver($withoutValue));
        $this->assertSame(0, Payment::count());
    }

    public function test_tenta_de_novo_quando_o_gateway_falha(): void
    {
        $this->gateway->failures = 1;

        $payment = $this->service()->payDriver($this->deliveredOrder(100));

        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame(2, $payment->attempts);
        $this->assertNull($payment->last_error);
    }

    public function test_chamar_de_novo_nao_paga_duas_vezes(): void
    {
        $order = $this->deliveredOrder(100);

        $this->service()->payDriver($order);
        $this->service()->payDriver($order);
        $this->service()->retryUnpaid();

        $this->assertSame(1, Payment::count());
        $this->assertCount(1, $this->gateway->calls);
    }

    public function test_gateway_fora_do_ar_nao_perde_o_pagamento(): void
    {
        $this->gateway->failures = 99;
        $order = $this->deliveredOrder(100);

        $payment = $this->service()->payDriver($order, maxAttempts: 3);

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame(3, $payment->attempts);
        $this->assertSame('gateway fora do ar', $payment->last_error);

        // O gateway volta: o retry paga uma vez.
        $this->gateway->failures = 0;
        $this->service()->retryUnpaid();

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(4, $payment->attempts);
    }

    public function test_pagamento_em_processamento_por_outro_processo_nao_e_pago_de_novo(): void
    {
        $order = $this->deliveredOrder(100);
        $payment = Payment::create(['order_id' => $order->id, 'amount' => 10, 'status' => PaymentStatus::Processing]);

        $this->service()->attempt($payment);
        $this->service()->retryUnpaid();

        $this->assertSame([], $this->gateway->calls);
        $this->assertSame(PaymentStatus::Processing, $payment->refresh()->status);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private function deliveredOrder(float $value): Order
    {
        // saveQuietly: sem disparar o observer, para o teste chamar o service diretamente.
        $order = new Order(['external_id' => 'PED-1', 'value' => $value, 'status' => MarketplaceEventType::Delivered]);
        $order->saveQuietly();

        return $order;
    }
}
