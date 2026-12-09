# Live Coding — Processador de eventos de pedidos

Processador de webhooks de um marketplace para uma plataforma de entregas no mesmo dia.
Mantém o status de cada pedido e paga o motorista (10% do valor) **uma única vez** quando o pedido é entregue —
mesmo com eventos **repetidos**, **fora de ordem** e com o **gateway de pagamento falhando ou demorando**.

> Stack: PHP 8.2 · Laravel 12 · Pest · SQLite (testes em memória)

---

## Sumário

- [O problema](#o-problema)
- [Como rodar](#como-rodar)
- [Arquitetura](#arquitetura)
- [Decisões de design (e por quê)](#decisões-de-design-e-por-quê)
- [Estado atual — etapas entregues](#estado-atual--etapas-entregues)
- [O que falta](#o-que-falta)
- [Pontos para a conversa final](#pontos-para-a-conversa-final)

---

## O problema

Cada evento chega neste formato:

```json
{ "event_id": "evt-001", "order_id": "PED-100", "type": "created",
  "occurred_at": "2026-11-26T09:00:00Z", "payload": { "store": "Loja A", "value": 150.00 } }
```

Ciclo de vida: `created -> ready_to_ship -> shipped -> delivered` (`cancelled` antes de `delivered`).
Ao chegar em `delivered`, chama-se `PaymentGateway::pay(string $orderId, float $amount): void` com 10% do valor.

O processador precisa:

1. Manter o status atual correto de cada pedido.
2. Nunca pagar o mesmo pedido duas vezes (inclusive rodando de novo).
3. Não perder pagamento quando o gateway falha.
4. Deixar claro o que aconteceu com cada evento: aplicado, ignorado (e por quê) ou erro.

Resultado esperado com os dados de exemplo:

| Pedido  | Status final | Pagamento ao motorista |
|---------|--------------|------------------------|
| PED-100 | delivered    | R$ 15,00, uma única vez |
| PED-200 | cancelled    | nenhum                 |
| PED-300 | delivered    | R$ 20,00, uma única vez |

---

## Como rodar

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan test                    # suite completa
php artisan test --filter=Payments  # só um módulo
php artisan payments:retry          # retenta pagamentos pendentes
```

---

## Arquitetura

Módulos com **baixo acoplamento**, cada um com Controllers / Services / Repositories / Models próprios.
Módulos só conversam por **contratos (interfaces) e DTOs** — nunca por models Eloquent de outro módulo.

```
app/Modules/
├── Orders/      estado do pedido
│   ├── Contracts/        OrderStateServiceInterface, OrderRepositoryInterface
│   │   └── DTO/          TimelineEvent, EventDecision, OrderSnapshot
│   ├── Domain/           OrderStateMachine (regras de transição — função pura)
│   ├── Enums/            OrderStatus, TransitionRejection
│   ├── Models/           Order
│   ├── Repositories/     EloquentOrderRepository
│   ├── Services/         OrderStateService (replay)
│   └── Database/Migrations/
├── Payments/    pagamento do motorista
│   ├── Contracts/        PaymentGateway, DriverPaymentServiceInterface, DriverPaymentRepositoryInterface
│   ├── Gateways/         FlakyFakeGateway
│   ├── Exceptions/       PaymentFailedException, PaymentTimeoutException
│   ├── Enums/            PaymentStatus
│   ├── Models/           DriverPayment, PaymentAttempt
│   ├── Repositories/     EloquentDriverPaymentRepository
│   ├── Services/         DriverPaymentService
│   ├── Console/          payments:retry
│   └── Database/Migrations/
└── Events/      entrada dos webhooks e orquestração
    ├── Contracts/        EventRepositoryInterface
    ├── DTO/              IncomingEvent, EventResult
    ├── Enums/            EventOutcome
    ├── Validation/       EventValidator
    ├── Mappers/          TimelineEventMapper (WebhookEvent -> TimelineEvent)
    ├── Models/           WebhookEvent
    ├── Repositories/     EloquentEventRepository
    ├── Services/         EventIngestionService
    └── Database/Migrations/
```

Dependências: `Events -> Orders\Contracts` e `Events -> Payments\Contracts`. `Orders` e `Payments` não conhecem ninguém.
Cada módulo tem seu `ServiceProvider` (em `bootstrap/providers.php`), que registra os bindings e as próprias migrations.

### Modelo de dados

| Tabela | Chave/índices | Para quê |
|---|---|---|
| `orders` | `UNIQUE(order_id)`, `INDEX(status)` | estado atual do pedido; `value_cents` nulo até o `created` chegar |
| `webhook_events` | `UNIQUE(event_id)`, `INDEX(order_id, occurred_at)` | todo evento recebido + resultado (`outcome`, `reason`, `notes`); `id` = ordem de chegada |
| `driver_payments` | `UNIQUE(order_id)`, `INDEX(status)` | 1 pagamento por pedido, com status e nº de tentativas |
| `payment_attempts` | `UNIQUE(driver_payment_id, attempt_number)` | auditoria: 1 linha por chamada ao gateway |

---

## Decisões de design (e por quê)

### 1. Fora de ordem → **replay** da linha do tempo
Todo evento é guardado. A cada evento novo, o estado do pedido é **recalculado** a partir de todos os eventos dele,
ordenados por `occurred_at` (empate: posição no ciclo; depois `event_id`).
**Por quê:** o estado final não depende da ordem de chegada — testado com as 24 permutações do PED-100.
Rejeitar eventos fora de ordem perderia dados e não resolveria o PED-300.

### 2. PED-300 (`delivered` antes do `created`) → pedido entregue, pagamento **aguarda o valor**
O pedido nasce com status `none` e vai para `delivered`; o pagamento fica `awaiting_value`.
Quando o `created` chega, ele traz loja/valor e o pagamento é feito.
**Por quê:** a entrega aconteceu — o motorista tem direito. Só não dá para pagar sem saber o valor.

### 3. Regras de transição
- de `none` vai para qualquer status; só avança (pode pular etapas); `cancelled` vale antes de `delivered`;
- `delivered` e `cancelled` são terminais;
- motorista já pago → `cancelled` atrasado é ignorado (`already_paid`) e registrado como anomalia.

**Por quê:** a máquina de estados é uma **função pura** (`OrderStateMachine`), testável sem banco.

### 4. Resultado por evento
| outcome | reason / notes | quando |
|---|---|---|
| `applied` | — / `out_of_order` | mudou o estado (ou é válido na linha do tempo mas chegou atrasado) |
| `ignored` | `duplicate` (+ `payload_mismatch`) | `event_id` já visto |
| `ignored` | `terminal_state`, `invalid_transition`, `already_paid` | não altera o pedido |
| `error` | `invalid_event` + detalhe | evento malformado (tipo desconhecido, sem campos, `created` sem `value`) |

**Por quê:** falha de pagamento **não é erro do evento** — o `delivered` foi aplicado; o status do pagamento vai em campo separado.
Um evento inválido nunca derruba o lote (o validador não lança exceção).

### 5. Duplicados → deduplicação + `UNIQUE` no banco
A aplicação checa, e a constraint `UNIQUE(event_id)` é a garantia final (inclusive com processos concorrentes).

### 6. Pagamento em 3 passos (o ponto mais crítico)
1. **Reserva**: transação curta com `SELECT ... FOR UPDATE`; status → `processing`; grava a tentativa.
2. **Chama o gateway fora da transação** — não segura lock durante I/O externo lento.
3. **Desfecho**: sucesso → `paid`; erro explícito → `pending` (retentável); **timeout/erro inesperado → `unknown`**.

**Por quê:** se o gateway pagou mas a resposta deu timeout, retentar pagaria **duas vezes**.
`unknown` não é retentado automaticamente — exige reconciliação. Há teste provando esse cenário com o gateway falso em modo `timeout`.

### 7. Retry de pendentes
`retryPending()` / `php artisan payments:retry --min-interval=60`: só `pending`, usa o valor já gravado,
backoff por intervalo mínimo, máximo de 5 tentativas → `failed`.

### 8. Dinheiro em centavos inteiros
Cálculos em `int` (centavos); `float` só na borda do `PaymentGateway::pay`. Evita `0.1 + 0.2 != 0.3`.

### 9. Gateway falso (`FlakyFakeGateway`)
Modos: `error` (falha na 1ª chamada de cada pedido sem pagar — o do enunciado), `timeout` (paga na 1ª e perde a resposta), `none`.
Registra quantas vezes cada motorista recebeu — é o que os testes usam para provar "uma única vez".

---

## Estado atual — etapas entregues

Regra de trabalho: **só avança para a próxima etapa com todos os testes da etapa atual verdes.**

| Etapa | Entrega | Testes |
|---|---|---|
| 0 — Fundação | estrutura `app/Modules/*`, um ServiceProvider por módulo, Pest com `RefreshDatabase` | ✅ 9 |
| 1 — Orders: domínio | `OrderStatus` (com `none`), `OrderStateMachine`, tabela/model `orders` | ✅ +42 |
| 2 — Orders: replay | DTOs, repositório, `OrderStateService::replay/applyTimeline/find` | ✅ +13 |
| 3 — Events: ingestão | `webhook_events`, `EventValidator`, deduplicação, `EventResult`, mapper p/ Orders | ✅ +29 |
| 4 — Payments | contrato do gateway, `FlakyFakeGateway`, `driver_payments` + `payment_attempts`, pagamento em 3 passos | ✅ +24 |
| 5 — Retry | `retryPending()` com backoff + comando `payments:retry` | ✅ +6 |
| **Total** | | **✅ 123 testes / 391 asserções** |

Destaques do que já está provado por teste:
- PED-100, PED-200 e PED-300 chegam ao status correto no replay;
- qualquer ordem de chegada converge para o mesmo estado;
- `event_id` repetido (mesmo lote ou outra execução) é ignorado;
- 10% correto (R$ 15,00 / R$ 20,00); chamar N vezes = 1 pagamento;
- gateway com erro → `pending` → retry paga **uma vez**; gateway com timeout → `unknown`, **sem pagar duas vezes**.

---

## O que falta

### Núcleo (para cumprir 100% do enunciado)
- [ ] **Etapa 6 — Orquestração (`EventProcessingService::process(array $events)`)**
  junta os módulos: validar → deduplicar → gravar → replay do pedido → `ensurePayment` sempre que o pedido estiver
  `delivered` com valor e não pago → **retry no fim do lote** → resultado de cada evento (com o status do pagamento).
  Testes com o **lote completo do enunciado**: os 3 pedidos, o resultado de cada um dos 10 eventos,
  rodar o lote **2x sem nenhuma chamada nova ao gateway**, cenário de timeout e cancelamento atrasado após pagamento.
  > Até esta etapa, cada módulo funciona e está testado isoladamente, mas o fluxo ponta a ponta ainda não existe.

### Opcional
- [ ] **Etapa 7 — API e CLI**: `POST /api/webhooks/events` (controller fino, 200 com resultado por evento, 422 só se o corpo não for lista) e `php artisan events:process-sample` imprimindo a tabela final.
- [ ] **Etapa 8 — Concorrência e fechamento**: teste de corrida em `ensurePayment`, Pint, revisão deste README.

### Pontos conhecidos (documentados, fora do escopo do código)
- `processing` preso (processo caiu entre reservar e concluir) → tratar como `unknown` após um timeout e reconciliar.
- Reconciliação de `unknown`: consultar o gateway/extrato antes de retentar; ideal é o gateway aceitar **chave de idempotência** (`order_id`).
- Em **Postgres**, capturar violação de `UNIQUE` dentro de transação aborta a transação → usar `INSERT ... ON CONFLICT DO NOTHING` (ou savepoint).
- `FlakyFakeGateway` guarda estado em memória (por processo) — serve para teste/demonstração.

---

## Pontos para a conversa final

- **2 milhões de eventos/dia (~23/s, picos maiores):** receber o webhook e só enfileirar (responder 2xx rápido); workers particionados por `order_id` (fila com chave de partição) para processar um pedido por vez; replay só dos eventos do pedido (índice `(order_id, occurred_at)`); pagamentos em fila separada. Primeiro a quebrar: processamento síncrono no request e o replay de pedidos com muitos eventos (mitigar com snapshot).
- **Vários processos ao mesmo tempo:** corrida no mesmo pedido → `UNIQUE(event_id)`, `UNIQUE(order_id)` em pagamentos, `SELECT ... FOR UPDATE` e status `processing` como reserva; ou serializar por `order_id` na fila.
- **Banco relacional:** as 4 tabelas acima; índices por `event_id`, `(order_id, occurred_at)`, `status` em pagamentos (retry).
- **Motorista diz que não recebeu:** `driver_payments` (status) → `payment_attempts` (cada chamada, horário, erro) → `webhook_events` do pedido (chegou o `delivered`? e o `created`?) → se `unknown`, conferir no gateway.
- **Testes antes de produção:** unitários (máquina de estados, replay, cálculo), integração com banco (dedupe, lock, retry), cenários do enunciado ponta a ponta, permutações de ordem, gateway falso com falha/timeout, teste de concorrência e carga.

---

## Uso de IA

Desenvolvido com apoio do Claude (Claude Code), etapa por etapa: plano → revisão do plano contra o enunciado
(9 ajustes incorporados, ex.: timeout ambíguo, retry no fim do lote, pedido sem `created`) → implementação com testes por etapa.
