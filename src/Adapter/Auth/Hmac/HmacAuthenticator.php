<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Auth\Hmac;

use Closure;
use DateTimeImmutable;
use Fight\Common\Application\Auth\Authenticator;
use Fight\Common\Application\Auth\Exception\AuthException;
use Fight\Common\Application\HttpFoundation\HttpStatus;
use Fight\Common\Domain\Auth\Nonce;
use Fight\Common\Domain\Auth\NonceRepository;
use Fight\Common\Domain\Exception\DomainException;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Class HmacAuthenticator
 */
final class HmacAuthenticator implements Authenticator
{
    use HmacMethods;

    /**
     * @var string[]
     */
    private static array $requiredHeaders = [
        'Authorization',
        'Credential',
        'Signature',
        'X-Timestamp',
        'X-Nonce'
    ];
    private string $secret;
    private readonly string $publicCredential;
    private readonly ?NonceRepository $nonceRepository;

    /**
     * Constructs HmacAuthenticator
     *
     * Both released repository names remain optional. Null supplies no repository; identical
     * instances agree, while distinct non-null instances reject before construction effects.
     *
     * @phpstan-param (Closure(): int)|null $clock Trusted server clock in Unix seconds
     */
    public function __construct(
        string $public,
        string $private,
        private readonly int $timeTolerance,
        ?NonceRepository $nonceRepository = null,
        ?NonceRepository $nonces = null,
        private readonly ?Closure $clock = null
    ) {
        if ($nonceRepository !== null && $nonces !== null && $nonceRepository !== $nonces) {
            throw new DomainException('Conflicting HMAC nonce repositories.');
        }

        $this->nonceRepository = $nonceRepository ?? $nonces;
        $this->publicCredential = $public;
        $this->secret = hex2bin($private);
    }

    /**
     * @inheritDoc
     */
    public function validate(ServerRequestInterface $request): bool
    {
        $server = $request->getServerParams();

        // validate that required headers are present
        foreach (static::$requiredHeaders as $requiredHeader) {
            if (!$request->hasHeader($requiredHeader)) {
                $message = sprintf('%s is a required header', $requiredHeader);
                throw new AuthException($message, HttpStatus::UNPROCESSABLE_ENTITY);
            }
        }

        // validate that the timestamp is in bounds
        $authenticationTime = $this->currentSecond();
        $requestTime = $server['REQUEST_TIME'] ?? $authenticationTime;
        $timestamp = (int) $request->getHeaderLine('X-Timestamp');
        $lastAcceptedSecond = $timestamp + $this->timeTolerance;
        if (
            $timestamp > min($requestTime, $authenticationTime)
            || $lastAcceptedSecond < max($requestTime, $authenticationTime)
        ) {
            throw new AuthException('Timestamp out of bounds', HttpStatus::BAD_REQUEST);
        }

        // validate that the credential matches the public key
        if ($this->publicCredential !== $request->getHeaderLine('Credential')) {
            throw new AuthException('Invalid credential', HttpStatus::UNAUTHORIZED);
        }

        $content = (string) $request->getBody();
        $hasContentHash = $request->hasHeader('X-Content-SHA256');
        if (!$hasContentHash && $content !== '') {
            throw new AuthException(
                'X-Content-SHA256 header is required with content',
                HttpStatus::UNPROCESSABLE_ENTITY
            );
        }

        if ($hasContentHash && !hash_equals(hash('sha256', $content), $request->getHeaderLine('X-Content-SHA256'))) {
            throw new AuthException('Invalid content hash', HttpStatus::BAD_REQUEST);
        }

        // validate HMAC request signature
        $method = strtoupper($request->getMethod());
        $uri = $this->normalizeUri($request->getUri());

        $authority = $uri->getAuthority();
        $path = $uri->getPath();
        $query = $uri->getQuery();

        $headers = [];
        $headers['X-Timestamp'] = (int) $request->getHeaderLine('X-Timestamp');
        $headers['X-Nonce'] = $request->getHeaderLine('X-Nonce');
        if ($hasContentHash) {
            $headers['X-Content-SHA256'] = $request->getHeaderLine(
                'X-Content-SHA256'
            );
        }

        $canonicalRequest = $this->createCanonicalRequestString(
            $method,
            $authority,
            $path,
            $query,
            $headers
        );

        $signature = $this->createSignature($canonicalRequest, (int) $request->getHeaderLine('X-Timestamp'));

        if (!hash_equals($signature, $request->getHeaderLine('Signature'))) {
            throw new AuthException('Invalid signature', HttpStatus::UNAUTHORIZED);
        }

        try {
            if ($this->nonceRepository instanceof NonceRepository) {
                // Keep the nonce until the whole last accepted second has elapsed.
                $expiresAt = DateTimeImmutable::createFromTimestamp($lastAcceptedSecond)->setMicrosecond(999999);
                $nonce = new Nonce($request->getHeaderLine('X-Nonce'), $expiresAt);
                $this->nonceRepository->consume($nonce);
            }
        } catch (Throwable $throwable) {
            throw new AuthException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        // Verification and nonce storage can run past the cutoff even with a fresh timestamp at entry.
        if ($this->currentSecond() > $lastAcceptedSecond) {
            throw new AuthException('Timestamp out of bounds', HttpStatus::BAD_REQUEST);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    protected function getSecret(): string
    {
        return $this->secret;
    }

    /**
     * Returns the current server time in whole Unix seconds
     */
    private function currentSecond(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }
}
