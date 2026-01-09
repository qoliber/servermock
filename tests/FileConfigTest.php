<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\MockServer;

/**
 * Tests for loading configuration from various file formats.
 */
class FileConfigTest extends TestCase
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
    public function loadFromJsonFileWithAllFields(): void
    {
        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.json';
        $config = [
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/json-test',
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"format": "json"}',
                    ],
                ],
            ],
        ];
        file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT));

        try {
            $this->server->loadFromJson($configFile);

            $response = $this->client->get('/api/json-test');
            $this->assertEquals(200, $response->getStatusCode());
            $this->assertStringContainsString('application/json', $response->getHeaderLine('Content-Type'));
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals(['format' => 'json'], $data);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromPhpFileWithDynamicContent(): void
    {
        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.php';
        $year = date('Y');
        $phpCode = <<<PHP
<?php
return [
    'stubs' => [
        [
            'method' => 'GET',
            'path' => '/api/php-test',
            'response' => [
                'status' => 200,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => '{"format": "php", "year": "{$year}"}',
            ],
        ],
    ],
];
PHP;
        file_put_contents($configFile, $phpCode);

        try {
            $this->server->loadFromPhp($configFile);

            $response = $this->client->get('/api/php-test');
            $this->assertEquals(200, $response->getStatusCode());
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals('php', $data['format']);
            $this->assertEquals($year, $data['year']);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromYamlFileRequiresDependency(): void
    {
        if (!class_exists(\Symfony\Component\Yaml\Yaml::class)) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('symfony/yaml');
            $this->server->loadFromYaml('/nonexistent.yaml');
            return;
        }

        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.yaml';
        $yamlContent = <<<YAML
stubs:
  - method: GET
    path: /api/yaml-test
    response:
      status: 200
      headers:
        Content-Type: application/json
      body: '{"format": "yaml"}'
YAML;
        file_put_contents($configFile, $yamlContent);

        try {
            $this->server->loadFromYaml($configFile);

            $response = $this->client->get('/api/yaml-test');
            $this->assertEquals(200, $response->getStatusCode());
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals(['format' => 'yaml'], $data);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromTomlFileRequiresDependency(): void
    {
        if (!class_exists(\Yosymfony\Toml\Toml::class)) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('yosymfony/toml');
            $this->server->loadFromToml('/nonexistent.toml');
            return;
        }

        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.toml';
        $tomlContent = <<<TOML
[[stubs]]
method = "GET"
path = "/api/toml-test"

[stubs.response]
status = 200
body = '{"format": "toml"}'

[stubs.response.headers]
Content-Type = "application/json"
TOML;
        file_put_contents($configFile, $tomlContent);

        try {
            $this->server->loadFromToml($configFile);

            $response = $this->client->get('/api/toml-test');
            $this->assertEquals(200, $response->getStatusCode());
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals(['format' => 'toml'], $data);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromFileAutoDetectsJson(): void
    {
        $configFile = sys_get_temp_dir() . '/servermock_auto_' . uniqid() . '.json';
        file_put_contents($configFile, json_encode([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/auto-json',
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"auto": "json"}',
                    ],
                ],
            ],
        ]));

        try {
            $this->server->loadFromFile($configFile);

            $response = $this->client->get('/api/auto-json');
            $this->assertEquals(200, $response->getStatusCode());
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals(['auto' => 'json'], $data);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromFileAutoDetectsPhp(): void
    {
        $configFile = sys_get_temp_dir() . '/servermock_auto_' . uniqid() . '.php';
        file_put_contents($configFile, '<?php return [
            "stubs" => [
                [
                    "method" => "GET",
                    "path" => "/api/auto-php",
                    "response" => [
                        "status" => 200,
                        "headers" => ["Content-Type" => "application/json"],
                        "body" => \'{"auto": "php"}\',
                    ],
                ],
            ],
        ];');

        try {
            $this->server->loadFromFile($configFile);

            $response = $this->client->get('/api/auto-php');
            $this->assertEquals(200, $response->getStatusCode());
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals(['auto' => 'php'], $data);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromFileThrowsForUnsupportedFormat(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unsupported configuration file format');

        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.xyz';
        file_put_contents($configFile, 'test');

        try {
            $this->server->loadFromFile($configFile);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromFileThrowsForMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Configuration file not found');

        $this->server->loadFromFile('/nonexistent/path/config.json');
    }

    #[Test]
    public function loadFromJsonThrowsForInvalidJson(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid JSON');

        $configFile = sys_get_temp_dir() . '/servermock_invalid_' . uniqid() . '.json';
        file_put_contents($configFile, 'not valid json {{{');

        try {
            $this->server->loadFromJson($configFile);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromArrayWithMultipleStubs(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/users',
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"users": []}',
                    ],
                ],
                [
                    'method' => 'POST',
                    'path' => '/api/users',
                    'response' => [
                        'status' => 201,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"id": 1, "name": "Test"}',
                    ],
                ],
                [
                    'method' => 'DELETE',
                    'path' => '/api/users/1',
                    'response' => [
                        'status' => 204,
                        'body' => '',
                    ],
                ],
            ],
        ]);

        $getResponse = $this->client->get('/api/users');
        $this->assertEquals(200, $getResponse->getStatusCode());
        $this->assertEquals(['users' => []], json_decode((string) $getResponse->getBody(), true));

        $postResponse = $this->client->post('/api/users');
        $this->assertEquals(201, $postResponse->getStatusCode());
        $this->assertEquals(['id' => 1, 'name' => 'Test'], json_decode((string) $postResponse->getBody(), true));

        $deleteResponse = $this->client->delete('/api/users/1');
        $this->assertEquals(204, $deleteResponse->getStatusCode());
    }

    #[Test]
    public function loadFromArrayWithPathRegex(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'pathRegex' => '#^/api/items/\d+$#',
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"matched": true}',
                    ],
                ],
            ],
        ]);

        $response1 = $this->client->get('/api/items/123');
        $this->assertEquals(200, $response1->getStatusCode());
        $this->assertEquals(['matched' => true], json_decode((string) $response1->getBody(), true));

        $response2 = $this->client->get('/api/items/999');
        $this->assertEquals(200, $response2->getStatusCode());
        $this->assertEquals(['matched' => true], json_decode((string) $response2->getBody(), true));

        // Non-matching path
        $response3 = $this->client->get('/api/items/abc');
        $this->assertEquals(404, $response3->getStatusCode());
    }

    #[Test]
    public function loadFromArrayWithQueryParams(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/search',
                    'queryParams' => [
                        'q' => 'test',
                    ],
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"results": ["test1", "test2"]}',
                    ],
                ],
            ],
        ]);

        $response = $this->client->get('/api/search?q=test');
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(['results' => ['test1', 'test2']], json_decode((string) $response->getBody(), true));
    }

    #[Test]
    public function loadFromArrayWithBodyMatching(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'POST',
                    'path' => '/api/webhook',
                    'body' => [
                        'type' => 'json',
                        'value' => ['event' => 'user.created'],
                    ],
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"received": true}',
                    ],
                ],
            ],
        ]);

        $response = $this->client->post('/api/webhook', [
            'json' => ['event' => 'user.created', 'data' => ['id' => 1]],
        ]);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(['received' => true], json_decode((string) $response->getBody(), true));
    }

    #[Test]
    public function loadFromArrayWithDelayAndPriority(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/delayed',
                    'delay' => 100,
                    'priority' => 5,
                    'response' => [
                        'status' => 200,
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => '{"delayed": true}',
                    ],
                ],
            ],
        ]);

        $start = microtime(true);
        $response = $this->client->get('/api/delayed');
        $elapsed = (microtime(true) - $start) * 1000;

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(['delayed' => true], json_decode((string) $response->getBody(), true));
        $this->assertGreaterThan(90, $elapsed, 'Response should be delayed by at least 90ms');
    }
}
