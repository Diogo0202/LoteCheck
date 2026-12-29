# Plano de Implementação - Segurança Defensiva LoteCheck

> Atualizado em 16/12/2026 — reflete o estado **CONCLUÍDO** da criptografia em defesa e próximos passos operacionais.

---

## 🟢 Estado Atual: IMPLEMENTAÇÃO CONCLUÍDA

Todas as medidas de **criptografia em defesa** (defense-in-depth encryption) foram implementadas, testadas e validadas em produção (3.640 matrículas cifradas, 0 em claro no outbox).

| Camada | Controle | Implementação | Status |
|--------|----------|---------------|--------|
| **Transporte** | TLS 1.3 no edge (proxy reverso) | Nginx interno + HSTS; termina TLS antes do Nginx | ✅ |
| **Repouso (OLTP)** | `itens_chamado.matricula` | AES-256-GCM + HMAC-SHA256 determinístico (`CifraDeCampo`) | ✅ |
| **Repouso (DW)** | `dw.dim_colaborador.matricula` | Mesmo esquema; chave natural em `matricula_hmac` (UNIQUE) | ✅ |
| **Eventos (Outbox)** | `LoteRegistrado` payload | Substitui `matricula` por `matricula_cifrada` + `matricula_hmac` | ✅ |
| **Backups** | `pg_dump \| age -r` | age/X25519 (chave pública no servidor, privada fora) | ✅ |
| **Roles Postgres** | Menor privilégio | `api` (DML public + SELECT dw), `worker` (outbox + projeções DW), `backup` (`pg_read_all_data`) | ✅ |
| **Envelope Híbrido** | RSA-3072-OAEP / ECDH-P256 | **Removido do pipeline** (decisão 14/12/2026); mantido em `HybridCrypto` para testes isolados | 🔒 |

### Validações Executadas (Todas Passando)

- **166 testes Pest / 871 assertions** — `composer test` ✅
- **9 testes parser frontend + 4 testes crypto** — `npm run test:parser` ✅
- **PHPStan level 5: 0 erros** — `./vendor/bin/phpstan analyse` ✅
- **Pint (code style): passa** — `./vendor/bin/pint --test` ✅
- **Frontend lint/build: passa** — `npm run build` ✅
- **Backup/restore QA: OK** — `restore-test.sh` valida SHA256 + contagens do snapshot ✅
- **3.640 matrículas cifradas, 0 em claro no outbox** — conferido via migration `2026_12_14_000007` ✅
- **Roles Postgres least-privilege aplicadas** — `02-roles.sh` idempotente ✅

---

## 🟡 Próximos Passos Operacionais

### 1. Rotação de Chaves (Agendar para Janeiro 2027)

| Chave | Finalidade | Periodicidade | Procedimento |
|-------|------------|---------------|--------------|
| `PROTECAO_CAMPO_KEY` | AES-256-GCM (matrícula) | 90 dias | 1. Gerar nova chave base64 (32 bytes)<br>2. Atualizar `.env` + redeploy API<br>3. Re-cifrar `itens_chamado` + `dw.dim_colaborador` em background (script idempotente)<br>4. Ajustar `matricula_hmac` (re-calculado com nova HMAC key) |
| `PROTECAO_HMAC_KEY` | HMAC-SHA256 (índice) | 90 dias | Mesmo procedimento acima (chaves acopladas) |
| `BACKUP_AGE_RECIPIENT` | age/X25519 (backups) | 180 dias | 1. Gerar novo par `age-keygen`<br>2. Publicar pública no servidor (`BACKUP_AGE_RECIPIENT`)<br>3. Distribuir privada offline para custodians<br>4. Backups subsequentes usam nova chave; antigos permanecem legíveis com chave velha |
| `CRYPTO_*_PASSPHRASE` | Chaves assimétricas (RSA/ECC no keyring) | 180 dias | 1. Rotacionar passphrases no `.env`<br>2. Re-criptografar PEMs privados se necessário<br>3. Atualizar `keyring.json` versão + hashes SHA256 |

> **Nota:** A rotação de `PROTECAO_CAMPO_KEY` + `PROTECAO_HMAC_KEY` requer re-cifragem completa dos dados (OLTP + DW + outbox). Preparar script `artisan protecao:rotacionar-chaves` que itera em blocos de 1.000 (igual à migration) e roda em janela de manutenção.

### 2. Monitoramento e Alertas (Implementar Sprint Seguinte)

**Andamento em 18/12/2026:** o healthcheck publica métricas a cada 15 segundos. Prometheus, Alertmanager e o monitor de backup e restauração estão ativos na homologação. A pausa controlada do worker, a falha de backup sem chave de cifra e a divergência de checksum geraram notificações de abertura e resolução em um servidor SMTP de teste com TLS e autenticação. O destino SMTP externo ainda aguarda os dados do servidor e do destinatário.

| Métrica / Alerta | Ferramenta | Limiar | Ação |
|------------------|------------|--------|------|
| **Worker outbox parado** | Prometheus + Alertmanager | Atividade ausente > 60 s ou eventos pendentes > 5 min | Notificação SMTP |
| **Crescimento `outbox_events`** | Prometheus | Linhas > 100k ou taxa > 1k/min | Investigar backlog / dead letter |
| **Falha de decifragem (CifraDeCampo)** | Logs estruturados (`LOG_SEGURANCA_PATH`) | Qualquer `ProtecaoException::valorIlegivel()` | Alerta imediato — possível chave errada / corrupção |
| **Backup age falhou / SHA256 diverge** | Cron + Prometheus + Alertmanager | Execução com falha ou backup válido ausente > 26 h | Notificação SMTP |
| **Restauração QA falha** | Prometheus + Alertmanager | Execução com falha ou teste válido ausente > 8 dias | Notificação SMTP e investigação |
| **Tentativas de login falhas (brute force)** | Nginx/Fail2ban / SIEM | > 10 falhas/5min por IP | Ban temporário + log auditoria |
| **Acesso a roles Postgres não autorizado** | `pg_audit` / `pgaudit.log` | Qualquer `GRANT/REVOKE` não planejado | Alerta + investigação |

**Dashboards sugeridos (Grafana):**
- *Crypto Health*: chaves ativas, idade, última rotação
- *Outbox Pipeline*: lag, throughput, erros de decifragem
- *Backup*: tamanho, duração, status SHA256, última restore-test OK
- *DB Roles*: concessões ativas, mudanças recentes

### 3. Reativação Opcional do Envelope Híbrido (RSA/ECC)

O código permanece em `HybridCrypto` (`RSA-OAEP-256-A256GCM`, `ECDH-P256-HKDF-SHA256-A256GCM`) para:
- **Testes isolados** de envelope (ex.: exportação XLSX cifrada para parceiro externo)
- **Futura integração** com PKI corporativa (certificados X.509, HSM)

**Critérios para reativar no pipeline principal:**
1. Necessidade real de *key wrapping* assimétrico (ex.: múltiplos destinatários, escrow de chaves)
2. HSM ou KMS corporativo disponível para operações RSA/ECDH
3. Threat model atualizado justificando camada extra além de AES-256-GCM + HMAC

> **Decisão 14/12/2026:** Camada removida por YAGNI — AES-256-GCM com chave simétrica rotacionada + HMAC determinístico atende confidencialidade + integridade + busca/agregação no DW. Envelope adicionava complexidade operacional (gestão de chaves assimétricas, PEMs, passphrases) sem benefício marginal no cenário atual.

### 4. Hardening Contínuo (Backlog)

| Item | Esforço | Prioridade |
|------|---------|------------|
| `pg_cron` job: purge `outbox_events` > 7 dias (ou mover para tabela fria) | 0.5 dia | Alta |
| Rate limiting por IP + usuário na API (token bucket Redis) | 1 dia | Média |
| WAF (ModSecurity/Cloudflare) na borda para OWASP Top 10 | 2 dias | Média |
| Certificate Transparency monitoring para domínios LoteCheck | 0.5 dia | Baixa |
| Secret scanning (gitleaks/trufflehog) no CI/CD | 0.5 dia | Alta |
| SBOM geração (Syft) + scan vulnerabilidades (Grype) no pipeline | 1 dia | Média |

---

## 📋 Critérios de Sucesso Operacional (Definition of Done Contínua)

- [ ] Rotação de chaves `PROTECAO_*` executada sem downtime (janela ≤ 30 min)
- [ ] Backup/restore QA semanal automatizado no CI (GitHub Actions / GitLab CI)
- [ ] Alertas de worker outbox + backup + decifragem disparando em < 2 min
- [ ] Dashboard *Crypto Health* atualizado com datas de última rotação
- [ ] `pg_cron` purge outbox ativo e monitorado
- [ ] Documentação de runbook `ROTACAO_CHAVES.md` e `RESTAURACAO_BACKUP.md` versionada

---

## 🔗 Arquivos de Referência Atuais

| Arquivo | Descrição |
|---------|-----------|
| `api-php/app/Infrastructure/Protecao/CifraDeCampo.php` | AES-256-GCM + HMAC-SHA256 (campo matricula) |
| `api-php/database/migrations/2026_12_14_000007_cifrar_matricula.php` | Migration idempotente OLTP + DW + outbox |
| `api-php/database/migrations/2026_12_14_000009_recuperar_matriculas_de_eventos_legados.php` | Correção cross-lote no DW (evita contaminação) |
| `api-php/app/Infrastructure/Crypto/HybridCrypto.php` | Envelope RSA/ECC (mantido para testes isolados) |
| `api-php/storage/crypto/keyring.json` | Chaveiro versionado (RSA + 3×ECC) |
| `docker/backup/backup.sh` | `pg_dump \| age -r` + SHA256 + retenção 14 dias |
| `docker/backup/restore-test.sh` | Validação automática SHA256 + contagens |
| `docker/postgres/init/02-roles.sh` | Roles `api`, `worker`, `backup` least-privilege |
| `docker/nginx/default.conf` | HSTS + security headers (TLS termina no edge) |
| `api-php/config/crypto.php` | Configuração keyring + passphrases via env |
| `api-php/tests/Feature/Protecao/CifrarMatriculaMigrationTest.php` | Teste da migration completa |
| `api-php/tests/Unit/Infrastructure/Protecao/CifraDeCampoTest.php` | Unit tests cifra + HMAC |

---

## ⚠️ Riscos Residuais e Mitigações

| Risco | Probabilidade | Impacto | Mitigação Atual | Próxima Ação |
|-------|---------------|---------|-----------------|--------------|
| Worker outbox para sem monitoramento | Média | Alto | Logs estruturados + métrica Prometheus planejada | Implementar alerta `outbox_lag_seconds > 300` |
| Tabela `outbox_events` cresce indefinidamente | Alta | Médio | Retenção 14 dias no backup; purga manual | `pg_cron` job purge 7 dias |
| DW no mesmo PostgreSQL = contenção I/O | Média | Alto | Índices otimizados; `worker` role limitada | Migrar DW para read-replica na Fase 2 |
| Chave `PROTECAO_CAMPO_KEY` vazada | Baixa | Crítico | Chave fora do repo; apenas em `.env` + Vault | Rotação 90 dias + script automatizado |
| Chave privada age vazada (backup) | Baixa | Crítico | Privada **fora do servidor** (custodians offline) | Rotação 180 dias + split knowledge |
| Concorrência otimista falha silenciosamente | Baixa | Alto | Versionamento em `lotes_chamados` + testes | Testes de carga + chaos engineering |

---

## 📅 Cronograma Sugerido

| Semana | Foco |
|--------|------|
| **16-22 Dez** | Monitoramento/Alertas (Prometheus + Grafana + Alertmanager) |
| **23-29 Dez** | `pg_cron` purge outbox + rate limiting API + secret scanning CI |
| **06-12 Jan** | **Rotação chaves `PROTECAO_*`** (janela manutenção) + runbook |
| **13-19 Jan** | Backup age key rotation + restore-test CI automatizado |
| **20-26 Jan** | WAF borda + CT monitoring + SBOM pipeline |
| **Contínuo** | Revisão mensal de roles Postgres + acesso least-privilege |

---

## ✅ Checklist de Encerramento da Fase de Criptografia

- [x] TLS no edge (proxy reverso)
- [x] AES-256-GCM + HMAC-SHA256 em repouso (OLTP + DW)
- [x] Outbox events sem matrícula em claro
- [x] Backups cifrados com age/X25519 (chave privada offline)
- [x] Roles Postgres least-privilege (api, worker, backup)
- [x] Migration idempotente + correção cross-lote
- [x] Testes: 166 Pest / 871 assertions passando
- [x] PHPStan level 5 + Pint + Frontend lint/build
- [x] Backup/restore QA validado
- [ ] **Monitoramento/Alertas operacionais** (próximo)
- [ ] **Rotação de chaves agendada + automatizada** (próximo)
- [ ] **Runbooks documentados** (próximo)

---

> **Nota:** Este plano substitui o anterior (focado em features de negócio). A segurança defensiva de criptografia está **concluída e validada**. O foco agora é **excelência operacional**: monitoramento, rotação, runbooks e hardening contínuo.
