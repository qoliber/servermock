<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Matcher\HeaderMatcher;
use Qoliber\ServerMock\Matcher\MethodMatcher;
use Qoliber\ServerMock\Matcher\PathMatcher;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;

class MatcherTest extends TestCase
{
    private ?MockServer $server = null;

    private ?Client $client = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = MockServer::start();
        $this->client = new Client([
            'base_uri' => $this->server->uri(),
            'http_errors' => false,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            $this->server->shutdown();
        }

        parent::tearDown();
    }

    public function testPathMatcherStartsWith(): void
    {
        Mock::given(new MethodMatcher('GET'))
            ->and(PathMatcher::startsWith('/api/'))
            ->respondJson(['matched' => 'prefix'])
            ->mount($this->server);

        $response1 = $this->client->get('/api/users');
        $response2 = $this->client->get('/api/products/123');
        $response3 = $this->client->get('/other/path');

        $this->assertSame(200, $response1->getStatusCode());
        $this->assertSame(200, $response2->getStatusCode());
        $this->assertSame(404, $response3->getStatusCode());
    }

    public function testHeaderMatcherExists(): void
    {
        Mock::get('/secured')
            ->and(HeaderMatcher::exists('Authorization'))
            ->respondOk('Authorized')
            ->mount($this->server);

        $withHeader = $this->client->get('/secured', [
            'headers' => ['Authorization' => 'Bearer token123'],
        ]);

        $withoutHeader = $this->client->get('/secured');

        $this->assertSame(200, $withHeader->getStatusCode());
        $this->assertSame(404, $withoutHeader->getStatusCode());
    }

    public function testHeaderMatcherEquals(): void
    {
        Mock::get('/api-key')
            ->and(HeaderMatcher::equals('X-API-Key', 'secret-key'))
            ->respondOk('Valid key')
            ->mount($this->server);

        $validKey = $this->client->get('/api-key', [
            'headers' => ['X-API-Key' => 'secret-key'],
        ]);

        $invalidKey = $this->client->get('/api-key', [
            'headers' => ['X-API-Key' => 'wrong-key'],
        ]);

        $this->assertSame(200, $validKey->getStatusCode());
        $this->assertSame(404, $invalidKey->getStatusCode());
    }

    public function testWithHeaderShorthand(): void
    {
        Mock::get('/content-type-check')
            ->withHeader('Content-Type', 'application/json')
            ->respondOk('JSON accepted')
            ->mount($this->server);

        $jsonRequest = $this->client->get('/content-type-check', [
            'headers' => ['Content-Type' => 'application/json'],
        ]);

        $xmlRequest = $this->client->get('/content-type-check', [
            'headers' => ['Content-Type' => 'application/xml'],
        ]);

        $this->assertSame(200, $jsonRequest->getStatusCode());
        $this->assertSame(404, $xmlRequest->getStatusCode());
    }

    public function testQueryParamMatcher(): void
    {
        Mock::get('/search')
            ->withQueryParam('q', 'test')
            ->respondJson(['results' => ['item1', 'item2']])
            ->mount($this->server);

        $withParam = $this->client->get('/search?q=test');
        $wrongValue = $this->client->get('/search?q=other');
        $noParam = $this->client->get('/search');

        $this->assertSame(200, $withParam->getStatusCode());
        $this->assertSame(404, $wrongValue->getStatusCode());
        $this->assertSame(404, $noParam->getStatusCode());
    }

    public function testQueryParamExists(): void
    {
        Mock::get('/paginated')
            ->withQueryParam('page')
            ->respondJson(['page' => 'any'])
            ->mount($this->server);

        $withPage1 = $this->client->get('/paginated?page=1');
        $withPage5 = $this->client->get('/paginated?page=5');
        $noPage = $this->client->get('/paginated');

        $this->assertSame(200, $withPage1->getStatusCode());
        $this->assertSame(200, $withPage5->getStatusCode());
        $this->assertSame(404, $noPage->getStatusCode());
    }

    public function testCatchAllMock(): void
    {
        Mock::any()
            ->respondJson(['fallback' => true])
            ->withPriority(-100)
            ->mount($this->server);

        Mock::get('/specific')
            ->respondJson(['specific' => true])
            ->mount($this->server);

        $specific = $this->client->get('/specific');
        $fallback = $this->client->get('/anything-else');

        $specificData = json_decode((string) $specific->getBody(), true);
        $fallbackData = json_decode((string) $fallback->getBody(), true);

        $this->assertTrue($specificData['specific']);
        $this->assertTrue($fallbackData['fallback']);
    }
}
