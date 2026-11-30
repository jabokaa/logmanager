<?php

namespace App\Services;

/**
 * O que aconteceu com um evento: aplicado, ignorado (e por quê) ou com erro.
 */
final readonly class EventResult
{
    public const APPLIED = 'applied';

    public const IGNORED = 'ignored';

    public const ERROR = 'error';

    // Motivos de "ignored"
    public const DUPLICATE = 'duplicate';

    public const ORDER_FINAL = 'order_final';

    public const STALE = 'stale';

    public const REGRESSION = 'regression';

    public function __construct(
        public string $eventId,
        public string $orderId,
        public string $result,
        public ?string $reason = null,
        public ?string $detail = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'order_id' => $this->orderId,
            'result' => $this->result,
            'reason' => $this->reason,
            'detail' => $this->detail,
        ];
    }
}
