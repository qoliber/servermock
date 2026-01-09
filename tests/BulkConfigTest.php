<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Scenario;

class BulkConfigTest extends TestCase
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
    public function bulkConfigureMultipleStubs(): void
    {
        $this->server->configure([
            Mock::get('/api/users')->respondJson(['users' => []]),
            Mock::get('/api/products')->respondJson(['products' => ['SKU001']]),
            Mock::post('/api/orders')->respondJson(['orderId' => '12345'], 201),
        ]);

        $usersResponse = $this->client->get('/api/users');
        $this->assertEquals(200, $usersResponse->getStatusCode());
        $this->assertEquals(['users' => []], json_decode((string) $usersResponse->getBody(), true));

        $productsResponse = $this->client->get('/api/products');
        $this->assertEquals(200, $productsResponse->getStatusCode());
        $this->assertEquals(['products' => ['SKU001']], json_decode((string) $productsResponse->getBody(), true));

        $orderResponse = $this->client->post('/api/orders', ['json' => ['item' => 'SKU001']]);
        $this->assertEquals(201, $orderResponse->getStatusCode());
        $this->assertEquals(['orderId' => '12345'], json_decode((string) $orderResponse->getBody(), true));
    }

    #[Test]
    public function scenarioAppliesMultipleStubs(): void
    {
        $checkoutScenario = Scenario::create('checkout')
            ->stub(Mock::get('/api/cart')->respondJson(['items' => [], 'total' => 0]))
            ->stub(Mock::post('/api/cart/add')->respondJson(['success' => true]))
            ->stub(Mock::post('/api/checkout')->respondJson(['orderId' => 'ORD-001']));

        $this->server->applyScenario($checkoutScenario);

        $cartResponse = $this->client->get('/api/cart');
        $this->assertEquals(['items' => [], 'total' => 0], json_decode((string) $cartResponse->getBody(), true));

        $addResponse = $this->client->post('/api/cart/add');
        $this->assertEquals(['success' => true], json_decode((string) $addResponse->getBody(), true));

        $checkoutResponse = $this->client->post('/api/checkout');
        $this->assertEquals(['orderId' => 'ORD-001'], json_decode((string) $checkoutResponse->getBody(), true));
    }

    #[Test]
    public function scenarioWithFluentApi(): void
    {
        $scenario = Scenario::create('user-flow');
        $scenario->get('/api/user/profile')->respondJson(['name' => 'John']);
        $scenario->post('/api/user/update')->respondJson(['updated' => true]);

        $scenario->applyTo($this->server);

        $profileResponse = $this->client->get('/api/user/profile');
        $this->assertEquals(['name' => 'John'], json_decode((string) $profileResponse->getBody(), true));

        $updateResponse = $this->client->post('/api/user/update');
        $this->assertEquals(['updated' => true], json_decode((string) $updateResponse->getBody(), true));
    }

    #[Test]
    public function loadFromArray(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/config',
                    'response' => [
                        'status' => 200,
                        'body' => '{"setting": "value"}',
                    ],
                ],
                [
                    'method' => 'POST',
                    'path' => '/api/submit',
                    'response' => [
                        'status' => 201,
                        'body' => '{"id": 1}',
                    ],
                ],
            ],
        ]);

        $configResponse = $this->client->get('/api/config');
        $this->assertEquals(200, $configResponse->getStatusCode());
        $this->assertEquals(['setting' => 'value'], json_decode((string) $configResponse->getBody(), true));

        $submitResponse = $this->client->post('/api/submit');
        $this->assertEquals(201, $submitResponse->getStatusCode());
        $this->assertEquals(['id' => 1], json_decode((string) $submitResponse->getBody(), true));
    }

    #[Test]
    public function loadFromJsonFile(): void
    {
        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.json';
        file_put_contents($configFile, json_encode([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/from-file',
                    'response' => [
                        'status' => 200,
                        'body' => '{"source": "json-file"}',
                    ],
                ],
            ],
        ]));

        try {
            $this->server->loadFromJson($configFile);

            $response = $this->client->get('/api/from-file');
            $this->assertEquals(['source' => 'json-file'], json_decode((string) $response->getBody(), true));
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadFromPhpFile(): void
    {
        $configFile = sys_get_temp_dir() . '/servermock_test_' . uniqid() . '.php';
        file_put_contents($configFile, '<?php return [
            "stubs" => [
                [
                    "method" => "GET",
                    "path" => "/api/from-php",
                    "response" => [
                        "status" => 200,
                        "body" => json_encode(["source" => "php-file", "dynamic" => date("Y")]),
                    ],
                ],
            ],
        ];');

        try {
            $this->server->loadFromPhp($configFile);

            $response = $this->client->get('/api/from-php');
            $data = json_decode((string) $response->getBody(), true);
            $this->assertEquals('php-file', $data['source']);
            $this->assertEquals(date('Y'), $data['dynamic']);
        } finally {
            unlink($configFile);
        }
    }

    #[Test]
    public function loadWithPathRegex(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'pathRegex' => '#^/api/users/\d+$#',
                    'response' => [
                        'body' => '{"id": "matched"}',
                    ],
                ],
            ],
        ]);

        $response = $this->client->get('/api/users/123');
        $this->assertEquals(['id' => 'matched'], json_decode((string) $response->getBody(), true));

        $response2 = $this->client->get('/api/users/456');
        $this->assertEquals(['id' => 'matched'], json_decode((string) $response2->getBody(), true));
    }

    #[Test]
    public function loadWithHeaderMatching(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/auth',
                    'headers' => [
                        'Authorization' => 'Bearer valid-token',
                    ],
                    'response' => [
                        'body' => '{"authenticated": true}',
                    ],
                ],
            ],
        ]);

        $response = $this->client->get('/api/auth', [
            'headers' => ['Authorization' => 'Bearer valid-token'],
        ]);
        $this->assertEquals(['authenticated' => true], json_decode((string) $response->getBody(), true));
    }

    #[Test]
    public function loadWithDelayAndPriority(): void
    {
        $this->server->loadFromArray([
            'stubs' => [
                [
                    'method' => 'GET',
                    'path' => '/api/slow',
                    'delay' => 100,
                    'priority' => 10,
                    'response' => [
                        'body' => '{"delayed": true}',
                    ],
                ],
            ],
        ]);

        $start = microtime(true);
        $response = $this->client->get('/api/slow');
        $elapsed = (microtime(true) - $start) * 1000;

        $this->assertEquals(['delayed' => true], json_decode((string) $response->getBody(), true));
        $this->assertGreaterThan(90, $elapsed);
    }

    #[Test]
    public function complexPaymentScenario(): void
    {
        $paymentScenario = Scenario::create('payment-flow')
            ->stub(Mock::post('/api/payment/init')->respondJson([
                'paymentId' => 'PAY-001',
                'redirectUrl' => 'https://payment.example.com/pay',
            ]))
            ->stub(Mock::get('/api/payment/PAY-001/status')->respondJson([
                'status' => 'pending',
            ]))
            ->stub(Mock::post('/api/payment/PAY-001/confirm')->respondJson([
                'status' => 'completed',
                'transactionId' => 'TXN-12345',
            ]));

        $this->server->applyScenario($paymentScenario);

        $initResponse = $this->client->post('/api/payment/init');
        $initData = json_decode((string) $initResponse->getBody(), true);
        $this->assertEquals('PAY-001', $initData['paymentId']);

        $statusResponse = $this->client->get('/api/payment/PAY-001/status');
        $statusData = json_decode((string) $statusResponse->getBody(), true);
        $this->assertEquals('pending', $statusData['status']);

        $confirmResponse = $this->client->post('/api/payment/PAY-001/confirm');
        $confirmData = json_decode((string) $confirmResponse->getBody(), true);
        $this->assertEquals('completed', $confirmData['status']);
        $this->assertEquals('TXN-12345', $confirmData['transactionId']);
    }
}
