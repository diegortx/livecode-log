# Plano: Processador de eventos de pedidos (live coding backend sênior)

## Context
Plataforma de entregas recebe webhooks de marketplaces (eventos duplicados, fora de ordem, gateway instável/lento). Precisamos manter o status de cada pedido, pagar o motorista (10% do valor) **uma única vez** ao chegar em `delivered`, sem perder pagamento quando o gateway falha, e registrar o resultado de cada evento (applied / ignored+motivo / error).
Projeto base: Laravel 12 + Pest + SQLite (testes em `:memory:`), skeleton limpo. Decisão do usuário: arquitetura em **Controllers / Services / Repositories / Models**, **módulos com baixo acoplamento**, **checklist por etapa com testes**, e só avançar quando todos os testes da etapa estiverem verdes.
Revisão v2: incorporados 9 ajustes da checagem contra o enunciado (marcados com **[A1]..[A9]**).

## Decisões de design
- **Fora de ordem:** guardar todo evento e **recalcular o estado do pedido por replay** dos eventos ordenados (`occurred_at`, desempate pela posição no ciclo). Estado final independe da ordem de chegada.
- **Resultado por evento segue o replay [A5]:** um evento atrasado mas válido na linha do tempo (ex.: `evt-003 shipped` chegando após `delivered`) é `applied` com nota `out_of_order`. `ignored(terminal_state)` só quando, na linha do tempo ordenada, o evento vem **depois** de um estado terminal (ex.: `evt-012 shipped` após `cancelled`).
- **Transições:** só avançam (pode pular etapas); `cancelled` válido antes de `delivered`; `delivered`/`cancelled` terminais.
- **Pedido sem `created` [A4]:** qualquer evento cria o pedido (estado inicial `none`, `value` nulo). `created` posterior preenche store/valor.
- **Gatilho de pagamento [A2]:** após processar **qualquer** evento, se pedido `delivered` + valor conhecido + pagamento não `paid` → `ensurePayment`. (Cobre PED-300, cujo valor chega depois.) Sem valor → pagamento `awaiting_value`.
- **Pagamento seguro contra duplicidade [A1]:** fluxo em 3 passos:
  1. transação curta com `lockForUpdate`: só segue se status ∈ {`pending`,`awaiting_value`→`pending`}; muda para `processing` e grava `payment_attempts` (started).
  2. chama `PaymentGateway::pay` **fora da transação**.
  3. sucesso → `paid`; erro explícito → `pending` (retentável); **timeout/ambíguo → `unknown`** (não retenta automaticamente; exige reconciliação).
  `driver_payments`: `UNIQUE(order_id)`, status `awaiting_value|pending|processing|paid|unknown|failed`, `attempts`, `last_error`, `paid_at`. `payment_attempts`: `payment_id`, `started_at`, `finished_at`, `outcome`, `error`.
- **Retry no fim do lote [A3]:** o processador, após os eventos, retenta pagamentos `pending` (limite `max_attempts`); o command `payments:retry` faz o mesmo fora do lote.
- **Pagamento trava o status [A9]:** com pagamento `paid`, `delivered` é definitivo; `cancelled` atrasado (mesmo com `occurred_at` anterior) → `ignored(already_paid)` + log de anomalia.
- **Semântica de `error` [A6]:** `error` só para evento inválido (tipo desconhecido, sem `event_id`/`order_id`/`occurred_at`, `created` sem `value`). Falha de pagamento **não** é erro do evento: o `delivered` é `applied` e o resultado traz `payment: paid|pending|unknown|awaiting_value`.
- **Dinheiro em centavos inteiros**; `float` só na borda do gateway.
- **Duplicado:** mesmo `event_id` → `ignored(duplicate)`; unique no banco como garantia final.

## Módulos (acoplamento só via Contracts)
```
app/Modules/
  Orders/    Contracts/(OrderStateServiceInterface, OrderRepositoryInterface, DTO/TimelineEvent [A8]),
             Models/Order, Enums/OrderStatus, Repositories/, Services/OrderStateService
  Payments/  Contracts/(PaymentGateway, DriverPaymentServiceInterface), Gateways/FlakyFakeGateway,
             Models/DriverPayment + PaymentAttempt, Enums/PaymentStatus, Repositories/, Services/DriverPaymentService,
             Console/RetryPendingPayments
  Events/    Models/WebhookEvent, Repositories/, Validation/EventValidator, DTO/EventResult, Enums/EventOutcome,
             Services/EventProcessingService, Http/Controllers/WebhookController, Http/Requests/ProcessEventsRequest,
             Console/ProcessSampleEvents
```
- `Orders` e `Payments` não conhecem `Events`. **[A8]** `Orders` define o DTO neutro `TimelineEvent`; `Events` converte `WebhookEvent` → `TimelineEvent`.
- `Events` orquestra e depende só de `Orders\Contracts\*` e `Payments\Contracts\*`.
- Bindings em um `ModuleServiceProvider` por módulo (em `bootstrap/providers.php`). Testes em `tests/Unit/<Modulo>` e `tests/Feature/<Modulo>`; Feature usa `RefreshDatabase`.

## Checklist por etapa (avança somente com testes da etapa 100% verdes)
**Núcleo:** Etapas 0–6 (atende 100% do "O QUE QUEREMOS"). **Opcional:** 7–8.

### Etapa 0 — Fundação ✅ (9 testes verdes)
- [x] Estrutura `app/Modules/*` (autoload já coberto por `App\`)
- [x] `ModuleServiceProvider` por módulo registrado em `bootstrap/providers.php`
- [x] Pest: `RefreshDatabase` para Feature
- **Testes:** smoke (providers carregam; contracts resolvem quando existirem; `php artisan test` roda)

### Etapa 1 — Orders: domínio ✅ (42 testes novos, suite 51 verdes)
- [x] Enum `OrderStatus` (`none`, created, ready_to_ship, shipped, delivered, cancelled) com `rank()` e `isTerminal()` **[A4]**
- [x] Regras de transição (função pura `Orders/Domain/OrderStateMachine` + enum `TransitionRejection`): de `none` para qualquer estado; avança/pula; `cancelled` antes de `delivered`; terminais bloqueiam
- [x] Migration + Model `Order` (`order_id` único, status, store nullable, `value_cents` nullable, `delivered_at`)
- **Testes (unit):** tabela de transições válidas/inválidas; `none`→`delivered` válido; terminal bloqueia; `cancelled` após `delivered` inválido

### Etapa 2 — Orders: repository e replay ✅ (13 testes novos, suite 64 verdes)
- [x] DTOs `TimelineEvent`, `EventDecision`, `OrderSnapshot` em `Orders/Contracts/DTO` **[A8]**
- [x] `OrderRepositoryInterface` + Eloquent (`findByOrderId`, `findOrCreate`, `save`)
- [x] `OrderStateServiceInterface` (`replay`, `applyTimeline`, `find`) — porta pública do módulo
- [x] `OrderStateService::replay(orderId, TimelineEvent[], bool $paymentLocked)` → status final, store/valor, e outcome por evento (`applied`, `applied+out_of_order` **[A5]**, `ignored(invalid_transition|terminal_state|already_paid)` **[A9]**)
- **Testes:** ordem embaralhada converge; PED-100 (`evt-003` = applied+out_of_order); PED-200 (`evt-012` = ignored terminal_state); PED-300 (`delivered` sem `created`, valor preenchido depois); `cancelled` atrasado com `paymentLocked=true` → ignored(already_paid)

### Etapa 3 — Events: ingestão, validação e deduplicação ✅ (29 testes novos, suite 93 verdes)
- [x] Migration + Model `WebhookEvent` (`event_id` UNIQUE, índice `(order_id, occurred_at)`, `outcome`, `reason`, `notes`, `processed_at`; `id` = ordem de chegada)
- [x] `EventRepositoryInterface` + Eloquent (`storeIfNew` captura violação de UNIQUE); DTOs `EventResult`, `IncomingEvent` + enum `EventOutcome`
- [x] `EventValidator` por evento **[A6]/[A7]**: tipo desconhecido, campos obrigatórios, `created` sem `value` → `error`; valor → centavos
- [x] `EventIngestionService` (valida → deduplica → grava; `payload_mismatch` em duplicado divergente) e `TimelineEventMapper` (WebhookEvent → TimelineEvent) **[A8]**
- Nota p/ Etapa 6/README: em Postgres, capturar UNIQUE dentro de transação aborta a transação → usar `INSERT ... ON CONFLICT DO NOTHING` ou savepoint.
- **Testes:** evento novo persiste; `event_id` repetido (entre lotes e no mesmo lote) → ignored(duplicate); cada caso inválido → error com motivo; evento com erro não altera pedido

### Etapa 4 — Payments: gateway e idempotência ✅ (24 testes novos, suite 117 verdes)
- [x] Contract `PaymentGateway::pay(string, float): void` + exceções `PaymentFailedException` / `PaymentTimeoutException`
- [x] `FlakyFakeGateway`: modos `error` (enunciado), `timeout` (paga e perde a resposta), `none`; registra chamadas e pagamentos por pedido
- [x] Migrations + Models `DriverPayment` (`UNIQUE(order_id)`) e `PaymentAttempt` **[A1]**; enum `PaymentStatus`; `DriverPaymentRepositoryInterface` + Eloquent (`lockOrCreate`)
- [x] `DriverPaymentServiceInterface` (`ensurePayment`, `statusFor`, `isPaid`) + `DriverPaymentService::ensurePayment(orderId, valueCents|null)`; erro inesperado também → `unknown`: 10% em centavos; fluxo 3 passos (lock curto → gateway fora da transação → finaliza) **[A1]**; sem valor → `awaiting_value`
- **Testes:** R$ 15,00 e R$ 20,00 corretos; 2ª chamada com `paid` não chama gateway; erro → `pending` + attempt registrado; **timeout → `unknown`, sem retry automático**; `processing` concorrente não é reprocessado; `awaiting_value` → `pending` quando valor chega; sucesso exatamente 1x por pedido

### Etapa 5 — Retry de pagamentos pendentes ✅ (6 testes novos, suite 123 verdes)
- [x] `DriverPaymentService::retryPending(minSecondsSinceLastAttempt)` (só `pending`, nunca `unknown`/`paid`/`processing`) **[A3]**; usa o `amount_cents` já gravado; `lazyById` para não carregar tudo em memória; núcleo extraído para `attempt()`
- [x] Command `payments:retry {--min-interval}`
- **Testes:** pendentes viram `paid`; `paid`/`unknown` intocados; limite de tentativas → `failed`; rodar 2x é idempotente

### Etapa 6 — Orquestração (EventProcessingService)
- [ ] `EventProcessingService::process(array $events): EventResult[]` — testável sem HTTP
- [ ] Por evento: validar → deduplicar → persistir → converter para `TimelineEvent` → replay → salvar `Order` → `ensurePayment` se `delivered` + valor + não pago **[A2]**
- [ ] Fim do lote: `retryPending` **[A3]**; resultados finais incluem status de pagamento **[A6]**
- [ ] Depende só de Contracts de Orders/Payments
- **Testes (feature), dataset do enunciado com FlakyFakeGateway:**
  - PED-100 delivered, R$ 15 pago 1x; PED-200 cancelled, sem pagamento; PED-300 delivered, R$ 20 pago 1x
  - resultado de **cada um dos 10 eventos** conferido (incl. `evt-004` repetido = ignored duplicate, `evt-003` = applied out_of_order, `evt-012` = ignored terminal_state)
  - processar o lote **2x** → zero chamadas novas ao gateway
  - gateway com timeout → pagamento `unknown`, nenhum pagamento duplicado
  - cancelled atrasado após pago → ignored(already_paid) **[A9]**

### Etapa 7 — Controller / API e CLI (opcional)
- [ ] `POST /api/webhooks/events` → `ProcessEventsRequest` valida **só o envelope** (array de objetos) **[A7]** → `WebhookController` fino → service
- [ ] Resposta **200 com resultados por evento** (inclusive os `error`); 422 apenas se o corpo não for uma lista
- [ ] Command `events:process-sample` (lê o JSON do enunciado e imprime a tabela final)
- **Testes (feature HTTP):** lote misto válido/inválido → 200 com outcomes corretos; corpo inválido → 422; reenvio idempotente

### Etapa 8 — Concorrência e fechamento (opcional)
- [ ] Teste de corrida simulada (dois `ensurePayment` sobre o mesmo pedido) validando UNIQUE + `processing`
- [ ] `README` com decisões (PED-300, replay, `unknown`), trade-offs e temas da conversa (2M eventos/dia, concorrência, tabelas/índices, investigação via `payment_attempts`, estratégia de testes)
- **Testes:** suite completa verde, Pint limpo

## Verificação
- Por etapa: `php artisan test --filter=<Modulo>` verde antes de avançar.
- Final: `php artisan test`; `php artisan events:process-sample` → PED-100 delivered R$ 15,00 (1x); PED-200 cancelled (nenhum); PED-300 delivered R$ 20,00 (1x).
- Arquivos reutilizados: `tests/Pest.php`, `tests/TestCase.php`, `bootstrap/providers.php`, `routes/api.php`, `phpunit.xml` (SQLite `:memory:`).

## Pontos em aberto (padrão adotado, discutir na entrevista)
- Ordenação por `occurred_at` (padrão) vs. ciclo de vida em conflito.
- Mesmo `event_id` com conteúdo diferente: `ignored(duplicate)` + nota `payload_mismatch`.
- Reconciliação de `unknown`: fora do escopo do código; descrita no README (consultar gateway/extrato antes de retentar).
