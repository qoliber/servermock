<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;

class MockServerTest extends TestCase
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

    public function testServerStartsOnRandomPort(): void
    {
        $this->assertNotNull($this->server);
        $this->assertGreaterThan(0, $this->server->getPort());
        $this->assertSame('127.0.0.1', $this->server->getHost());
    }

    public function testSimpleGetRequest(): void
    {
        Mock::get('/hello')
            ->respondOk('Hello, World!')
            ->mount($this->server);

        $response = $this->client->get('/hello');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Hello, World!', (string) $response->getBody());
    }

    public function testJsonResponse(): void
    {
        Mock::get('/api/user')
            ->respondJson(['id' => 1, 'name' => 'John Doe'])
            ->mount($this->server);

        $response = $this->client->get('/api/user');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame(1, $data['id']);
        $this->assertSame('John Doe', $data['name']);
    }

    public function testPostRequest(): void
    {
        Mock::post('/api/users')
            ->respondJson(['id' => 42, 'created' => true], 201)
            ->mount($this->server);

        $response = $this->client->post('/api/users', [
            'json' => ['name' => 'Jane Doe'],
        ]);

        $this->assertSame(201, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame(42, $data['id']);
        $this->assertTrue($data['created']);
    }

    public function testNotFoundWhenNoStubMatches(): void
    {
        $response = $this->client->get('/nonexistent');

        $this->assertSame(404, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('No stub matched', $data['error']);
    }

    public function testCustomHeaders(): void
    {
        Mock::get('/api/data')
            ->respondWith(
                Response::json(['data' => 'test'])
                    ->withHeader('X-Custom-Header', 'custom-value')
                    ->withHeader('Cache-Control', 'no-cache')
            )
            ->mount($this->server);

        $response = $this->client->get('/api/data');

        $this->assertSame('custom-value', $response->getHeaderLine('X-Custom-Header'));
        $this->assertSame('no-cache', $response->getHeaderLine('Cache-Control'));
    }

    public function testMultipleStubs(): void
    {
        Mock::get('/users/1')
            ->respondJson(['id' => 1, 'name' => 'User One'])
            ->mount($this->server);

        Mock::get('/users/2')
            ->respondJson(['id' => 2, 'name' => 'User Two'])
            ->mount($this->server);

        $response1 = $this->client->get('/users/1');
        $response2 = $this->client->get('/users/2');

        $data1 = json_decode((string) $response1->getBody(), true);
        $data2 = json_decode((string) $response2->getBody(), true);

        $this->assertSame('User One', $data1['name']);
        $this->assertSame('User Two', $data2['name']);
    }

    public function testStubPriority(): void
    {
        Mock::get('/api/resource')
            ->respondJson(['source' => 'low-priority'])
            ->withPriority(1)
            ->mount($this->server);

        Mock::get('/api/resource')
            ->respondJson(['source' => 'high-priority'])
            ->withPriority(10)
            ->mount($this->server);

        $response = $this->client->get('/api/resource');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertSame('high-priority', $data['source']);
    }

    public function testRequestRecording(): void
    {
        Mock::get('/api/track')
            ->respondOk()
            ->mount($this->server);

        $this->client->get('/api/track');
        $this->client->get('/api/track');

        $this->assertSame(2, $this->server->getRequestCount());

        $requests = $this->server->getRecordedRequests();
        $this->assertSame('GET', $requests[0]['method']);
        $this->assertSame('/api/track', $requests[0]['path']);
    }

    public function testReset(): void
    {
        Mock::get('/temporary')
            ->respondOk()
            ->mount($this->server);

        $response = $this->client->get('/temporary');
        $this->assertSame(200, $response->getStatusCode());

        $this->server->reset();

        $response = $this->client->get('/temporary');
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testDifferentHttpMethods(): void
    {
        Mock::put('/api/resource')
            ->respondJson(['method' => 'PUT'])
            ->mount($this->server);

        Mock::patch('/api/resource')
            ->respondJson(['method' => 'PATCH'])
            ->mount($this->server);

        Mock::delete('/api/resource')
            ->respondJson(['method' => 'DELETE'])
            ->mount($this->server);

        $putResponse = $this->client->put('/api/resource');
        $patchResponse = $this->client->patch('/api/resource');
        $deleteResponse = $this->client->delete('/api/resource');

        $this->assertSame('PUT', json_decode((string) $putResponse->getBody(), true)['method']);
        $this->assertSame('PATCH', json_decode((string) $patchResponse->getBody(), true)['method']);
        $this->assertSame('DELETE', json_decode((string) $deleteResponse->getBody(), true)['method']);
    }

    public function testErrorResponses(): void
    {
        Mock::get('/bad-request')
            ->respondWith(Response::create(400)->withBody('Bad Request'))
            ->mount($this->server);

        Mock::get('/server-error')
            ->respondServerError()
            ->mount($this->server);

        $badRequest = $this->client->get('/bad-request');
        $serverError = $this->client->get('/server-error');

        $this->assertSame(400, $badRequest->getStatusCode());
        $this->assertSame(500, $serverError->getStatusCode());
    }
}
