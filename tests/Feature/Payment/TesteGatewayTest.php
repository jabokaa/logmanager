<?php

namespace Tests\Feature\Payment;

use App\Contracts\PaymentGateway;
use App\Exceptions\PaymentGatewayException;
use App\Services\Payment\TesteGateway;
use Tests\TestCase;

class TesteGatewayTest extends TestCase
{
    public function test_e_o_gateway_registrado_no_container(): void
    {
        $this->assertInstanceOf(TesteGateway::class, app(PaymentGateway::class));
    }

    public function test_falha_na_primeira_chamada_e_funciona_nas_seguintes(): void
    {
        $gateway = new TesteGateway;

        try {
            $gateway->pay('PED-1', 15.0);
            $this->fail('a primeira chamada deveria falhar');
        } catch (PaymentGatewayException) {
        }

        $gateway->pay('PED-1', 15.0);
        $gateway->pay('PED-1', 15.0);

        $this->addToAssertionCount(1);
    }

    public function test_a_primeira_falha_e_por_pedido(): void
    {
        $gateway = new TesteGateway;

        try {
            $gateway->pay('PED-1', 15.0);
        } catch (PaymentGatewayException) {
        }

        $this->expectException(PaymentGatewayException::class);
        $gateway->pay('PED-2', 20.0);
    }
}
