<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMarketplaceEventsRequest;
use App\Models\Order;
use App\Services\EventResult;
use App\Services\MarketplaceEventService;
use Illuminate\Http\JsonResponse;

class MarketplaceEventController extends Controller
{
    public function __construct(
        private readonly MarketplaceEventService $service,
    ) {}

    /**
     * Recebe um lote de eventos do marketplace (array JSON na raiz).
     */
    public function store(StoreMarketplaceEventsRequest $request): JsonResponse
    {
        $results = collect($this->service->processBatch($request->validated()));

        // Se todos os eventos já tinham sido processados antes, nada mudou: 200.
        $allDuplicates = $results->every(fn (EventResult $r) => $r->reason === EventResult::DUPLICATE);

        $orders = Order::with('payment')
            ->whereIn('external_id', $results->pluck('orderId')->unique())
            ->get()
            ->map(fn (Order $order) => [
                'order_id' => $order->external_id,
                'status' => $order->status?->value,
                'value' => $order->value,
                'driver_payment' => $order->payment ? [
                    'amount' => $order->payment->amount,
                    'status' => $order->payment->status->value,
                    'attempts' => $order->payment->attempts,
                ] : null,
            ]);

        return response()->json([
            'received' => $results->count(),
            'results' => $results->map->toArray()->all(),
            'orders' => $orders,
        ], $allDuplicates ? 200 : 202);
    }
}
