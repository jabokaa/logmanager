<?php

namespace App\Enums;

enum MarketplaceEventType: string
{
    case Created = 'created';
    case ReadyToShip = 'ready_to_ship';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Status finais: depois deles o pedido não muda mais de status.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Cancelled], true);
    }

    /**
     * Posição do status no fluxo do pedido. Cancelled não tem posição:
     * pode acontecer a partir de qualquer status não final.
     */
    public function step(): ?int
    {
        return match ($this) {
            self::Created => 1,
            self::ReadyToShip => 2,
            self::Shipped => 3,
            self::Delivered => 4,
            self::Cancelled => null,
        };
    }
}
