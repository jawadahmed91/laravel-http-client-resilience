<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use LaravelExamples\HttpClientResilience\CatalogClient;
use PHPUnit\Framework\TestCase;

final class CatalogClientTest extends TestCase
{
    public function test_it_retries_a_temporary_failure_and_returns_the_product(): void
    {
        $http = new Factory();
        $http->preventStrayRequests()->fake([
            'https://catalog.example.test/products/A-12' => $http->sequence()
                ->pushStatus(503)
                ->push(['sku' => 'A-12', 'name' => 'Example']),
        ]);

        self::assertSame('Example', $this->client($http)->product('A-12')['name']);
        $http->assertSentCount(2);
        $http->assertSent(static fn (Request $request): bool => $request->method() === 'GET');
    }

    public function test_it_does_not_retry_missing_products(): void
    {
        $http = new Factory();
        $http->preventStrayRequests()->fake(['*' => Factory::response(status: 404)]);

        self::assertNull($this->client($http)->product('A-12'));
        $http->assertSentCount(1);
    }

    public function test_it_stops_after_three_temporary_failures(): void
    {
        $http = new Factory();
        $http->preventStrayRequests()->fake(['*' => Factory::response(status: 503)]);

        try {
            $this->client($http)->product('A-12');
            self::fail('The final HTTP error should propagate.');
        } catch (RequestException $exception) {
            self::assertSame(503, $exception->response->status());
            $http->assertSentCount(3);
        }
    }

    private function client(Factory $http): CatalogClient
    {
        return new CatalogClient($http, 'https://catalog.example.test', 0);
    }
}
