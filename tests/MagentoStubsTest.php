<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Magento\MagentoStubs;
use Qoliber\ServerMock\MockServer;

class MagentoStubsTest extends TestCase
{
    private ?MockServer $server = null;

    private ?Client $client = null;

    private ?MagentoStubs $stubs = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = MockServer::start();
        $this->client = new Client([
            'base_uri' => $this->server->uri(),
            'http_errors' => false,
        ]);
        $this->stubs = new MagentoStubs($this->server);
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            $this->server->shutdown();
        }

        parent::tearDown();
    }

    public function testStripeChargeSuccess(): void
    {
        $this->stubs->stripe()->chargeSuccess('ch_test_456', 2500, 'eur');

        $response = $this->client->post('/v1/charges', [
            'json' => ['amount' => 2500, 'currency' => 'eur'],
        ]);

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('ch_test_456', $data['id']);
        $this->assertSame(2500, $data['amount']);
        $this->assertSame('succeeded', $data['status']);
    }

    public function testStripeChargeFailed(): void
    {
        $this->stubs->stripe()->chargeFailed('insufficient_funds', 'Insufficient funds');

        $response = $this->client->post('/v1/charges');

        $this->assertSame(402, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('insufficient_funds', $data['error']['code']);
    }

    public function testPayPalOAuthToken(): void
    {
        $this->stubs->paypal()->oauthToken('my_access_token');

        $response = $this->client->post('/v1/oauth2/token');

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('my_access_token', $data['access_token']);
    }

    public function testPayPalCreateOrder(): void
    {
        $this->stubs->paypal()->createOrder('ORDER-123', 'CREATED');

        $response = $this->client->post('/v2/checkout/orders', [
            'json' => ['intent' => 'CAPTURE'],
        ]);

        $this->assertSame(201, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('ORDER-123', $data['id']);
        $this->assertSame('CREATED', $data['status']);
    }

    public function testPayPalCaptureOrder(): void
    {
        $this->stubs->paypal()->captureOrder('ORDER-456', 'CAPTURE-789');

        $response = $this->client->post('/v2/checkout/orders/ORDER-456/capture');

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('COMPLETED', $data['status']);
    }

    public function testBraintreeClientToken(): void
    {
        $this->stubs->braintree()->clientToken('bt_client_token_123');

        $response = $this->client->post('/merchants/test_merchant/client_token');

        $this->assertSame(201, $response->getStatusCode());
        $this->assertStringContainsString('bt_client_token_123', (string) $response->getBody());
    }

    public function testUpsRateResponse(): void
    {
        $this->stubs->ups()->rateResponse([
            ['service' => 'Ground', 'price' => '10.00', 'currency' => 'USD'],
            ['service' => 'Next Day Air', 'price' => '50.00', 'currency' => 'USD'],
        ]);

        $response = $this->client->post('/api/rating/v1/Rate', [
            'json' => ['RateRequest' => []],
        ]);

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('1', $data['RateResponse']['Response']['ResponseStatus']['Code']);
        $this->assertCount(2, $data['RateResponse']['RatedShipment']);
    }

    public function testUpsAuthToken(): void
    {
        $this->stubs->ups()->authToken('ups_token_xyz');

        $response = $this->client->post('/security/v1/oauth/token');

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('ups_token_xyz', $data['access_token']);
    }

    public function testFedExRateResponse(): void
    {
        $this->stubs->fedex()->rateResponse();

        $response = $this->client->post('/rate/v1/rates/quotes', [
            'json' => ['accountNumber' => ['value' => '123456']],
        ]);

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('rateReplyDetails', $data['output']);
    }

    public function testFedExTrackingResponse(): void
    {
        $this->stubs->fedex()->trackingResponse('123456789012', 'In Transit');

        $response = $this->client->post('/track/v1/trackingnumbers', [
            'json' => ['trackingInfo' => [['trackingNumberInfo' => ['trackingNumber' => '123456789012']]]],
        ]);

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('In Transit', $data['output']['completeTrackResults'][0]['trackResults'][0]['latestStatusDetail']['statusByLocale']);
    }

    public function testChainedStubs(): void
    {
        $this->stubs
            ->stripe()
            ->customerCreate('cus_123')
            ->chargeSuccess('ch_456');

        $customerResponse = $this->client->post('/v1/customers');
        $chargeResponse = $this->client->post('/v1/charges');

        $this->assertSame(200, $customerResponse->getStatusCode());
        $this->assertSame(200, $chargeResponse->getStatusCode());

        $customer = json_decode((string) $customerResponse->getBody(), true);
        $charge = json_decode((string) $chargeResponse->getBody(), true);

        $this->assertSame('cus_123', $customer['id']);
        $this->assertSame('ch_456', $charge['id']);
    }
}
