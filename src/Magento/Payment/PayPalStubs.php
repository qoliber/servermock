<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\Payment;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;

class PayPalStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function oauthToken(string $accessToken = 'test_access_token_123'): self
    {
        Mock::post('/v1/oauth2/token')
            ->respondJson([
                'scope' => 'https://uri.paypal.com/services/payments/payment',
                'access_token' => $accessToken,
                'token_type' => 'Bearer',
                'app_id' => 'APP-TEST123',
                'expires_in' => 32400,
            ])
            ->mount($this->server);

        return $this;
    }

    public function createOrder(string $orderId = 'ORDER-TEST-123', string $status = 'CREATED'): self
    {
        Mock::post('/v2/checkout/orders')
            ->respondJson([
                'id' => $orderId,
                'status' => $status,
                'links' => [
                    [
                        'href' => "https://api.sandbox.paypal.com/v2/checkout/orders/{$orderId}",
                        'rel' => 'self',
                        'method' => 'GET',
                    ],
                    [
                        'href' => "https://www.sandbox.paypal.com/checkoutnow?token={$orderId}",
                        'rel' => 'approve',
                        'method' => 'GET',
                    ],
                    [
                        'href' => "https://api.sandbox.paypal.com/v2/checkout/orders/{$orderId}/capture",
                        'rel' => 'capture',
                        'method' => 'POST',
                    ],
                ],
            ], 201)
            ->mount($this->server);

        return $this;
    }

    public function captureOrder(string $orderId = 'ORDER-TEST-123', string $captureId = 'CAPTURE-TEST-123'): self
    {
        Mock::postMatching('#^/v2/checkout/orders/.+/capture$#')
            ->respondJson([
                'id' => $orderId,
                'status' => 'COMPLETED',
                'purchase_units' => [
                    [
                        'payments' => [
                            'captures' => [
                                [
                                    'id' => $captureId,
                                    'status' => 'COMPLETED',
                                    'final_capture' => true,
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function authorizeOrder(string $orderId = 'ORDER-TEST-123', string $authId = 'AUTH-TEST-123'): self
    {
        Mock::postMatching('#^/v2/checkout/orders/.+/authorize$#')
            ->respondJson([
                'id' => $orderId,
                'status' => 'COMPLETED',
                'purchase_units' => [
                    [
                        'payments' => [
                            'authorizations' => [
                                [
                                    'id' => $authId,
                                    'status' => 'CREATED',
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function refund(string $refundId = 'REFUND-TEST-123'): self
    {
        Mock::postMatching('#^/v2/payments/captures/.+/refund$#')
            ->respondJson([
                'id' => $refundId,
                'status' => 'COMPLETED',
            ])
            ->mount($this->server);

        return $this;
    }

    public function getOrder(string $orderId = 'ORDER-TEST-123', string $status = 'APPROVED'): self
    {
        Mock::getMatching('#^/v2/checkout/orders/.+$#')
            ->respondJson([
                'id' => $orderId,
                'status' => $status,
                'payer' => [
                    'email_address' => 'buyer@example.com',
                    'payer_id' => 'PAYER-TEST-123',
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function declinedPayment(string $errorCode = 'INSTRUMENT_DECLINED'): self
    {
        Mock::postMatching('#^/v2/checkout/orders/.+/capture$#')
            ->respondWith(
                Response::create(422)
                    ->withHeader('Content-Type', 'application/json')
                    ->withBody(json_encode([
                        'name' => 'UNPROCESSABLE_ENTITY',
                        'details' => [
                            [
                                'issue' => $errorCode,
                                'description' => 'The instrument presented was either declined or could not be charged.',
                            ],
                        ],
                    ]))
            )
            ->mount($this->server);

        return $this;
    }
}
