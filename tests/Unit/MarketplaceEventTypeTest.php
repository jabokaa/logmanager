<?php

namespace Tests\Unit;

use App\Enums\MarketplaceEventType;
use PHPUnit\Framework\TestCase;

class MarketplaceEventTypeTest extends TestCase
{
    public function test_delivered_e_cancelled_sao_finais(): void
    {
        $finals = array_filter(MarketplaceEventType::cases(), fn ($type) => $type->isFinal());

        $this->assertSame([MarketplaceEventType::Delivered, MarketplaceEventType::Cancelled], array_values($finals));
    }

    public function test_steps_seguem_a_ordem_do_fluxo(): void
    {
        $this->assertSame(
            [1, 2, 3, 4],
            array_map(fn ($type) => $type->step(), [
                MarketplaceEventType::Created,
                MarketplaceEventType::ReadyToShip,
                MarketplaceEventType::Shipped,
                MarketplaceEventType::Delivered,
            ]),
        );
        $this->assertNull(MarketplaceEventType::Cancelled->step());
    }

    public function test_values_lista_todos_os_tipos(): void
    {
        $this->assertSame(
            ['created', 'ready_to_ship', 'shipped', 'delivered', 'cancelled'],
            MarketplaceEventType::values(),
        );
    }
}
