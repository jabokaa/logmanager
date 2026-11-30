<?php

namespace Tests\Feature;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_processa_um_arquivo_json_pelo_terminal(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'eventos');
        file_put_contents($file, json_encode([
            ['event_id' => 'evt-1', 'order_id' => 'PED-1', 'type' => 'created', 'occurred_at' => '2026-11-26T09:00:00Z', 'payload' => ['store' => 'Loja', 'value' => 100]],
            ['event_id' => 'evt-2', 'order_id' => 'PED-1', 'type' => 'delivered', 'occurred_at' => '2026-11-26T10:00:00Z', 'payload' => []],
        ]));

        $this->artisan('marketplace:process', ['file' => $file])->assertSuccessful();

        $this->assertSame('10.00', Payment::sole()->amount);
    }

    public function test_arquivo_invalido_falha(): void
    {
        $this->artisan('marketplace:process', ['file' => '/nao/existe.json'])->assertFailed();
    }
}
