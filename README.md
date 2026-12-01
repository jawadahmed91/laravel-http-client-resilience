# Laravel HTTP Client Resilience

A catalog client makes a read-only GET with a one-second connection timeout and a three-second timeout per attempt. It retries connection failures and upstream 502, 503, or 504 responses up to two additional times and returns null on 404.

## Run the example tests

~~~sh
composer install
composer test
~~~

## Add this to an existing Laravel project

1. Use Laravel 13 and PHP 8.3 or newer. The framework includes the HTTP client. Enable PHP cURL for the connection timeout and configure your trusted HTTPS catalog origin in `.env` as `CATALOG_BASE_URL=https://catalog.example.test`. Replace the example hostname with the service you operate or trust.
2. Add `'catalog' => ['base_url' => env('CATALOG_BASE_URL')],` to `config/services.php`. Run `php artisan config:clear` in development or rebuild the config cache with `php artisan config:cache` during deployment.
3. Copy `CatalogClient.php` to `app/Services/CatalogClient.php` and change its namespace to `App\Services`. Import that class and `Illuminate\Http\Client\Factory` in your existing `AppServiceProvider` and add this binding to `register()`.

   ~~~php
   $this->app->bind(CatalogClient::class, fn ($app) => new CatalogClient(
       $app->make(Factory::class),
       (string) config('services.catalog.base_url'),
   ));
   ~~~

4. Inject `CatalogClient` into your internal catalog controller or use this route in `routes/web.php`. Import `App\Services\CatalogClient` and adapt the authorization middleware for your project. This example assumes the upstream returns JSON with matching `sku` and string `name` fields.

   ~~~php
   Route::get('/catalog/{sku}', function (string $sku, CatalogClient $catalog) {
       try {
           $product = $catalog->product($sku);
       } catch (\Illuminate\Http\Client\ConnectionException |
                \Illuminate\Http\Client\RequestException |
                \UnexpectedValueException $exception) {
           report($exception);
           abort(502, 'Catalog unavailable.');
       }

       abort_if($product === null, 404);

       return response()->json($product);
   })->where('sku', '[A-Za-z0-9_-]{1,64}')->middleware('auth');
   ~~~

5. Request `/catalog/A-12` as an authenticated user against a development upstream. Check that the endpoint returns a product for a valid SKU, 404 for a missing SKU, and 502 if the service remains unavailable.
6. Copy `CatalogClientTest.php` to `tests/Unit/CatalogClientTest.php`, update the class import, then run `php artisan test --filter=CatalogClientTest`. The suite uses fake HTTP responses and never calls an external catalog. Size the retries and timeouts to fit the request budget of your caller.

[Laravel HTTP client documentation](https://laravel.com/docs/13.x/http-client)
