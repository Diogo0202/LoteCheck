# Fase 1 — Contratos compartilhados (fonte única de verdade)

Escopo da Fase 1: fechar D1 + D2 (banco OLTP, dw, outbox, seeds) + D3 (domínio, casos de uso de ingestão/auditoria, outbox writer, endpoints, testes Pest).
Plano completo: ver o plano do projeto (regras de negócio 1–5). Este arquivo fixa nomes para que agentes em paralelo não colidam.

## Ambiente
- Rodar comandos SEMPRE no container: `docker compose exec -T api <cmd>` a partir de `D:\LoteCheck`.
  No PowerShell, antes: `$env:PATH="$env:LOCALAPPDATA\Programs\DockerDesktop\resources\bin;$env:PATH"`.
- PHP 8.3, Laravel 13, Sanctum 4, Pest 4, Larastan. Postgres 16. O banco `lotecheck_test` roda no serviço isolado `postgres-test`.
- Testes: suba `docker compose up -d --wait postgres-test` e rode `docker compose exec -T api ./vendor/bin/pest`. A suíte confere a conexão antes de recriar as tabelas.
- Não rode `composer require` (dependências já instaladas). Não edite arquivos fora da sua frente.
- `declare(strict_types=1);` em todo PHP novo. Nomes de domínio em português.

## Já existe (não recriar)
- `App\Domain\Auth\Papel` (enum string: `analista`, `gestor`; `podeAuditar()`).
- `App\Domain\Auth\Clock` (interface: `agora()`, `hoje()`, const `FUSO`).
- `config/cors.php` (origens via env, credentials), `bootstrap/app.php` com `statefulApi()`, `routes/api.php`.

## Autorização e escopo de acesso (SEC-05)
- Papéis: `analista` importa lotes e altera o status dos itens (`LotePolicy::create`, `Papel::podeAuditar()`); `gestor` só consulta (403 em `POST /api/lotes` e `PATCH /api/itens/{id}/status`).
- Decisão do usuário: o escopo de leitura é **global**. Analista e gestor consultam todos os supervisores (listagem, painel, detalhe do lote, histórico do supervisor e exportação XLSX) até a matriz de acesso de produção ficar pronta. Não há filtro por supervisor nem por autor.
- Coberto por `tests/Feature/Acesso/EscopoSupervisoresTest.php`, que é o ponto de troca se o escopo for restringido. Docblock em `LotePolicy::exportar`.

## Limites de importação (SEC-06)
- `POST /api/lotes` aplica `config/importacao.php`: `IMPORTACAO_MAX_ITENS` (padrão 5000 itens), `IMPORTACAO_MAX_TEXTO` (padrão 1000 caracteres no `motivo_ajuste`) e `IMPORTACAO_MAX_BYTES` (padrão 5242880, verificado só no navegador). Matrícula: máx. 64 caracteres.
- O frontend lê os mesmos valores de `NEXT_PUBLIC_IMPORTACAO_*` (`web-next/.env.example`); mantenha-os iguais aos da API.

## Banco (Frente A)
Extensões/funções/schema também em migration idempotente (o banco de teste não roda o init do docker):
`unaccent`, `pgcrypto`, função `public.normalizar_texto(text)` IMMUTABLE (mesma do `docker/postgres/init/01-extensions.sql`), `CREATE SCHEMA IF NOT EXISTS dw`.

OLTP (`public`):
- `users`: id, nome, email UNIQUE, password, papel varchar CHECK IN ('analista','gestor'), remember_token, timestamps. (editar a migration padrão: `name` → `nome`).
- `supervisores`: id, nome UNIQUE, nome_normalizado (GENERATED ALWAYS AS normalizar_texto(nome) STORED) UNIQUE, ativo bool default true, timestamps.
- `catalogo_atividades`: id, nome UNIQUE, nome_normalizado gerada UNIQUE, timestamps.
- `motivos_recusa`: id, descricao UNIQUE, descricao_normalizada gerada UNIQUE, timestamps.
- `lotes_chamados`: id, codigo_id_chamado varchar(60) UNIQUE, supervisor_id FK, data_registro timestamptz, criado_por FK users, timestamps. Índice `idx_lotes_data (data_registro)`.
- `itens_chamado`: id, lote_id FK cascade, linha_planilha int null, matricula varchar NOT NULL, celula varchar null, data_atividade date, hora_inicio time, hora_fim time, atividade_id FK, motivo_ajuste text null, realizado bool default true, motivo_recusa_id FK null, observacao text null, versao int default 1, atualizado_por FK users null, created_at, updated_at.
  `CHECK (realizado = (motivo_recusa_id IS NULL))`. Índice `idx_itens_realizado (lote_id, realizado)`.
- `item_status_historico`: id, item_id FK, versao int, realizado_anterior bool, realizado_novo bool, motivo_recusa_id FK null, observacao text null, autor_id FK users, ocorrido_em timestamptz. UNIQUE (item_id, versao).
- `outbox_events`: id uuid PK default gen_random_uuid(), aggregate_type varchar, aggregate_id varchar, type varchar, payload jsonb, occurred_at timestamptz, published_at timestamptz null, attempts int default 0, last_error text null. Índice parcial em (occurred_at) WHERE published_at IS NULL.

DW (`dw`):
- `dw.dim_data (data_key int PK yyyymmdd, data date UNIQUE, dia_semana smallint /*ISO 1=seg..7=dom*/, nome_dia varchar, semana smallint, mes smallint, ano smallint)` pré-populada 2024-01-01..2030-12-31 via generate_series.
- `dw.dim_supervisor (supervisor_key serial PK, supervisor_id int UNIQUE, nome varchar)`; `dw.dim_atividade (atividade_key serial PK, atividade_id int UNIQUE, nome)`; `dw.dim_motivo_recusa (motivo_key serial PK, motivo_recusa_id int UNIQUE, descricao)`.
- `dw.fato_item_chamado (item_id bigint PK, lote_codigo varchar, data_key int FK dim_data, supervisor_key int, atividade_key int, motivo_key int null, realizado bool, versao int, duracao_min int, flag_menor_5min bool)`; índices em data_key, supervisor_key.
- `dw.fato_status_evento (event_id uuid PK, item_id bigint, versao int, realizado bool, motivo_key int null, autor_id bigint, ocorrido_em timestamptz)`.
- `dw.processed_events (event_id uuid PK, processed_at timestamptz default now())`.

Complemento do star schema (migration `2026_12_14_000006_completar_modelo_dimensional`). Com ele, o painel inteiro lê só do `dw`:
- `dw.dim_data` ganha `trimestre smallint`, `nome_mes varchar` e `fim_de_semana bool`.
- `dw.dim_usuario (usuario_key serial PK, usuario_id bigint UNIQUE, nome)` guarda o autor do lote ou da mudança de status. Se o usuário não existir no OLTP, a chave fica nula e a projeção segue.
- `dw.dim_colaborador (colaborador_key serial PK, matricula UNIQUE, celula null)` é SCD tipo 1. A célula informada mais recente substitui a anterior, e uma célula vazia não apaga a conhecida.
- `dw.dim_motivo_ajuste (motivo_ajuste_key serial PK, descricao_normalizada UNIQUE, descricao)` agrupa o texto livre da planilha sem diferenciar espaços repetidos nem caixa. A primeira grafia vira a `descricao`.
- `dw.fato_item_chamado` ganha `data_registro_key` (role-playing de `dim_data` com a data local de `America/Sao_Paulo` do registro do lote), `colaborador_key`, `motivo_ajuste_key` e `autor_key`. `lote_codigo` segue como dimensão degenerada. O grão continua sendo um item de chamado.
- `dw.fato_status_evento` ganha `data_key` (data local do evento), `autor_key` e a FK de `motivo_key` para `dim_motivo_recusa`.
- A migration preenche as novas chaves dos fatos já projetados a partir do OLTP.

Eloquent (só Infrastructure): `App\Infrastructure\Persistence\Eloquent\{SupervisorModel, AtividadeModel, MotivoRecusaModel, LoteChamadoModel, ItemChamadoModel, ItemStatusHistoricoModel, OutboxEventModel}`. `App\Models\User` continua sendo o model de auth (adicionar `HasApiTokens`, fillable nome/email/password/papel, cast `papel` => `Papel::class`).
Factories Eloquent: `UserFactory` (campo `nome`, papel default analista, states `analista()`/`gestor()`).
Seeders: `CatalogoSeeder` (atividades: PROBLEMAS TÉCNICOS, ORIENTAÇÃO, ATRASO/BH, SAÍDA ANTECIPADA, ESQUECIMENTO DE MARCAÇÃO, REUNIÃO, TREINAMENTO, FEEDBACK; motivos: INFERIOR A 5 MINUTOS, ATRASO EM DMM, PAUSA NÃO BATIDA — sem `SEM MATRÍCULA`; supervisores de exemplo), `UserSeeder` (lê `SEED_ANALISTA_*`/`SEED_GESTOR_*` do env), `DatabaseSeeder` chama ambos. Idempotentes (`upsert`/`firstOrCreate`).

## Domínio (Frente B) — `app/Domain`, sem dependência de Laravel (pode usar `ramsey/uuid`)
- `Lote\CodigoChamado` (VO: trim, não vazio, ≤ 60; `valor()`, `equals()`).
- `Lote\Intervalo` (VO: `hora_inicio`/`hora_fim` "HH:MM" ou "HH:MM:SS"; fim ≥ início; `duracaoMinutos(): int`; `menorQueCincoMinutos(): bool`; `inicio()`/`fim()` como "HH:MM:SS").
- `Lote\StatusItem` enum (`Realizado`, `Recusado`).
- `Lote\ItemChamado` imutável: `?int id`, `?int linhaPlanilha`, `string matricula` (não vazia), `?string celula`, `DateTimeImmutable dataAtividade`, `Intervalo intervalo`, `int atividadeId`, `?string motivoAjuste`, `bool realizado`, `?int motivoRecusaId`, `?string observacao`, `int versao`.
  Construtor estático `novo(...)` (realizado=true, versao=1). Prototype: `cloneComStatus(bool $realizado, ?int $motivoRecusaId, ?string $observacao): self` (versao+1; `realizado=false` sem motivo → `MotivoObrigatorioException`; `realizado=true` limpa motivo e observação). Atalhos `recusar(?int $motivo, ?string $obs)` e `reabrir()`. `status(): StatusItem`. `comId(int): self`.
- `Lote\LoteChamado`: `?int id`, `CodigoChamado codigo`, `int supervisorId`, `DateTimeImmutable dataRegistro`, `int criadoPor`, `list<ItemChamado> itens` (≥1). `comIds(int $loteId, list<int> $itemIds): self`.
- `Events\DomainEvent` (interface): `eventId(): string` (uuid), `type(): string`, `aggregateType(): string`, `aggregateId(): string`, `versao(): int`, `autorId(): int`, `occurredAt(): DateTimeImmutable`, `payload(): array<string,mixed>`.
- `Events\LoteRegistrado` (aggregate `lote`, versao 1; payload: `lote_id, codigo, supervisor_id, data_registro (ATOM), autor_id, itens: [{item_id, matricula, celula, motivo_ajuste, data_atividade Y-m-d, atividade_id, realizado: true, versao: 1, duracao_min, flag_menor_5min}]`). Fábrica estática `fromLote(LoteChamado, DateTimeImmutable $agora)`.
- `Events\ItemRecusado` / `Events\ItemReaberto` (aggregate `item`; payload: `item_id, lote_codigo, versao, realizado, motivo_recusa_id, observacao, autor_id`). Fábrica `fromItem(ItemChamado $novo, string $loteCodigo, int $autorId, DateTimeImmutable $agora)`.
- `Repositories\LoteRepository`: `existeCodigo(CodigoChamado): bool`; `salvar(LoteChamado): LoteChamado` (devolve com ids); `buscarPorCodigo(CodigoChamado): ?LoteChamado`; `buscarItem(int $itemId): ?ItemChamado`; `codigoDoLoteDoItem(int $itemId): ?string`; `atualizarItemSeVersao(ItemChamado $novo, int $versaoEsperada, int $autorId): bool` (UPDATE ... WHERE versao = :esperada; false = conflito); `registrarHistorico(ItemChamado $anterior, ItemChamado $novo, int $autorId, DateTimeImmutable $em): void`.
- `Repositories\CatalogoRepository`: `atividades(): array<int,string>`, `motivos(): array<int,string>`, `supervisores(): array<int,string>` (id => nome); `atividadeIdPorNome(string): ?int`, `supervisorIdPorNome(string): ?int` (comparação normalizada), `motivoExiste(int): bool`.
- `Repositories\EventPublisher` (interface do outbox): `publicar(DomainEvent ...$eventos): void`.
- `Exceptions\DomainException` (base, extends \DomainException) e filhas: `LoteDuplicadoException`, `MotivoObrigatorioException`, `VersaoDesatualizadaException`, `ItemNaoEncontradoException`, `ValorInvalidoException`.
- Unit tests Pest em `tests/Unit/Domain/**` (sem banco).

## Onda 2 (depois da validação da onda 1)
- Frente C (lotes/auditoria): `Application\UseCases\{RegistrarLote, ObterLote, AlterarStatusItem, ObterHistoricoItem}`, DTOs, `Infrastructure\Factories\LoteFactory`, `Infrastructure\Persistence\{EloquentLoteRepository}`, `Infrastructure\Outbox\OutboxWriter` (implementa EventPublisher), Policies, controllers/requests/resources de lotes e itens, `App\Providers\LoteServiceProvider`, feature tests.
- Frente D (auth/catálogos): login/logout/me (Sanctum SPA), `ListarCatalogos` + `CatalogoCache` (singleton), `PgCatalogoRepository`, `SystemClock`, `App\Providers\CatalogoServiceProvider`, feature tests.
