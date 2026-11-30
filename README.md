# Processador de eventos do marketplace

Recebe eventos de pedidos (webhooks do marketplace), mantém o status de cada pedido e paga o motorista (10% do valor) quando o pedido é entregue, sem pagar duas vezes e sem perder pagamento quando o gateway falha.

Feito em Laravel 13 + SQLite.

## Como rodar

```sh
docker compose up -d --build                  # API em http://localhost:8000
APP_PORT=8081 docker compose up -d --build    # se a porta 8000 estiver ocupada
```

**Pelo terminal**, com um arquivo JSON:

```sh
docker compose cp eventos.json app:/tmp/eventos.json
docker compose exec app php artisan marketplace:process /tmp/eventos.json
```

**Pela API:**

```sh
curl -X POST http://localhost:8000/api/marketplace/events \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d @eventos.json
```

**Testes:**

```sh
docker compose exec app php artisan test
```

**Tentar de novo os pagamentos que falharam** (também agendado a cada 5 minutos):

```sh
docker compose exec app php artisan payments:retry
```

## Resultado com os dados de exemplo

| Pedido  | Status final | Pagamento ao motorista             |
|---------|--------------|------------------------------------|
| PED-100 | delivered    | R$ 15,00, uma vez (2 tentativas)   |
| PED-200 | cancelled    | nenhum                             |
| PED-300 | delivered    | R$ 20,00, uma vez (2 tentativas)   |

Cada evento volta com `result` (`applied`, `ignored` ou `error`), `reason` e `detail`:

| reason        | quando                                                          |
|---------------|-----------------------------------------------------------------|
| `duplicate`   | o `event_id` já foi processado                                  |
| `order_final` | o pedido já está em `delivered` ou `cancelled`                  |
| `stale`       | o evento ocorreu antes da última mudança de status do pedido    |
| `regression`  | o evento faria o pedido voltar no fluxo (ex.: `shipped` → `ready_to_ship`) |

A API responde `202` quando algo novo foi processado e `200` quando todos os eventos do lote já existiam.

## Decisões

### Eventos repetidos
`marketplace_events.event_id` é `unique`. O evento é gravado com `firstOrCreate`, que usa `createOrFirst` por baixo: se dois processos tentarem gravar o mesmo evento ao mesmo tempo, o segundo cai na restrição do banco e recebe o registro existente. Evento repetido volta como `ignored / duplicate` e não mexe no pedido.

### Eventos fora de ordem
- Dentro de um lote, os eventos são ordenados por `occurred_at` antes de processar.
- Entre lotes diferentes, o pedido guarda `status_changed_at`. Um evento só muda o status se:
  1. o status atual não é final (`delivered` e `cancelled` são finais);
  2. ocorreu depois da última mudança de status;
  3. avança no fluxo `created → ready_to_ship → shipped → delivered` (`cancelled` vale a partir de qualquer status não final).
- Todo evento é gravado, mesmo os ignorados: a tabela de eventos é o histórico completo do pedido.

### PED-300: `delivered` antes do `created`
**Escolha: aceitar o `delivered` e pagar quando o valor chegar.**

O `delivered` é o fato mais importante (o motorista fez a entrega) e não deve ser descartado só porque o `created` atrasou. O pedido vai para `delivered` na hora, mas o pagamento depende do valor, que só vem no `created`. Quando o `created` chega, ele preenche loja e valor (o status continua `delivered`), e nesse momento o motorista é pago.

Num mesmo lote isso nem aparece, porque o lote é ordenado por `occurred_at` e o `created` (08:00) é processado antes do `delivered` (12:00). O caso só acontece quando eles chegam em requisições separadas, e está coberto por teste.

Alternativa descartada: rejeitar ou segurar o `delivered` até o `created` chegar. Isso exigiria uma fila de eventos pendentes e, se o `created` nunca chegar, o pedido ficaria preso num status errado.

### Nunca pagar duas vezes
- `payments.order_id` é `unique`: o banco garante no máximo um pagamento de motorista por pedido.
- Antes de chamar o gateway, o processo reserva o pagamento com um `UPDATE ... WHERE status IN ('pending','failed')`, que vira `processing`. É atômico: se dois processos tentarem, só um consegue, e o outro não chama o gateway.
- Pagamento `paid` nunca é tocado de novo. Reprocessar os mesmos eventos ou rodar o `payments:retry` não gera nova chamada.

### Não perder pagamento quando o gateway falha
- Cada pagamento tenta até 3 vezes na hora. Se todas falharem, fica `failed`, com `attempts` e `last_error` gravados.
- O `payments:retry`, agendado a cada 5 minutos, tenta de novo tudo o que está `pending` ou `failed`.
- O pagamento é disparado por um observer (`OrderObserver`) com `ShouldHandleEventsAfterCommit`: o gateway só é chamado depois que o status `delivered` foi gravado, e nunca com a transação aberta.

### Limitação conhecida: gateway que demora
Se o processo cair depois de chamar o gateway e antes de gravar `paid`, o pagamento fica em `processing`. Nesse caso não dá para saber se o gateway pagou ou não. Por isso o `payments:retry` **não** tenta de novo pagamentos em `processing`: eles precisam de conferência manual.

Com o gateway real, a solução é mandar uma chave de idempotência (por exemplo, o `id` do pagamento) para o gateway recusar o segundo pagamento. A interface `pay(string $orderId, float $amount)` do enunciado não tem esse parâmetro.

## Estrutura

| Arquivo | Papel |
|---|---|
| `app/Services/MarketplaceEventService.php` | processa os eventos e decide o status |
| `app/Services/EventResult.php` | resultado de cada evento (applied / ignored / error) |
| `app/Services/Payment/PaymentService.php` | pagamento do motorista: reserva, tentativas, retry |
| `app/Observers/OrderObserver.php` | dispara o pagamento quando o pedido vira `delivered` |
| `app/Contracts/PaymentGateway.php` | interface `pay(string $orderId, float $amount): void` |
| `app/Services/Payment/TesteGateway.php` | gateway falso: falha na 1ª chamada de cada pedido |
| `routes/console.php` | comandos `marketplace:process` e `payments:retry` |

### Tabelas

- **orders**: `external_id` (unique), `store`, `value`, `status`, `status_changed_at`
- **marketplace_events**: `event_id` (unique), `order_id`, `type`, `occurred_at`, `payload`; índice em `(order_id, occurred_at)`
- **payments**: `order_id` (unique), `amount`, `status`, `attempts`, `last_error`, `paid_at`; índice em `status`
