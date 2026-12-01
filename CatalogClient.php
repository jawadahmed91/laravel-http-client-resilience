<?php

declare(strict_types=1);

namespace LaravelExamples\HttpClientResilience;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;
use UnexpectedValueException;

final class CatalogClient
{
    public function __construct(
        private readonly Factory $http,
        private readonly string $baseUrl,
        private readonly int $retryDelayMs = 200,
    ) {
        if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false
            || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
            throw new InvalidArgumentException('Configure an HTTPS catalog base URL.');
        }
    }

    public function product(string $sku): ?array
    {
        if (! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $sku)) {
            throw new InvalidArgumentException('Invalid SKU.');
        }

        $response = $this->http->baseUrl($this->baseUrl)
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(1)
            ->timeout(3)
            ->retry(3, $this->retryDelayMs, static fn (Exception $error): bool =>
                $error instanceof ConnectionException
                || ($error instanceof RequestException && in_array($error->response->status(), [502, 503, 504], true)),
                throw: false,
            )
            ->get('products/'.$sku);

        if ($response->notFound()) {
            return null;
        }

        $response->throw();

        $product = $response->json();
        if (! $response->successful() || ! is_array($product) || ($product['sku'] ?? null) !== $sku
            || ! is_string($product['name'] ?? null)) {
            throw new UnexpectedValueException('The catalog returned an unexpected response.');
        }

        return ['sku' => $sku, 'name' => $product['name']];
    }
}
