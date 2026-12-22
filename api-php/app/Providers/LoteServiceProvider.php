<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\FabricaDeLote;
use App\Application\Contracts\HistoricoItemQuery;
use App\Application\Contracts\TransactionManager;
use App\Application\Exceptions\ItemDesatualizadoException;
use App\Domain\Exceptions\ItemNaoEncontradoException;
use App\Domain\Exceptions\LoteDuplicadoException;
use App\Domain\Exceptions\MotivoObrigatorioException;
use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Exceptions\VersaoDesatualizadaException;
use App\Domain\Repositories\EventPublisher;
use App\Domain\Repositories\LoteRepository;
use App\Infrastructure\Factories\ExportFactory;
use App\Infrastructure\Factories\LoteFactory;
use App\Infrastructure\Factories\XlsxAuditadoExportFactory;
use App\Infrastructure\Outbox\OutboxWriter;
use App\Infrastructure\Outbox\RehydratedDomainEvent;
use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use App\Infrastructure\Persistence\EloquentHistoricoItemQuery;
use App\Infrastructure\Persistence\EloquentLoteRepository;
use App\Infrastructure\Persistence\LaravelTransactionManager;
use App\Infrastructure\Projections\FatoItemProjector;
use App\Infrastructure\Protecao\CifraDeCampo;
use App\Policies\ItemPolicy;
use App\Policies\LotePolicy;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Frente C: bindings de lotes/auditoria (repositório, outbox, policies) e mapeamento de exceções de domínio. */
final class LoteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CifraDeCampo::class, static function (): CifraDeCampo {
            $campoKey = config('protecao.campo_key');
            $hmacKey = config('protecao.hmac_key');

            return new CifraDeCampo(
                is_string($campoKey) ? $campoKey : null,
                is_string($hmacKey) ? $hmacKey : null,
            );
        });
        $this->app->bind(LoteRepository::class, EloquentLoteRepository::class);
        $this->app->bind(EventPublisher::class, OutboxWriter::class);
        $this->app->bind(TransactionManager::class, LaravelTransactionManager::class);
        $this->app->bind(FabricaDeLote::class, LoteFactory::class);
        $this->app->bind(ExportFactory::class, XlsxAuditadoExportFactory::class);
        $this->app->bind(HistoricoItemQuery::class, EloquentHistoricoItemQuery::class);
    }

    public function boot(): void
    {
        // Em requisições HTTP, chave ausente ou inválida derruba a aplicação já na subida, não no primeiro lote.
        if (! $this->app->runningInConsole()) {
            $this->app->make(CifraDeCampo::class);
        }

        Gate::policy(LoteChamadoModel::class, LotePolicy::class);
        Gate::policy(ItemChamadoModel::class, ItemPolicy::class);
        Event::listen(RehydratedDomainEvent::class, [FatoItemProjector::class, 'projetar']);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if (! $handler instanceof Handler) {
                return;
            }

            $handler->dontReport([
                LoteDuplicadoException::class,
                VersaoDesatualizadaException::class,
                MotivoObrigatorioException::class,
                ItemNaoEncontradoException::class,
                ValorInvalidoException::class,
            ]);
            $handler->renderable(fn (LoteDuplicadoException $e) => response()->json(['message' => $e->getMessage()], 409));
            $handler->renderable(fn (VersaoDesatualizadaException $e) => response()->json([
                'message' => 'Item alterado por outra pessoa',
                'versao_atual' => $e instanceof ItemDesatualizadoException ? $e->versaoAtual : null,
            ], 409));
            $handler->renderable(fn (MotivoObrigatorioException $e) => response()->json([
                'message' => $e->getMessage(),
                'errors' => ['motivo_recusa_id' => [$e->getMessage()]],
            ], 422));
            $handler->renderable(fn (ItemNaoEncontradoException $e) => response()->json(['message' => $e->getMessage()], 404));
            $handler->renderable(fn (ValorInvalidoException $e) => response()->json(['message' => $e->getMessage()], 422));
        });
    }
}
