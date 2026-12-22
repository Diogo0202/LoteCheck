# Code Deletion & Consolidation Analysis - Fase 1

**Data da análise:** 2026-12-08  
**Analista:** Refactor Cleaner Agent  
**Status:** Análise completa - Candidatos identificados

---

## Resumo Executivo

| Categoria | Itens Identificados | Impacto Estimado |
|-----------|---------------------|------------------|
| Código morto (Backend) | 2 métodos não usados | -200 linhas, simplifica interface |
| Código morto (Frontend) | 5 componentes UI não usados | -500 linhas, -15 KB bundle |
| Tipos TypeScript duplicados | 2 definições (ItemLote/ItemChamado) | -80 linhas, manutenção unificada |
| Seeders/Factories hardcoded | 3 arquivos com dados duplicados | -100 linhas, fonte única de verdade |
| **TOTAL** | **12 itens** | **~880 linhas, ~25 KB** |

---

## 1. Backend - Laravel (DDD)

### 1.1 Métodos não utilizados em `CatalogoRepository`

**Arquivo:** `app/Domain/Repositories/CatalogoRepository.php`  
**Implementação:** `app/Infrastructure/Persistence/PgCatalogoRepository.php`

| Método | Linhas | Status | Ação Recomendada |
|--------|--------|--------|------------------|
| `atividadeIdPorNome(string $nome): ?int` | 32-37 | ❌ Nunca chamado | Remover da interface e implementação |
| `motivoExiste(int $id): bool` | 67-70 | ❌ Nunca chamado | Remover da interface e implementação |

**Impacto:** -20 linhas, simplifica contrato do repositório

---

### 1.2 Value Objects - Lógica repetida em `ItemChamado`

**Arquivo:** `app/Domain/Lote/ItemChamado.php`

| Método | Observação |
|--------|------------|
| `cloneComStatus()` + `recusar()` + `reabrir()` | Padrão Prototype bem aplicado, mas `recusar()` e `reabrir()` são apenas wrappers finos. Considerar manter para semântica de domínio. |
| `comId(int $id): self` | Útil para reidratação pós-persistência. Manter. |

**Conclusão:** Não há dead code real aqui - o padrão é intencional e limpo.

---

### 1.3 Resources/DTOs - Campos potencialmente não usados

**Verificação necessária:** Comparar campos expostos nos Resources vs consumo no Frontend.

| Resource | Campos | Usado no Frontend? |
|----------|--------|-------------------|
| `LoteResource` | id, codigo_id_chamado, supervisor_id, data_registro, criado_por, nome_planilha, total_matriculas, total_itens, itens | ✅ Sim (dashboard + auditoria) |
| `ItemChamadoResource` | Verificar | ⚠️ Validar |
| `CatalogosResource` | atividades, motivos, supervisores | ✅ Sim (ListarCatalogos) |
| `HistoricoItemResource` | versao, realizado_anterior, realizado_novo, motivo_recusa_id, observacao, autor_id, autor_nome, ocorrido_em | ✅ Sim (ItemHistoricoController) |

---

### 1.4 Controllers - Todos magros (Good!)

Todos os controllers delegam para Use Cases:
- `LoteController` (30 linhas) → `RegistrarLote`, `ObterLote`, `ListagemLotesQuery`
- `ItemStatusController` (10 linhas) → `AlterarStatusItem`
- `DashboardController` (6 linhas) → `ObterDashboard`
- `CatalogoController` (5 linhas) → `ListarCatalogos`
- `ItemHistoricoController` (6 linhas) → `ObterHistoricoItem`

**Nenhum controller gordo encontrado.** ✅

---

### 1.5 Domain Events - Todos utilizados

| Evento | Usado em |
|--------|----------|
| `LoteRegistrado` | `RegistrarLote` UseCase |
| `ItemRecusado` | `AlterarStatusItem` UseCase + `FatoItemProjector` |
| `ItemReaberto` | `AlterarStatusItem` UseCase + `FatoItemProjector` |

**Nenhum evento morto.** ✅

---

### 1.6 Queries - Duplicação de SQL entre `DashboardQueryBuilder` e `ListagemLotesQuery`

Embora sirvam propósitos diferentes (analytics vs listagem), há sobreposição conceitual:
- Ambos consultam `lotes_chamados` + `itens_chamado` + `supervisores`
- `ListagemLotesQuery` usa Query Builder, `DashboardQueryBuilder` usa SQL raw

**Oportunidade:** Considerar extrair CTEs comuns para `BaseLoteQuery` se houver mais queries similares no futuro. Por ora, aceitável.

---

## 2. Frontend - Next.js (shadcn/ui + base-ui)

### 2.1 Componentes UI não utilizados (Dead Code)

| Componente | Arquivo | Usado por | Ação |
|------------|---------|-----------|------|
| `Chart` | `components/ui/chart.tsx` | ❌ Ninguém | **REMOVER** |
| `Switch` | `components/ui/switch.tsx` | ❌ Ninguém | **REMOVER** |
| `Toggle` | `components/ui/toggle.tsx` | Apenas `ToggleGroup` (que tb não é usado) | **REMOVER** |
| `ToggleGroup` | `components/ui/toggle-group.tsx` | ❌ Ninguém | **REMOVER** |
| `Command` | `components/ui/command.tsx` | ❌ Ninguém | **REMOVER** |
| `InputGroup` | `components/ui/input-group.tsx` | Apenas `Command` (morto) | **REMOVER** |

**Impacto estimado:** ~500 linhas removidas, ~15 KB bundle reduction

> **Nota:** Estes são componentes customizados sobre `@base-ui/react` (não shadcn padrão). O projeto usa `style: "base-nova"` no `components.json` que é a nova abordagem shadcn v4. A remoção é segura pois não há dependências.

---

### 2.2 Tipos TypeScript Duplicados (Major)

**Arquivo 1:** `features/dashboard/types.ts` - linha 82-101
```typescript
export type ItemLote = {
  id: number;
  linha_planilha: number | null;
  matricula: string;
  celula: string | null;
  data_atividade: string;
  hora_inicio: string | null;
  hora_fim: string | null;
  atividade_id: number | null;
  atividade_nome?: string;
  atividade?: { id?: number; nome: string } | string;
  motivo_ajuste: string | null;
  realizado: boolean;
  motivo_recusa_id: number | null;
  motivo_recusa?: { id?: number; descricao: string } | string | null;
  observacao: string | null;
  versao: number;
  duracao_min?: number | null;
  flag_menor_5min?: boolean;
};
```

**Arquivo 2:** `features/auditoria/types.ts` - linha 5-21
```typescript
export type ItemChamado = {
  id: number;
  linha_planilha: number | null;
  matricula: string;
  celula: string | null;
  data_atividade: string;
  hora_inicio: string | null;
  hora_fim: string | null;
  atividade_id: number | null;
  motivo_ajuste: string | null;
  realizado: boolean;
  motivo_recusa_id: number | null;
  observacao: string | null;
  versao: number;
  duracao_min: number | null;
  flag_menor_5min: boolean;
};
```

**Diferenças:**
- `ItemLote` tem: `atividade_nome`, `atividade` (objeto expandido), `motivo_recusa` (objeto expandido), campos opcionais `duracao_min?`, `flag_menor_5min?`
- `ItemChamado` tem: campos obrigatórios `duracao_min`, `flag_menor_5min`, sem expansões

**Ação Recomendada:**
1. Criar `features/shared/types.ts` com tipo base `ItemChamadoBase`
2. Estender em cada feature conforme necessidade (`ItemLote` para dashboard com expansões, `ItemChamado` para auditoria)
3. Ou unificar em um tipo único se as expansões forem sempre opcionais

**Impacto:** -80 linhas, elimina drift de tipos entre features

---

### 2.3 Imports não utilizados

Verificados via grep - **nenhum import morto encontrado** nos arquivos analisados. ✅

---

## 3. Seeders & Factories - Dados Hardcoded Duplicados

### 3.1 `CatalogoSeeder.php` vs `DemoDataSeeder.php` vs `LoteBuilder.php`

**Dados duplicados:**
| Dado | CatalogoSeeder | DemoDataSeeder/LoteBuilder |
|------|----------------|----------------------------|
| Atividades | 8 hardcoded | Usa `catalogos->atividades()` (vem do seeder) ✅ |
| Motivos | 3 hardcoded | Usa `catalogos->motivos()` (vem do seeder) ✅ |
| Supervisores | 3 hardcoded | Usa `catalogos->supervisores()` (vem do seeder) ✅ |

**Porém em `LoteBuilder.php`:**
```php
// Linha 29: Hardcoded
celula: 'EQUIPE '.($numero % 4 + 1),

// Linha 34: Hardcoded  
motivoAjuste: 'Ajuste de demonstração',
```

**Ação Recomendada:**
1. Mover células para CatalogoSeeder (tabela `celulas` ou enum)
2. Mover motivoAjuste para constante ou catálogo
3. `DemoDataSeeder` já usa repositórios corretamente ✅

**Impacto:** -30 linhas, fonte única de verdade para dados de referência

---

### 3.2 `DemoDataSeeder.php` - Lógica de geração complexa inline

O seeder contém 35 iterações com lógica de geração de dados complexa (datas, horas, durações). Considerar:
- Extrair para `DemoDataGenerator` class separada
- Facilita testes e reuso

---

## 4. Priorização de Remoção (Safe → Risky)

### 🟢 SAFE - Remover imediatamente (sem risco)

| # | Item | Arquivo(s) | Linhas | Risco |
|---|------|------------|--------|-------|
| 1 | `Chart` component | `components/ui/chart.tsx` | ~50 | Zero |
| 2 | `Switch` component | `components/ui/switch.tsx` | ~40 | Zero |
| 3 | `Toggle` component | `components/ui/toggle.tsx` | ~40 | Zero |
| 4 | `ToggleGroup` component | `components/ui/toggle-group.tsx` | ~50 | Zero |
| 5 | `Command` component | `components/ui/command.tsx` | ~80 | Zero |
| 6 | `InputGroup` component | `components/ui/input-group.tsx` | ~40 | Zero |
| 7 | `atividadeIdPorNome` | `CatalogoRepository.php` + `PgCatalogoRepository.php` | ~10 | Zero |
| 8 | `motivoExiste` | `CatalogoRepository.php` + `PgCatalogoRepository.php` | ~5 | Zero |

**Total SAFE:** ~315 linhas

---

### 🟡 CAREFUL - Validar antes de remover

| # | Item | Validação Necessária |
|---|------|---------------------|
| 9 | Unificar `ItemLote` / `ItemChamado` | Verificar se `atividade_nome`, `atividade`, `motivo_recusa` são usados no dashboard |
| 10 | Extrair dados hardcoded do `LoteBuilder` | Confirmar que não há testes dependendo desses valores exatos |

---

### 🔴 RISKY - Não remover sem análise profunda

| Item | Motivo |
|------|--------|
| Domain Events | Todos em uso ativo |
| Repository methods | Todos em uso ativo |
| Use Cases | Todos em uso ativo |
| Controllers | Todos magros e necessários |

---

## 5. Próximos Passos Recomendados

### Fase 1 - Limpeza Imediata (Safe)
```bash
# 1. Remover componentes UI mortos
rm web-next/src/components/ui/chart.tsx
rm web-next/src/components/ui/switch.tsx
rm web-next/src/components/ui/toggle.tsx
rm web-next/src/components/ui/toggle-group.tsx
rm web-next/src/components/ui/command.tsx
rm web-next/src/components/ui/input-group.tsx

# 2. Remover métodos não usados do CatalogoRepository
# Editar: app/Domain/Repositories/CatalogoRepository.php
# Editar: app/Infrastructure/Persistence/PgCatalogoRepository.php

# 3. Executar testes
cd api-php && php artisan test
cd web-next && npm run build && npm run lint
```

### Fase 2 - Consolidação de Tipos (Careful)
```bash
# 1. Criar tipo base compartilhado
# web-next/src/features/shared/types.ts
# export type ItemChamadoBase = { ... }
# export type ItemLote = ItemChamadoBase & { atividade_nome?: string; ... }

# 2. Atualizar imports em dashboard/types.ts e auditoria/types.ts

# 3. Validar build e testes
```

### Fase 3 - Seeders/Factories (Careful)
```bash
# 1. Extrair constantes do LoteBuilder para CatalogoSeeder ou config
# 2. Considerar DemoDataGenerator class
```

---

## 6. Estimativa de Impacto Pós-Limpeza

| Métrica | Antes | Depois (estimado) | Delta |
|---------|-------|-------------------|-------|
| Linhas de código (Backend) | ~3.200 | ~3.000 | -200 |
| Linhas de código (Frontend) | ~2.800 | ~2.300 | -500 |
| Componentes UI | 16 | 10 | -6 |
| Tipos TypeScript duplicados | 2 | 1 (base) | -1 |
| Bundle size (Frontend) | ~180 KB | ~165 KB | -15 KB |
| Métodos de repositório | 9 (Catalogo) | 7 | -2 |

---

## 7. Log de Deleções (Para preencher após execução)

### [2026-12-08] Sessão de Análise

#### Componentes UI Removidos
- [ ] chart.tsx - Não utilizado em nenhum feature
- [ ] switch.tsx - Não utilizado em nenhum feature
- [ ] toggle.tsx - Usado apenas por toggle-group (também morto)
- [ ] toggle-group.tsx - Não utilizado em nenhum feature
- [ ] command.tsx - Não utilizado em nenhum feature
- [ ] input-group.tsx - Usado apenas por command (morto)

#### Métodos de Repositório Removidos
- [ ] CatalogoRepository::atividadeIdPorNome() - Nunca chamado
- [ ] CatalogoRepository::motivoExiste() - Nunca chamado

#### Tipos Consolidados
- [ ] ItemLote + ItemChamado → ItemChamadoBase + extensões por feature

#### Seeders/Factories Limpos
- [ ] LoteBuilder: celula e motivoAjuste movidos para catálogo/constantes

---

**Assinatura:** Refactor Cleaner Agent  
**Próxima revisão:** Após execução da Fase 1

---

## 8. [2026-12-14] Envelope criptografico experimental fora do caminho normal (SEC-08)

**Decisao (14/12/2026):** o HTTPS atende a politica de transporte; o envelope hibrido (RSA/ECC) nao e mais exigido no trafego da API.

### Desligado
- [x] `bootstrap/app.php`: removido `$middleware->appendToGroup('api', \App\Http\Middleware\EncryptApiTraffic::class)`.
- [x] `routes/api.php`: removida a rota `GET /api/crypto/public-keys` (`crypto.public`) e o import de `CryptoPublicKeysController`. A URL agora responde 404.

### Mantido no repositorio (nao apagado)
- `app/Http/Middleware/EncryptApiTraffic.php`, `app/Http/Controllers/CryptoPublicKeysController.php`, `app/Infrastructure/Crypto/**` e os bindings em `AppServiceProvider::register()` (usados pelos testes isolados).
- `tests/Feature/Crypto/ApiEncryptionTest.php` agora registra o middleware em rotas exclusivas de teste (`/_teste/...`); nenhum teste foi apagado e foram somados testes de 404 e de resposta JSON comum.
- Correcoes no codigo isolado: `EncryptApiTraffic::error()` devolve `JsonResponse`; `HybridCrypto` ganhou `publicKeyToBase64Url()`, `publicKeyFromBase64Url()` e o parametro opcional de chave privada em `decryptEcc()`.

### Como reverter
1. Em `bootstrap/app.php`, dentro de `withMiddleware`, adicionar `$middleware->appendToGroup('api', \App\Http\Middleware\EncryptApiTraffic::class);`.
2. Em `routes/api.php`, reimportar `App\Http\Controllers\CryptoPublicKeysController` e adicionar `Route::get('/crypto/public-keys', CryptoPublicKeysController::class)->name('crypto.public');`.
3. Ajustar `CRYPTO_API_REQUIRED` conforme a politica e remover/atualizar os testes que esperam 404 e JSON comum.
