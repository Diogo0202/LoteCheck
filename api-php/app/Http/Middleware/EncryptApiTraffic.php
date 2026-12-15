<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Infrastructure\Crypto\CryptoException;
use App\Infrastructure\Crypto\HybridCrypto;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class EncryptApiTraffic
{
    public const CONTENT_TYPE = 'application/vnd.lotecheck.encrypted+json';

    public function __construct(private HybridCrypto $crypto, private bool $required = false) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('crypto.public', 'lotes.export')) {
            return $next($request);
        }

        $recipient = $request->headers->get('X-LoteCheck-ECC-Public');
        $content = $request->getContent();
        $encrypted = $request->headers->get('CONTENT_TYPE') === self::CONTENT_TYPE;

        try {
            if ($this->required && ! is_string($recipient)) {
                return $this->error('O canal criptografado é obrigatório.', 400);
            }
            if ($encrypted) {
                $this->decryptRequest($request, $content);
            } elseif ($this->required && $content !== '') {
                return $this->error('Envie o corpo em um envelope criptografado.', 415);
            }

            $response = $next($request);
        } catch (CryptoException) {
            $response = $this->error('Não foi possível validar o envelope criptográfico.', 422);
        }

        if (! is_string($recipient) || ! $response instanceof JsonResponse || $response->getStatusCode() === 204) {
            return $response;
        }

        try {
            $publicPem = HybridCrypto::publicKeyFromBase64Url($recipient);
            $context = $this->context($request, 'response');
            $envelope = $this->crypto->encryptEcc(
                'ecc-json',
                (string) $response->getContent(),
                $context,
                's2c',
                $publicPem,
                HybridCrypto::publicKeyFingerprint($publicPem),
            );
            $response->setContent(json_encode($envelope, JSON_THROW_ON_ERROR));
            $response->headers->set('Content-Type', self::CONTENT_TYPE);
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->remove('Content-Length');

            return $response;
        } catch (Throwable) {
            return $this->error('Não foi possível proteger a resposta.', 500);
        }
    }

    private function decryptRequest(Request $request, string $content): void
    {
        /** @var array<string, mixed> $envelope */
        $envelope = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($envelope)) {
            throw CryptoException::invalidEnvelope();
        }

        $context = $this->context($request, 'request');
        $plaintext = $request->isMethod('POST') && $request->routeIs('lotes.store')
            ? $this->crypto->decryptRsa('rsa-xlsx', $envelope, $context, 'c2s')
            : $this->crypto->decryptEcc('ecc-json', $envelope, $context, 'c2s');
        $decoded = json_decode($plaintext, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw CryptoException::invalidEnvelope();
        }

        $request->headers->set('CONTENT_TYPE', 'application/json');
        $request->setJson(new ParameterBag($decoded));
        $request->request->replace($decoded);
    }

    private function context(Request $request, string $kind): string
    {
        return $kind.':'.$request->getMethod().':'.$request->getRequestUri();
    }

    private function error(string $message, int $status): HttpResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
