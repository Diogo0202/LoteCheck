# LoteCheck

Ingestão, auditoria e painel de 90 dias de lotes de chamados.

- `api-php/` — Laravel 13 (API), Clean Architecture, eventos via Transactional Outbox.
- `web-next/` — Next.js 15 (App Router) + TypeScript + Tailwind + shadcn/ui.
- `docker/` — PHP 8.3-FPM, Nginx, PostgreSQL 16 (`unaccent`, schema `dw`), backup diário com `pg_dump`.

## Pré-requisitos
- Docker Desktop (backend WSL2)
- Node 24 LTS para o frontend

## Subir o ambiente no CMD

```cmd
call D:\LoteCheck\ativar-ambiente.cmd
if not exist .env copy .env.example .env
docker compose up -d --build postgres api nginx backup
cd web-next
npm run dev -- --hostname 127.0.0.1 --port 3000
```

Frontend em http://127.0.0.1:3000 e saúde da API em http://127.0.0.1:8000/up. O PostgreSQL aceita conexões locais na porta 5432. O volume `pgdata` guarda os dados. O serviço `backup` agenda um `pg_dump` diário às 02h de São Paulo na pasta `backups`.

O worker depende do comando Laravel `outbox:relay`. Quando o projeto disponibilizar o comando, inicie o serviço com `docker compose --profile app up -d worker`.
