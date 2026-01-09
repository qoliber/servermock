<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Fault\Fault;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;

/**
 * Tests for fault injection functionality.
 */
class FaultInjectionTest extends TestCase
{
    private MockServer $server;

    private Client $client;

    protected function setUp(): void
    {
        $this->server = MockServer::start();
        $this->client = new Client([
            'base_uri' => $this->server->uri(),
            'http_errors' => false,
            'timeout' => 35,
        ]);
    }

    protected function tearDown(): void
    {
        $this->server->shutdown();
    }

    #[Test]
    public function faultClassCreatesCorrectTypes(): void
    {
        $serverError = Fault::randomServerError(0.5, 'Custom error');
        $this->assertEquals('random_server_error', $serverError->getType());
        $this->assertEquals(0.5, $serverError->getConfig()['probability']);
        $this->assertEquals('Custom error', $serverError->getConfig()['message']);

        $randomError = Fault::randomError(0.3, 503, 'Service unavailable');
        $this->assertEquals('random_error', $randomError->getType());
        $this->assertEquals(0.3, $randomError->getConfig()['probability']);
        $this->assertEquals(503, $randomError->getConfig()['status']);

        $randomDelay = Fault::randomDelay(100, 500);
        $this->assertEquals('random_delay', $randomDelay->getType());
        $this->assertEquals(100, $randomDelay->getConfig()['minMs']);
        $this->assertEquals(500, $randomDelay->getConfig()['maxMs']);

        $fixedDelay = Fault::fixedDelay(200);
        $this->assertEquals('fixed_delay', $fixedDelay->getType());
        $this->assertEquals(200, $fixedDelay->getConfig()['ms']);

        $connectionReset = Fault::connectionReset(0.1);
        $this->assertEquals('connection_reset', $connectionReset->getType());
        $this->assertEquals(0.1, $connectionReset->getConfig()['probability']);

        $emptyResponse = Fault::emptyResponse(0.2);
        $this->assertEquals('empty_response', $emptyResponse->getType());
        $this->assertEquals(0.2, $emptyResponse->getConfig()['probability']);

        $malformedJson = Fault::malformedJson(0.15);
        $this->assertEquals('malformed_json', $malformedJson->getType());
        $this->assertEquals(0.15, $malformedJson->getConfig()['probability']);

        $timeout = Fault::timeout(0.05, 5000);
        $this->assertEquals('timeout', $timeout->getType());
        $this->assertEquals(0.05, $timeout->getConfig()['probability']);
        $this->assertEquals(5000, $timeout->getConfig()['delayMs']);

        $corruptBody = Fault::corruptBody(0.1);
        $this->assertEquals('corrupt_body', $corruptBody->getType());
        $this->assertEquals(0.1, $corruptBody->getConfig()['probability']);
    }

    #[Test]
    public function faultToArrayReturnsCorrectStructure(): void
    {
        $fault = Fault::randomServerError(0.5, 'Test error');
        $array = $fault->toArray();

        $this->assertArrayHasKey('type', $array);
        $this->assertArrayHasKey('config', $array);
        $this->assertEquals('random_server_error', $array['type']);
        $this->assertEquals(0.5, $array['config']['probability']);
        $this->assertEquals('Test error', $array['config']['message']);
    }

    #[Test]
    public function chainedFaultsCreateCorrectStructure(): void
    {
        $chained = Fault::chain(
            Fault::randomDelay(50, 100),
            Fault::randomServerError(0.1)
        );

        $this->assertEquals('chain', $chained->getType());
        $this->assertCount(2, $chained->getConfig()['faults']);

        $faults = $chained->getConfig()['faults'];
        $this->assertEquals('random_delay', $faults[0]['type']);
        $this->assertEquals('random_server_error', $faults[1]['type']);
    }

    #[Test]
    public function mockWithFaultSetsUpCorrectly(): void
    {
        $mock = Mock::get('/api/flaky')
            ->withFault(Fault::randomServerError(0.5))
            ->respondJson(['data' => 'ok']);

        $stub = $mock->build();
        $fault = $stub->getFault();

        $this->assertNotNull($fault);
        $this->assertEquals('random_server_error', $fault->getType());
    }

    #[Test]
    public function fixedDelayAddsDelayToResponse(): void
    {
        Mock::get('/api/slow')
            ->withFault(Fault::fixedDelay(150))
            ->respondJson(['data' => 'slow'])
            ->mount($this->server);

        $start = microtime(true);
        $response = $this->client->get('/api/slow');
        $elapsed = (microtime(true) - $start) * 1000;

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertGreaterThan(140, $elapsed, 'Fixed delay should add at least 140ms');
    }

    #[Test]
    public function randomDelayAddsVariableDelay(): void
    {
        Mock::get('/api/variable')
            ->withFault(Fault::randomDelay(100, 200))
            ->respondJson(['data' => 'variable'])
            ->mount($this->server);

        $start = microtime(true);
        $response = $this->client->get('/api/variable');
        $elapsed = (microtime(true) - $start) * 1000;

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertGreaterThan(90, $elapsed, 'Random delay should add at least 90ms');
    }

    #[Test]
    public function guaranteedServerErrorReturns500(): void
    {
        // 100% probability to guarantee the fault triggers
        Mock::get('/api/error')
            ->withFault(Fault::randomServerError(1.0, 'Guaranteed error'))
            ->respondJson(['data' => 'never returned'])
            ->mount($this->server);

        $response = $this->client->get('/api/error');
        $this->assertEquals(500, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals('Guaranteed error', $body['error']);
    }

    #[Test]
    public function guaranteedConnectionResetReturns502(): void
    {
        // 100% probability
        Mock::get('/api/reset')
            ->withFault(Fault::connectionReset(1.0))
            ->respondJson(['data' => 'never returned'])
            ->mount($this->server);

        $response = $this->client->get('/api/reset');
        $this->assertEquals(502, $response->getStatusCode());
    }

    #[Test]
    public function guaranteedEmptyResponseReturnsEmptyBody(): void
    {
        // 100% probability
        Mock::get('/api/empty')
            ->withFault(Fault::emptyResponse(1.0))
            ->respondJson(['data' => 'never returned'])
            ->mount($this->server);

        $response = $this->client->get('/api/empty');
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('', (string) $response->getBody());
    }

    #[Test]
    public function guaranteedMalformedJsonReturnsBadJson(): void
    {
        // 100% probability
        Mock::get('/api/malformed')
            ->withFault(Fault::malformedJson(1.0))
            ->respondJson(['data' => 'valid json'])
            ->mount($this->server);

        $response = $this->client->get('/api/malformed');
        $this->assertEquals(200, $response->getStatusCode());

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);
        $this->assertNull($decoded, 'Body should not be valid JSON');
    }

    #[Test]
    public function zeroProbabiiltyNeverTriggersFault(): void
    {
        // 0% probability - fault should never trigger
        Mock::get('/api/stable')
            ->withFault(Fault::randomServerError(0.0))
            ->respondJson(['data' => 'always returned'])
            ->mount($this->server);

        // Make multiple requests to be sure
        for ($i = 0; $i < 5; $i++) {
            $response = $this->client->get('/api/stable');
            $this->assertEquals(200, $response->getStatusCode());
            $body = json_decode((string) $response->getBody(), true);
            $this->assertEquals(['data' => 'always returned'], $body);
        }
    }

    #[Test]
    public function faultWithRegularDelayCombines(): void
    {
        Mock::get('/api/combined')
            ->withDelay(50)
            ->withFault(Fault::fixedDelay(100))
            ->respondJson(['data' => 'combined'])
            ->mount($this->server);

        $start = microtime(true);
        $response = $this->client->get('/api/combined');
        $elapsed = (microtime(true) - $start) * 1000;

        $this->assertEquals(200, $response->getStatusCode());
        // Both delays should add up: 50 + 100 = 150ms minimum
        $this->assertGreaterThan(140, $elapsed, 'Combined delays should add up');
    }
}
