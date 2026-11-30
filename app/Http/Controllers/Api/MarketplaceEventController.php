<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMarketplaceEventsRequest;
use App\Services\MarketplaceEventService;
use Illuminate\Http\JsonResponse;

class MarketplaceEventController extends Controller
{
    /**
     * Recebe um lote de eventos do marketplace.
     *
     * Exemplo de payload (array JSON na raiz):
     * [
     *   { "event_id": "evt-001", "order_id": "PED-100", "type": "created",
     *     "occurred_at": "2026-11-26T09:00:00Z", "payload": { "store": "Loja A", "value": 150.00 } },
     *   { "event_id": "evt-002", "order_id": "PED-100", "type": "ready_to_ship",
     *     "occurred_at": "2026-11-26T09:10:00Z", "payload": {} }
     * ]
     */
    public function __construct(
        private readonly MarketplaceEventService $service,
    ) {}

    public function store(StoreMarketplaceEventsRequest $request): JsonResponse
    {
        $results = $this->service->processBatch($request->validated());

        // Se todos os eventos já tinham sido salvos antes, nada novo foi criado: 200.
        $allDuplicates = collect($results)
            ->every(fn (array $result) => $result['result'] === MarketplaceEventService::RESULT_DUPLICATE);

        return response()->json([
            'received' => count($results),
            'results' => $results,
        ], $allDuplicates ? 200 : 202);
    }
}
