<?php

namespace Tests\Support;

use App\Contracts\PaymentGateway;
use App\Exceptions\PaymentGatewayException;

/**
 * Gateway controlável nos testes: conta as chamadas e falha as primeiras $failures.
 */
class FakePaymentGateway implements PaymentGateway
{
    /** @var array<int, array{0: string, 1: float}> */
    public array $calls = [];

    public function __construct(public int $failures = 0) {}

    public function pay(string $orderId, float $amount): void
    {
        $this->calls[] = [$orderId, $amount];

        if ($this->failures > 0) {
            $this->failures--;

            throw new PaymentGatewayException('gateway fora do ar');
        }
    }
}
