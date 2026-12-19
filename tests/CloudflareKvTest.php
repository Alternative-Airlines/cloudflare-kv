<?php

namespace AlternativeAirlines\CloudflareKv\Tests;

use AlternativeAirlines\CloudflareKv\CloudflareKv;
use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use AlternativeAirlines\CloudflareKv\Facades\CloudflareKv as CloudflareKvFacade;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class CloudflareKvTest extends TestCase
{
    private const BASE = 'https://api.cloudflare.com/client/v4/accounts/acc-123/storage/kv';

    public function test_it_is_bound_in_the_container_and_facade(): void
    {
        $this->assertInstanceOf(CloudflareKv::class, $this->app->make('cloudflare-kv'));
        $this->assertSame($this->app->make('cloudflare-kv'), $this->app->make(CloudflareKv::class));
        $this->assertInstanceOf(CloudflareKv::class, CloudflareKvFacade::getFacadeRoot());
    }

    public function test_requests_have_a_connect_and_response_timeout(): void
    {
        $this->app['config']->set('cloudflare-kv.timeout', 7);
        $this->app->forgetInstance('cloudflare-kv');

        $kv = $this->app->make(CloudflareKv::class);
        $options = (fn () => $this->http()->getOptions())->call($kv);

        $this->assertSame(7, $options['timeout']);
        $this->assertSame(CloudflareKv::CONNECT_TIMEOUT, $options['connect_timeout']);
    }

    public function test_the_timeout_defaults_to_laravels_thirty_seconds(): void
    {
        $kv = new CloudflareKv('acc', 'token');

        $this->assertSame(30, (fn () => $this->http()->getOptions()['timeout'])->call($kv));
    }

    public function test_decimal_timeouts_from_the_env_are_kept(): void
    {
        $this->app['config']->set('cloudflare-kv.timeout', '0.5');
        $this->app->forgetInstance('cloudflare-kv');

        $kv = $this->app->make(CloudflareKv::class);

        $this->assertSame(0.5, (fn () => $this->http()->getOptions()['timeout'])->call($kv));
    }

    public function test_a_timeout_that_would_disable_it_falls_back_to_the_default(): void
    {
        foreach (['0', '-1', 'abc', '', null] as $value) {
            $this->app['config']->set('cloudflare-kv.timeout', $value);
            $this->app->forgetInstance('cloudflare-kv');

            $kv = $this->app->make(CloudflareKv::class);

            $this->assertSame(CloudflareKv::DEFAULT_TIMEOUT, (fn () => $this->http()->getOptions()['timeout'])->call($kv), var_export($value, true));
        }

        $this->assertSame(CloudflareKv::DEFAULT_TIMEOUT, (fn () => $this->timeout)->call(new CloudflareKv('acc', 'token', 0)));
    }

    public function test_it_lists_namespaces_with_the_bearer_token(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'result' => [['id' => 'ns-1']]])]);

        $result = CloudflareKvFacade::listNamespaces();

        $this->assertSame('ns-1', $result['result'][0]['id']);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === self::BASE.'/namespaces?page=1&per_page=20'
            && $request->hasHeader('Authorization', 'Bearer secret-token'));
    }

    public function test_it_pages_through_namespaces(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'result' => []])]);

        CloudflareKvFacade::listNamespaces(2, 100);

        Http::assertSent(fn (Request $request) => $request->url() === self::BASE.'/namespaces?page=2&per_page=100');
    }

    public function test_it_returns_raw_values_without_decoding(): void
    {
        Http::fake(['*' => Http::response('123', 200, ['Content-Type' => 'application/octet-stream'])]);

        $this->assertSame('123', CloudflareKvFacade::getRawValue('ns-1', 'a/b'));
        Http::assertSent(fn (Request $request) => $request->url() === self::BASE.'/namespaces/ns-1/values/a%2Fb');
    }

    public function test_it_puts_a_plain_value_as_text(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        CloudflareKvFacade::putValue('ns-1', 'greeting', 'hello');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === self::BASE.'/namespaces/ns-1/values/greeting'
            && $request->body() === 'hello'
            && $request->hasHeader('Content-Type', 'text/plain'));
    }

    public function test_it_url_encodes_keys(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        $kv = $this->app->make(CloudflareKv::class);
        $kv->putValue('ns-1', 'flights/london heathrow?x#y', 'v');
        $kv->getValue('ns-1', 'flights/london heathrow?x#y');
        $kv->deleteValue('ns-1', 'flights/london heathrow?x#y');
        $kv->getMetadata('ns-1', 'flights/london heathrow?x#y');

        $encoded = 'flights%2Flondon%20heathrow%3Fx%23y';

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::BASE."/namespaces/ns-1/values/{$encoded}");
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::BASE."/namespaces/ns-1/values/{$encoded}");
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::BASE."/namespaces/ns-1/values/{$encoded}");
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE."/namespaces/ns-1/metadata/{$encoded}");
    }

    public function test_it_puts_a_value_with_metadata_and_expiry(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        CloudflareKvFacade::putValue('ns-1', 'k', 'v', ['source' => 'test'], 60);

        Http::assertSent(function (Request $request) {
            $contentType = $request->header('Content-Type')[0] ?? '';

            return $request->method() === 'PUT'
                && $request->url() === self::BASE.'/namespaces/ns-1/values/k?expiration_ttl=60'
                && str_starts_with($contentType, 'multipart/form-data; boundary=')
                && str_contains($request->body(), 'name="value"')
                && str_contains($request->body(), 'name="metadata"')
                && str_contains($request->body(), '{"source":"test"}');
        });
    }

    public function test_one_call_does_not_leak_its_body_format_into_the_next(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        $kv = $this->app->make(CloudflareKv::class);
        $kv->putValue('ns-1', 'k', 'v', ['a' => 1]);
        $kv->putValue('ns-1', 'k', 'plain');
        $kv->createNamespace('My namespace');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::BASE.'/namespaces'
            && $request->hasHeader('Content-Type', 'application/json')
            && $request->data() === ['title' => 'My namespace']);
    }

    public function test_it_sends_bulk_writes_and_deletes_as_json(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        $kv = $this->app->make(CloudflareKv::class);
        $kv->putBulkValues('ns-1', [['key' => 'a', 'value' => '1'], ['key' => 'b', 'value' => '2']]);
        $kv->deleteBulkValues('ns-1', ['a', 'b']);

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && $r->url() === self::BASE.'/namespaces/ns-1/bulk'
            && $r->data() === [['key' => 'a', 'value' => '1'], ['key' => 'b', 'value' => '2']]);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::BASE.'/namespaces/ns-1/bulk/delete'
            && $r->data() === ['a', 'b']);
    }

    public function test_it_lists_keys_with_cursor_and_prefix(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'result' => []])]);

        CloudflareKvFacade::listKeys('ns-1', 'cur', 10, 'flights/');

        Http::assertSent(function (Request $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

            return $r->method() === 'GET'
                && str_starts_with($r->url(), self::BASE.'/namespaces/ns-1/keys?')
                && $query === ['cursor' => 'cur', 'limit' => '10', 'prefix' => 'flights/'];
        });
    }

    public function test_it_returns_the_raw_body_for_non_json_values(): void
    {
        Http::fake(['*' => Http::response('just text', 200, ['Content-Type' => 'text/plain'])]);

        $this->assertSame('just text', CloudflareKvFacade::getValue('ns-1', 'k'));
    }

    public function test_it_throws_with_cloudflare_error_messages(): void
    {
        Http::fake(['*' => Http::response([
            'success' => false,
            'errors' => [['code' => 10009, 'message' => 'get: key not found']],
        ], 404)]);

        try {
            CloudflareKvFacade::getValue('ns-1', 'missing');
            $this->fail('Expected a CloudflareKvException.');
        } catch (CloudflareKvException $e) {
            $this->assertSame('get: key not found', $e->getMessage());
            $this->assertSame(404, $e->getCode());
            $this->assertSame(404, $e->getResponse()?->status());
        }
    }

    public function test_it_falls_back_to_a_default_message(): void
    {
        Http::fake(['*' => Http::response('Bad gateway', 502)]);

        $this->expectException(CloudflareKvException::class);
        $this->expectExceptionMessage('Failed to delete namespace: ns-1');

        CloudflareKvFacade::deleteNamespace('ns-1');
    }

    public function test_it_wraps_transport_errors(): void
    {
        Http::fake(fn () => throw new \RuntimeException('Could not resolve host'));

        try {
            CloudflareKvFacade::listNamespaces();
            $this->fail('Expected a CloudflareKvException.');
        } catch (CloudflareKvException $e) {
            $this->assertSame('Failed to list namespaces: Could not resolve host', $e->getMessage());
            $this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
        }
    }
}
