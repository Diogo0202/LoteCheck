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
docker compose --profile ops run --rm migrate
docker compose --profile app up -d worker
cd web-next
npm ci
npm run dev -- --hostname 127.0.0.1 --port 3000
```

Abra o painel em [localhost](http://localhost:3000) ou [127.0.0.1](http://127.0.0.1:3000) e mantenha esse endereço durante a sessão. Com `SESSION_DOMAIN=null`, o navegador guarda os cookies no endereço escolhido. Se o seu `.env` da raiz ainda definir `SESSION_DOMAIN=localhost`, mude o valor para `null` e recrie a API com `docker compose up -d api nginx`.

Consulte a [saúde da API](http://127.0.0.1:8000/up) pelo Nginx. Se trocar a porta da API, ajuste `LOTECHECK_API_URL` no ambiente do Next.js para que o proxy a encontre.

A configuração padrão usa o cookie `lotecheck-session`. Se a API definir outro nome em `SESSION_COOKIE`, informe o mesmo valor em `LOTECHECK_SESSION_COOKIE` no ambiente do Next.js.

O PostgreSQL aceita conexões locais na porta 5432. O volume `pgdata` guarda os dados. O serviço `backup` grava um `pg_dump` diário, cifrado com age, às 02h de São Paulo na pasta `backups` (veja Backup cifrado).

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

## TLS e rede

O TLS termina no proxy de borda, antes do Nginx deste repositório. O trecho proxy → Nginx → php-fpm e o acesso ao PostgreSQL ficam na rede interna do Compose, sem TLS. Se o banco for para outra rede, defina `DB_SSLMODE=verify-full` no `.env`. O cabeçalho HSTS do Nginx só tem efeito quando o proxy de borda serve a API em HTTPS.

## Papéis do PostgreSQL

O banco usa quatro credenciais separadas:

| Credencial | Uso | Acesso |
|---|---|---|
| `DB_USERNAME` (dono) | só o serviço `migrate` | cria e altera objetos |
| `DB_API_*` | serviço `api` | DML em `public`; leitura em `dw` |
| `DB_WORKER_*` | serviço `worker` | lê e atualiza `outbox_events`; lê as dimensões de origem; grava em `dw` |
| `DB_BACKUP_*` | serviço `backup` | só leitura (`pg_read_all_data`) |

Em volume novo, o entrypoint do Postgres roda `docker/postgres/init/02-roles.sh` sozinho. Em volume existente, aplique à mão (o script é idempotente e também rotaciona senhas). Com as variáveis `DB_*` no `.env` da raiz:

```cmd
docker compose cp docker/postgres/init/02-roles.sh postgres:/tmp/02-roles.sh
docker compose exec -T postgres sh /tmp/02-roles.sh
docker compose exec -T postgres rm /tmp/02-roles.sh
```

Ordem segura para migrar um ambiente existente:

1. Preencha `DB_API_*`, `DB_WORKER_*` e `DB_BACKUP_*` no `.env` e rode `02-roles.sh` (cria os papéis).
2. Recrie `api`, `worker` e `backup` para usarem as credenciais novas e confira `/up` e `docker compose logs worker`.
3. Rode o teste de restauração (abaixo) com um backup feito pelo papel novo.
4. Só então revogue ou troque a senha antiga do dono, que passa a servir apenas ao `migrate`.

Migrations: `docker compose --profile ops run --rm migrate`.

## Backup cifrado e restauração

Gere o par de chaves age fora do servidor e fora do repositório:

```cmd
docker compose run --rm --no-deps --entrypoint age-keygen backup
```

O comando imprime a chave privada (`AGE-SECRET-KEY-...`) e a pública (`age1...`). Coloque a pública em `BACKUP_AGE_RECIPIENT` no `.env`. Guarde a privada em um cofre de senhas ou em mídia offline, separada dos backups; sem ela não há restauração. Sem `BACKUP_AGE_RECIPIENT` o backup se recusa a rodar.

No host, restrinja a pasta de backups: `chmod 700 ./backups`. Cada backup gera `lotecheck_AAAAMMDD_HHMMSS.dump.age` e o `.sha256` ao lado; ambos são removidos após 14 dias.

Para testar a restauração, grave a chave privada num arquivo temporário fora do repositório e rode:

```cmd
docker compose up -d --wait postgres-test
docker compose run --rm --no-deps -v "C:\caminho\seguro:/identity:ro" -e AGE_IDENTITY_FILE=/identity/chave.txt --entrypoint sh backup /usr/local/bin/restore-test.sh /backups/lotecheck_AAAAMMDD_HHMMSS.dump.age
```

O script confere o sha256, decifra, restaura no banco descartável `lotecheck_restore` do `postgres-test` e compara as contagens de `lotes_chamados`, `itens_chamado`, `outbox_events` e `dw.fato_item_chamado` com as do banco de origem. Qualquer divergência encerra com código diferente de zero, e o banco descartável é removido ao final. Rode o teste logo após um backup, já que a origem continua recebendo dados.