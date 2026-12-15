# LoteCheck

Ingestão, auditoria e painel de 90 dias de lotes de chamados.

- `api-php/` roda a API Laravel 13 e o worker do outbox.
- `web-next/` contém a interface Next.js 15 com TypeScript e shadcn/ui.
- `docker/` configura o PHP 8.3, o Nginx, o PostgreSQL 16 e o backup diário.

## Pré-requisitos
- Docker Desktop (backend WSL2)
- Node 24 LTS para o frontend

## Subir o ambiente no CMD

```cmd
call D:\LoteCheck\ativar-ambiente.cmd
if not exist .env copy .env.example .env
docker compose --profile app up -d --build postgres api nginx backup
docker compose exec -T api composer install --no-interaction
if not exist api-php\.env (
  copy api-php\.env.example api-php\.env
  docker compose exec -T api php artisan key:generate
)
docker compose exec -T api php artisan migrate
docker compose --profile app up -d worker
cd web-next
npm ci
npm run dev -- --hostname 127.0.0.1 --port 3000
```

Abra o painel em [localhost](http://localhost:3000) ou [127.0.0.1](http://127.0.0.1:3000) e mantenha esse endereço durante a sessão. Com `SESSION_DOMAIN=null`, o navegador guarda os cookies no endereço escolhido. Se o seu `.env` da raiz ainda definir `SESSION_DOMAIN=localhost`, mude o valor para `null` e recrie a API com `docker compose up -d api nginx`.

Consulte a [saúde da API](http://127.0.0.1:8000/up) pelo Nginx. Se trocar a porta da API, ajuste `LOTECHECK_API_URL` no ambiente do Next.js para que o proxy a encontre.

A configuração padrão usa o cookie `lotecheck-session`. Se a API definir outro nome em `SESSION_COOKIE`, informe o mesmo valor em `LOTECHECK_SESSION_COOKIE` no ambiente do Next.js.

O PostgreSQL aceita conexões locais na porta 5432. O volume `pgdata` guarda os dados. O serviço `backup` grava um `pg_dump` diário às 02h de São Paulo na pasta `backups`.

## Testes da API

```cmd
docker compose up -d --wait postgres-test
docker compose exec -T api ./vendor/bin/pest
```

O Pest recria as tabelas de `lotecheck_test` no serviço `postgres-test`. Os dados desse serviço ficam em memória e somem quando ele para.

## Dados de demonstração

Em um banco local de demonstração, configure os e-mails e as senhas `SEED_ANALISTA_*` e `SEED_GESTOR_*` no `.env` da raiz antes de subir a API. Os dois comandos rodam na raiz do projeto.

```cmd
docker compose exec -T api php artisan db:seed
docker compose exec -T api php artisan db:seed --class=DemoDataSeeder
```

A segunda carga registra 35 lotes fictícios com 3.640 itens. O worker projeta os itens no painel. Para processar uma leva de eventos manualmente, rode `docker compose exec -T api php artisan outbox:relay --once`.
