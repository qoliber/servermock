<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\TemplatedResponse;

class NewFeaturesTest extends TestCase
{
    private MockServer $server;

    private Client $client;

    protected function setUp(): void
    {
        $this->server = MockServer::start();
        $this->client = new Client([
            'base_uri' => $this->server->uri(),
            'http_errors' => false,
        ]);
    }

    protected function tearDown(): void
    {
        $this->server->shutdown();
    }

    #[Test]
    public function templatedResponseWithRequestPath(): void
    {
        Mock::get('/api/echo')
            ->respondJsonTemplate('{"path": "{{request.path}}", "method": "{{request.method}}"}')
            ->mount($this->server);

        $response = $this->client->get('/api/echo');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('/api/echo', $data['path']);
        $this->assertEquals('GET', $data['method']);
    }

    #[Test]
    public function templatedResponseWithQueryParams(): void
    {
        Mock::get('/api/search')
            ->respondJsonTemplate('{"query": "{{request.query.q}}", "page": "{{request.query.page}}"}')
            ->mount($this->server);

        $response = $this->client->get('/api/search?q=test&page=5');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('test', $data['query']);
        $this->assertEquals('5', $data['page']);
    }

    #[Test]
    public function templatedResponseWithJsonBody(): void
    {
        Mock::post('/api/users')
            ->respondJsonTemplate('{"created": true, "name": "{{request.jsonBody.name}}", "email": "{{request.jsonBody.email}}"}')
            ->mount($this->server);

        $response = $this->client->post('/api/users', [
            'json' => ['name' => 'John', 'email' => 'john@example.com'],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertTrue($data['created']);
        $this->assertEquals('John', $data['name']);
        $this->assertEquals('john@example.com', $data['email']);
    }

    #[Test]
    public function templatedResponseWithUuid(): void
    {
        Mock::post('/api/resources')
            ->respondJsonTemplate('{"id": "{{uuid}}"}')
            ->mount($this->server);

        $response = $this->client->post('/api/resources');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $data['id']
        );
    }

    #[Test]
    public function templatedResponseWithTimestamp(): void
    {
        Mock::get('/api/time')
            ->respondJsonTemplate('{"timestamp": "{{now}}"}')
            ->mount($this->server);

        $response = $this->client->get('/api/time');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertIsNumeric($data['timestamp']);
        $this->assertGreaterThan(0, (int) $data['timestamp']);
    }

    #[Test]
    public function templatedResponseWithHeaders(): void
    {
        Mock::get('/api/header-echo')
            ->respondJsonTemplate('{"authHeader": "{{request.header.Authorization}}"}')
            ->mount($this->server);

        $response = $this->client->get('/api/header-echo', [
            'headers' => ['Authorization' => 'Bearer secret-token'],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('Bearer secret-token', $data['authHeader']);
    }

    #[Test]
    public function graphqlQueryMatching(): void
    {
        Mock::graphql()
            ->withQuery()
            ->withOperationName('GetUser')
            ->respondGraphQL(['user' => ['id' => '1', 'name' => 'Test']])
            ->mount($this->server);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'GetUser',
                'query' => 'query GetUser { user { id name } }',
                'variables' => [],
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(['id' => '1', 'name' => 'Test'], $data['data']['user']);
    }

    #[Test]
    public function graphqlMutationMatching(): void
    {
        Mock::graphql()
            ->withMutation()
            ->withOperationName('CreateUser')
            ->respondGraphQL(['createUser' => ['id' => '123']])
            ->mount($this->server);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'CreateUser',
                'query' => 'mutation CreateUser($name: String!) { createUser(name: $name) { id } }',
                'variables' => ['name' => 'New User'],
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(['id' => '123'], $data['data']['createUser']);
    }

    #[Test]
    public function graphqlVariableMatching(): void
    {
        Mock::graphql()
            ->withVariable('userId', '999')
            ->respondGraphQL(['user' => ['id' => '999', 'name' => 'Specific User']])
            ->mount($this->server);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => 'query { user(id: $userId) { id name } }',
                'variables' => ['userId' => '999'],
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('999', $data['data']['user']['id']);
    }

    #[Test]
    public function graphqlQueryContainsMatching(): void
    {
        Mock::graphql()
            ->withQueryContaining('products')
            ->respondGraphQL(['products' => [['sku' => 'ABC123']]])
            ->mount($this->server);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => 'query { products(filter: {}) { sku } }',
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('ABC123', $data['data']['products'][0]['sku']);
    }

    #[Test]
    public function graphqlErrorResponse(): void
    {
        Mock::graphql()
            ->withOperationName('FailingOp')
            ->respondGraphQLError('Something went wrong', 'INTERNAL_ERROR')
            ->mount($this->server);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'FailingOp',
                'query' => 'query FailingOp { fail }',
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        $this->assertNull($data['data']);
        $this->assertEquals('Something went wrong', $data['errors'][0]['message']);
        $this->assertEquals('INTERNAL_ERROR', $data['errors'][0]['extensions']['code']);
    }

    #[Test]
    public function templatedResponseClass(): void
    {
        $template = TemplatedResponse::json('{"echo": "{{request.path}}"}', 201);

        Mock::post('/api/test')
            ->respondWithTemplate($template)
            ->mount($this->server);

        $response = $this->client->post('/api/test');

        $this->assertEquals(201, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertEquals('/api/test', $data['echo']);
    }

    #[Test]
    public function nestedJsonBodyInTemplate(): void
    {
        Mock::post('/api/nested')
            ->respondJsonTemplate('{"value": "{{request.jsonBody.data.nested.value}}"}')
            ->mount($this->server);

        $response = $this->client->post('/api/nested', [
            'json' => [
                'data' => [
                    'nested' => [
                        'value' => 'deep-value',
                    ],
                ],
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);
        $this->assertEquals('deep-value', $data['value']);
    }
}
