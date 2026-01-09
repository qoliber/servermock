<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Matcher\BodyMatcher;
use Qoliber\ServerMock\Matcher\PathMatcher;
use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;
use Qoliber\ServerMock\ResponseSequence;

class AdvancedFeaturesTest extends TestCase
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

    public function testBodyMatcherExact(): void
    {
        Mock::post('/echo')
            ->withBody('hello world')
            ->respondOk('matched')
            ->mount($this->server);

        $matched = $this->client->post('/echo', ['body' => 'hello world']);
        $notMatched = $this->client->post('/echo', ['body' => 'other']);

        $this->assertSame(200, $matched->getStatusCode());
        $this->assertSame(404, $notMatched->getStatusCode());
    }

    public function testBodyMatcherContains(): void
    {
        Mock::post('/search')
            ->withBodyContaining('important')
            ->respondOk('found')
            ->mount($this->server);

        $matched = $this->client->post('/search', ['body' => 'this is important data']);
        $notMatched = $this->client->post('/search', ['body' => 'nothing here']);

        $this->assertSame(200, $matched->getStatusCode());
        $this->assertSame(404, $notMatched->getStatusCode());
    }

    public function testBodyMatcherRegex(): void
    {
        Mock::post('/validate')
            ->withBodyMatching('/^order-\d{4}$/')
            ->respondOk('valid')
            ->mount($this->server);

        $matched = $this->client->post('/validate', ['body' => 'order-1234']);
        $notMatched = $this->client->post('/validate', ['body' => 'order-abc']);

        $this->assertSame(200, $matched->getStatusCode());
        $this->assertSame(404, $notMatched->getStatusCode());
    }

    public function testBodyMatcherJson(): void
    {
        Mock::post('/api/order')
            ->withJsonBody(['type' => 'premium'])
            ->respondJson(['status' => 'accepted'])
            ->mount($this->server);

        $matched = $this->client->post('/api/order', [
            'json' => ['type' => 'premium', 'quantity' => 5],
        ]);

        $notMatched = $this->client->post('/api/order', [
            'json' => ['type' => 'basic'],
        ]);

        $this->assertSame(200, $matched->getStatusCode());
        $this->assertSame(404, $notMatched->getStatusCode());
    }

    public function testBodyMatcherJsonPath(): void
    {
        Mock::post('/webhook')
            ->withJsonPath('event.type', 'payment.success')
            ->respondOk('handled')
            ->mount($this->server);

        $matched = $this->client->post('/webhook', [
            'json' => ['event' => ['type' => 'payment.success', 'id' => '123']],
        ]);

        $notMatched = $this->client->post('/webhook', [
            'json' => ['event' => ['type' => 'payment.failed']],
        ]);

        $this->assertSame(200, $matched->getStatusCode());
        $this->assertSame(404, $notMatched->getStatusCode());
    }

    public function testPathMatcherRegex(): void
    {
        Mock::getMatching('#^/users/\d+$#')
            ->respondJson(['found' => true])
            ->mount($this->server);

        $matched = $this->client->get('/users/123');
        $notMatched = $this->client->get('/users/abc');

        $this->assertSame(200, $matched->getStatusCode());
        $this->assertSame(404, $notMatched->getStatusCode());
    }

    public function testResponseSequence(): void
    {
        $sequence = ResponseSequence::create()
            ->thenJson(['attempt' => 1, 'status' => 'pending'])
            ->thenJson(['attempt' => 2, 'status' => 'processing'])
            ->thenJson(['attempt' => 3, 'status' => 'complete']);

        Mock::get('/status')
            ->respondWithSequence($sequence)
            ->mount($this->server);

        $resp1 = $this->client->get('/status');
        $resp2 = $this->client->get('/status');
        $resp3 = $this->client->get('/status');
        $resp4 = $this->client->get('/status');

        $data1 = json_decode((string) $resp1->getBody(), true);
        $data2 = json_decode((string) $resp2->getBody(), true);
        $data3 = json_decode((string) $resp3->getBody(), true);
        $data4 = json_decode((string) $resp4->getBody(), true);

        $this->assertSame('pending', $data1['status']);
        $this->assertSame('processing', $data2['status']);
        $this->assertSame('complete', $data3['status']);
        $this->assertSame('complete', $data4['status']);
    }

    public function testResponseSequenceRepeat(): void
    {
        $sequence = ResponseSequence::create()
            ->thenJson(['cycle' => 1])
            ->thenJson(['cycle' => 2])
            ->repeat();

        Mock::get('/cycle')
            ->respondWithSequence($sequence)
            ->mount($this->server);

        $resp1 = $this->client->get('/cycle');
        $resp2 = $this->client->get('/cycle');
        $resp3 = $this->client->get('/cycle');
        $resp4 = $this->client->get('/cycle');

        $data1 = json_decode((string) $resp1->getBody(), true);
        $data2 = json_decode((string) $resp2->getBody(), true);
        $data3 = json_decode((string) $resp3->getBody(), true);
        $data4 = json_decode((string) $resp4->getBody(), true);

        $this->assertSame(1, $data1['cycle']);
        $this->assertSame(2, $data2['cycle']);
        $this->assertSame(1, $data3['cycle']);
        $this->assertSame(2, $data4['cycle']);
    }

    public function testDelaySimulation(): void
    {
        Mock::get('/slow')
            ->respondOk('delayed')
            ->withDelay(100)
            ->mount($this->server);

        $start = microtime(true);
        $response = $this->client->get('/slow');
        $elapsed = (microtime(true) - $start) * 1000;

        $this->assertSame(200, $response->getStatusCode());
        $this->assertGreaterThan(90, $elapsed);
    }

    public function testVerificationApi(): void
    {
        $stub = Mock::get('/tracked-endpoint')
            ->respondOk()
            ->mount($this->server);

        // Assert not called initially (would throw if called)
        $exceptionThrown = false;
        try {
            $this->server->assertCalled($stub);
        } catch (\RuntimeException) {
            $exceptionThrown = true;
        }
        $this->assertTrue($exceptionThrown, 'assertCalled should throw when stub not called');

        $this->client->get('/tracked-endpoint');

        // Now it should not throw
        $this->server->assertCalled($stub);
        $this->assertTrue(true); // Explicit assertion

        $this->client->get('/tracked-endpoint');
        $this->server->verify($stub, 2);
        $this->assertTrue(true); // Explicit assertion
    }

    public function testVerificationFailsWhenExpectationNotMet(): void
    {
        $stub = Mock::get('/verify-test')
            ->respondOk()
            ->mount($this->server);

        $this->client->get('/verify-test');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Expected stub to be called 5 times, but was called 1 times');

        $this->server->verify($stub, 5);
    }
}
