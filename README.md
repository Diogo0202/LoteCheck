# LoteCheck

Ingestão, auditoria e painel de 90 dias de lotes de chamados.

- `api-php/` roda a API Laravel 13 e o worker do outbox.
- `web-next/` contém a interface Next.js 15 com TypeScript e shadcn/ui.
- `docker/` configura o PHP 8.3, o Nginx, o PostgreSQL 16 e o backup diário.

## Pré-requisitos
- Docker Desktop (backend WSL2)
- Node 24 LTS para o frontend

## Subir o ambiente no CMD

Copie `.env.example` para `.env` e preencha as senhas do PostgreSQL e as chaves `PROTECAO_CAMPO_KEY` e `PROTECAO_HMAC_KEY` antes de subir os serviços. Gere dois valores independentes com `node -p "require('node:crypto').randomBytes(32).toString('base64')"`. Guarde as chaves separadas dos backups. Uma restauração precisa das mesmas chaves para ler e agrupar as matrículas.

```cmd
call D:\LoteCheck\ativar-ambiente.cmd
if not exist .env copy .env.example .env
docker compose --profile app up -d --build postgres api nginx backup
docker compose exec --user root -T api composer install --no-interaction
if not exist api-php\.env (
  copy api-php\.env.example api-php\.env
  docker compose exec --user root -T api php artisan key:generate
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
docker compose exec --user root -T api ./vendor/bin/pest
```

O Pest recria as tabelas de `lotecheck_test` no serviço `postgres-test`. Os dados desse serviço ficam em memória e somem quando ele para.

## Ativação do segundo fator

Aplique as migrations e homologue cadastro, login e recuperação com contas dos dois perfis. Antes de marcar o horário, indique quem confere a identidade e entrega os códigos de ativação.

Na raiz do projeto, o responsável com acesso administrativo ao servidor emite um código para a conta depois de conferir a identidade. Pode emitir os códigos antes do horário marcado.

```cmd
docker compose exec --user www-data api php artisan segundo-fator:emitir pessoa@exemplo.com
```

Entregue o código diretamente à pessoa identificada. Ele vale por sete dias e é consumido ao liberar o QR code. Se a pessoa perder a sessão depois de liberar o QR code e antes de concluir o cadastro, emita um novo código.

Defina `LOTECHECK_2FA_REQUIRED_FROM` no `.env` da raiz em formato ISO 8601 com fuso (exemplo de formato, `2026-12-21T09:00:00-03:00`) e recrie a API antes desse horário. A partir do instante definido, sessões anteriores à verificação do segundo fator perdem acesso. Com a variável vazia, a exigência fica desativada.

```cmd
docker compose up -d api
```

Após confirmar o primeiro código do aplicativo, a pessoa vê os códigos de recuperação uma vez. Se perder o aplicativo e todos esses códigos, o responsável confere a identidade e autoriza a recuperação abaixo. A operação invalida o autenticador, os códigos e as sessões anteriores e entrega um novo código de ativação.

```cmd
docker compose exec --user www-data api php artisan segundo-fator:emitir pessoa@exemplo.com --recuperacao
```

Os serviços API e worker executam como `www-data`. Em um ambiente atualizado que possua logs antigos com proprietário root, ajuste as permissões antes de emitir os códigos.

```cmd
docker compose exec --user root api chown -R www-data:www-data storage/logs
```

## Dados de demonstração

Em um banco local de demonstração, configure os e-mails e as senhas `SEED_ANALISTA_*` e `SEED_GESTOR_*` no `.env` da raiz antes de subir a API. Os dois comandos rodam na raiz do projeto.

```cmd
docker compose exec -T api php artisan db:seed
docker compose exec -T api php artisan db:seed --class=DemoDataSeeder
```

A segunda carga registra 35 lotes fictícios com 3.640 itens. O worker projeta os itens no painel. Para processar uma leva de eventos manualmente, rode `docker compose exec -T api php artisan outbox:relay --once`.

## Saúde das projeções

O Docker verifica o worker a cada 15 segundos. A verificação falha quando o último ciclo tem mais de 60 segundos, um evento está pendente há mais de 5 minutos ou a fila ultrapassa 100 mil eventos.

```cmd
docker compose --profile app ps worker
docker compose --profile app exec -T worker php artisan outbox:status
```

O comando retorna JSON com a idade do último ciclo, a quantidade de eventos pendentes, o atraso e as falhas de projeção. O código de saída é 1 quando há alerta ou o banco fica indisponível. O monitor exibe contagens e motivos de alerta. As mensagens do relay registram o tipo da exceção para evitar exposição de valores do evento e de parâmetros SQL.

## Prometheus e notificações por e-mail

O perfil `monitoring` inicia o coletor, Prometheus e Alertmanager. O healthcheck do worker publica métricas agregadas a cada 15 segundos. O serviço de backup publica o resultado da última execução e o teste de restauração registra a verificação do arquivo cifrado.

```powershell
docker compose --profile monitoring up -d
```

Painéis locais em [Prometheus](http://127.0.0.1:9090) e [Alertmanager](http://127.0.0.1:9093). O coletor fica na rede de monitoramento. As regras detectam indisponibilidade do coletor, ausência de atividade, atraso, falhas de projeção, crescimento da tabela e falhas de backup ou restauração. A configuração inicial mantém os alertas visíveis no Alertmanager até o SMTP ser configurado.

Para SMTP autenticado, execute no PowerShell com os dados do servidor e o arquivo de senha mantido fora do repositório.

```powershell
& .\docker\monitoring\configurar-smtp.ps1 -SmtpHost smtp.exemplo.com -Port 587 -From monitor@exemplo.com -To equipe@exemplo.com -Username monitor@exemplo.com -PasswordFile C:\caminho\seguro\smtp.txt
docker compose -f docker-compose.yml -f docker/monitoring/compose.smtp.yml --profile monitoring up -d alertmanager prometheus
```

O Alertmanager exige TLS 1.2 ou superior e verifica o certificado do servidor SMTP. O arquivo de senha é montado como secret. Para conservar a configuração após fechar o terminal, preencha `LOTECHECK_ALERT_CONFIG_FILE` e `LOTECHECK_ALERT_SMTP_PASSWORD_FILE` no `.env` com os caminhos gerados ou informados. O alerta e sua resolução geram notificações. Para um relay SMTP sem autenticação, omita o usuário e o arquivo de senha e execute o Compose sem o arquivo complementar `compose.smtp.yml`.

```powershell
docker compose --profile monitoring exec -T prometheus promtool check config /etc/prometheus/prometheus.yml
docker compose --profile monitoring exec -T alertmanager amtool check-config /etc/alertmanager/alertmanager.yml
docker compose --profile monitoring exec -T worker php artisan outbox:status --export
```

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

Em volume novo, o entrypoint do Postgres cria os papéis com `docker/postgres/init/02-roles.sh`. As migrations aplicam os privilégios do worker nas tabelas recém-criadas. Em volume existente, recrie o serviço PostgreSQL com o `.env` atualizado para carregar as variáveis no contêiner, mantendo o volume `pgdata`. Rode o script de papéis após o healthcheck.

```cmd
docker compose up -d --no-deps --force-recreate --wait postgres
docker compose exec -T postgres sh /docker-entrypoint-initdb.d/02-roles.sh
```

Ordem segura para migrar um ambiente existente:

1. Preencha `DB_API_*`, `DB_WORKER_*` e `DB_BACKUP_*` no `.env` e execute os comandos acima em uma janela de manutenção.
2. Recrie `api`, `worker` e `backup` para usarem as credenciais novas e confira `/up` e `docker compose logs worker`.
3. Rode o teste de restauração (abaixo) com um backup feito pelo papel novo.
4. Só então revogue ou troque a senha antiga do dono, que passa a servir apenas ao `migrate`.

Rode as migrations com `docker compose --profile ops run --rm migrate`. Se o volume ainda contiver matrículas em texto, pause a API e o worker durante a migração da cifra. Retome os serviços após confirmar a migração e conferir a leitura de um lote legado.

## Backup cifrado e restauração

Gere o par de chaves age fora do servidor e fora do repositório:

```cmd
docker compose run --rm --no-deps --entrypoint age-keygen backup
```

O comando imprime a chave privada (`AGE-SECRET-KEY-...`) e a pública (`age1...`). Coloque a pública em `BACKUP_AGE_RECIPIENT` no `.env`. Guarde a privada em um cofre de senhas ou em mídia offline, separada dos backups; sem ela não há restauração. Sem `BACKUP_AGE_RECIPIENT` o backup se recusa a rodar.

No host, restrinja a pasta de backups com `chmod 700 ./backups`. Cada backup gera o arquivo cifrado `lotecheck_AAAAMMDD_HHMMSS_ID.dump.age`, as contagens `.counts` e o `.sha256`. A retenção é de 14 dias.

Para testar a restauração, grave a chave privada num arquivo temporário fora do repositório e rode:

```cmd
docker compose up -d --wait postgres-test
docker compose run --rm --no-deps -v "C:\caminho\seguro:/identity:ro" -e AGE_IDENTITY_FILE=/identity/chave.txt --entrypoint sh backup /usr/local/bin/monitorar.sh restore /backups/lotecheck_AAAAMMDD_HHMMSS_ID.dump.age
```

Cada execução restaura em um banco próprio no `postgres-test` e compara as contagens com as registradas no snapshot do backup. O ambiente de origem pode estar desligado. Backups antigos sem o arquivo de contagens passam pela verificação de integridade, restauração e leitura das tabelas. Para homologar a recuperação completa, confirme a leitura de matrículas restauradas com as chaves de campo originais.
