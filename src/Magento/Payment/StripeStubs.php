<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\Payment;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;
use Qoliber\ServerMock\ResponseSequence;

class StripeStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function chargeSuccess(string $chargeId = 'ch_test_123', int $amount = 1000, string $currency = 'usd'): self
    {
        Mock::post('/v1/charges')
            ->respondJson([
                'id' => $chargeId,
                'object' => 'charge',
                'amount' => $amount,
                'currency' => $currency,
                'status' => 'succeeded',
                'paid' => true,
                'captured' => true,
                'created' => time(),
            ])
            ->mount($this->server);

        return $this;
    }

    public function chargeFailed(string $code = 'card_declined', string $message = 'Your card was declined.'): self
    {
        Mock::post('/v1/charges')
            ->respondWith(
                Response::create(402)
                    ->withHeader('Content-Type', 'application/json')
                    ->withBody(json_encode([
                        'error' => [
                            'type' => 'card_error',
                            'code' => $code,
                            'message' => $message,
                        ],
                    ]))
            )
            ->mount($this->server);

        return $this;
    }

    public function paymentIntentSuccess(string $intentId = 'pi_test_123', int $amount = 1000): self
    {
        Mock::post('/v1/payment_intents')
            ->respondJson([
                'id' => $intentId,
                'object' => 'payment_intent',
                'amount' => $amount,
                'status' => 'succeeded',
                'client_secret' => $intentId . '_secret_test',
                'created' => time(),
            ])
            ->mount($this->server);

        return $this;
    }

    public function paymentIntentRequiresAction(string $intentId = 'pi_test_123'): self
    {
        Mock::post('/v1/payment_intents')
            ->respondJson([
                'id' => $intentId,
                'object' => 'payment_intent',
                'status' => 'requires_action',
                'next_action' => [
                    'type' => 'use_stripe_sdk',
                ],
                'client_secret' => $intentId . '_secret_test',
            ])
            ->mount($this->server);

        return $this;
    }

    public function refundSuccess(string $refundId = 're_test_123', int $amount = 1000): self
    {
        Mock::post('/v1/refunds')
            ->respondJson([
                'id' => $refundId,
                'object' => 'refund',
                'amount' => $amount,
                'status' => 'succeeded',
                'created' => time(),
            ])
            ->mount($this->server);

        return $this;
    }

    public function customerCreate(string $customerId = 'cus_test_123'): self
    {
        Mock::post('/v1/customers')
            ->respondJson([
                'id' => $customerId,
                'object' => 'customer',
                'created' => time(),
            ])
            ->mount($this->server);

        return $this;
    }

    public function webhookEndpoint(): self
    {
        Mock::postMatching('#^/v1/webhook_endpoints#')
            ->respondJson([
                'id' => 'we_test_123',
                'object' => 'webhook_endpoint',
                'status' => 'enabled',
            ])
            ->mount($this->server);

        return $this;
    }
}
