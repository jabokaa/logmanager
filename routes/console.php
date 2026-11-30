<?php

use App\Http\Requests\StoreMarketplaceEventsRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Services\EventResult;
use App\Services\MarketplaceEventService;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('marketplace:process {file : Arquivo JSON com a lista de eventos}', function (MarketplaceEventService $service) {
    $events = json_decode((string) @file_get_contents($this->argument('file')), true);

    if (! is_array($events)) {
        $this->error('Arquivo não encontrado ou JSON inválido.');

        return 1;
    }

    $validator = Validator::make($events, (new StoreMarketplaceEventsRequest)->rules());
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $results = $service->processBatch($validator->validated());

    $this->table(['event_id', 'pedido', 'resultado', 'motivo', 'detalhe'], array_map(
        fn (EventResult $r) => [$r->eventId, $r->orderId, $r->result, $r->reason, $r->detail],
        $results,
    ));

    $this->table(['pedido', 'status', 'valor', 'pagamento motorista', 'status pagamento', 'tentativas'],
        Order::with('payment')->orderBy('external_id')->get()->map(fn (Order $o) => [
            $o->external_id, $o->status?->value, $o->value, $o->payment?->amount, $o->payment?->status->value, $o->payment?->attempts,
        ]),
    );
})->purpose('Processa um arquivo JSON de eventos do marketplace');

Artisan::command('payments:retry', function (PaymentService $payments) {
    $retried = $payments->retryUnpaid();

    $this->table(['pedido', 'valor', 'status', 'tentativas', 'último erro'], $retried->map(fn (Payment $p) => [
        $p->order->external_id, $p->amount, $p->status->value, $p->attempts, $p->last_error,
    ]));
})->purpose('Tenta de novo os pagamentos de motorista que falharam');

// Garante que um pagamento que falhou em todas as tentativas não fica esquecido.
Schedule::command('payments:retry')->everyFiveMinutes()->withoutOverlapping();
