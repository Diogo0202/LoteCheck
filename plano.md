# Plano de Implementação - Validação Fase 1 LoteCheck

> Gerado automaticamente pelo agente Planner em 08/12/2026

## Status Atual: ~95% Completo

A Fase 1 (contratos em `docs/fase1-contratos.md`) está **quase finalizada**. O que falta são principalmente **testes automatizados** e **validações operacionais**.

---

## ✅ Já Implementado (Conforme Plano)

| Frente | Componente | Status |
|--------|------------|--------|
| **A - Banco** | Migrations OLTP + DW, Seeders, Factories, Models Eloquent | ✅ 100% |
| **B - Domínio** | VOs (CodigoChamado, Intervalo), Entities (LoteChamado, ItemChamado), Events, Repositories, Exceptions, Unit Tests | ✅ 100% |
| **C - Lotes/Auditoria** | Use Cases (RegistrarLote, ObterLote, AlterarStatusItem, ObterHistoricoItem, ObterHistoricoSupervisor, ObterDashboard), DTOs, LoteFactory, EloquentLoteRepository, OutboxWriter, Policies, Controllers/Requests/Resources, LoteServiceProvider, Feature Tests | ✅ ~95% |
| **D - Auth/Catálogos** | Login/Logout/Me (Sanctum SPA), ListarCatalogos + CatalogoCache, PgCatalogoRepository, SystemClock, CatalogoServiceProvider, Feature Tests | ✅ ~95% |

---

## 🔴 O Que Falta (Prioridade Alta)

| # | Item | Esforço | Bloqueia |
|---|------|---------|----------|
| 1 | Testes unitários restantes do domínio (Events, LoteChamado, Papel, Clock, CatalogoRepository) | 1-2 dias | Cobertura < 80% |
| 2 | Criar `LoteNaoEncontradoException` (hoje `ObterLote` lança `ItemNaoEncontradoException` genérica) | 0.5 dia | Testes unitários |
| 3 | Testes de projeção DW / Worker (validar pipeline outbox → worker → `dw.fato_*`, `dw.dim_*`) | 1-2 dias | Confiança no pipeline |
| 4 | Teste de exportação XLSX (`ExportarLoteController`) | 0.5 dia | Feature isolada |
| 5 | Validação CORS/Sanctum com frontend Next.js rodando | 0.5 dia | Integração real |
| 6 | Healthcheck `/api/health` | 0.5 dia | Observabilidade |

---

## Ordem Recomendada de Execução

1. **Testes unitários** → base de confiança
2. **Corrigir exceção de lote** → desbloqueia testes
3. **Testes DW/Worker** → valida pipeline completo
4. **Export XLSX** → feature isolada
5. **Frontend E2E** → validação real (ver relatório E2E-Runner)
6. **Healthcheck/Docs** → fechamento

---

## Critérios de Sucesso (Definition of Done)

- [ ] `composer test` passa 100% (unit + feature)
- [ ] `npm run test:parser` passa 100%
- [ ] Cobertura Pest ≥ 80% (excluindo vendors)
- [ ] Frontend E2E (Playwright) cobre 6 fluxos P0
- [ ] Docker compose up -d --build sobe em < 5 min
- [ ] `php artisan migrate` roda sem erros em banco limpo
- [ ] `./vendor/bin/pint --test` passa
- [ ] `./vendor/bin/phpstan analyse` passa (level 5+)

---

## Riscos Identificados

| Risco | Probabilidade | Impacto | Mitigação |
|-------|---------------|---------|-----------|
| Worker outbox para sem monitoramento | Média | Alto | Adicionar métricas Prometheus + alerta |
| Tabela `outbox_events` cresce indefinidamente | Alta | Médio | pg_cron job purge 7 dias |
| DW no mesmo PostgreSQL = contenção I/O | Média | Alto | Migrar para read-replica na Fase 2 |
| Concorrência otimista falha silenciosamente | Baixa | Alto | Testes de carga + versionamento |

---

## Dependências Entre Tarefas

```mermaid
graph TD
    A[Testes Unitários Domínio] --> B[Corrigir LoteNaoEncontradoException]
    B --> C[Testes DW/Worker]
    C --> D[Teste Export XLSX]
    D --> E[Validação CORS/Sanctum Frontend]
    E --> F[E2E Playwright]
    F --> G[Healthcheck + Docs]
```

---

## Comandos Úteis para Validação

```bash
# Subir ambiente completo
cd D:\LoteCheck
docker compose --profile app up -d --build postgres api nginx backup
docker compose exec -T api composer install --no-interaction
docker compose exec -T api php artisan migrate
docker compose --profile app up -d worker

# Testes API (requer postgres-test)
docker compose up -d --wait postgres-test
docker compose exec -T api ./vendor/bin/pest

# Testes Frontend
cd web-next
npm ci
npm run test:parser
npm run build

# Lint/Static Analysis
docker compose exec -T api ./vendor/bin/pint --test
docker compose exec -T api ./vendor/bin/phpstan analyse --memory-limit=512M
```

---

## Arquivos de Referência

- `docs/fase1-contratos.md` - Contratos técnicos oficiais
- `api-php/CLAUDE.md` - Guidelines Laravel Boost
- `docker-compose.yml` - Orquestração
- `README.md` - Instruções de setup