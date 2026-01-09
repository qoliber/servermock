<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\Shipping;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;

class FedExStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function authToken(string $token = 'fedex_test_token_123'): self
    {
        Mock::post('/oauth/token')
            ->respondJson([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'scope' => 'CXS',
            ])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{service: string, price: string, currency: string}> $rates
     */
    public function rateResponse(array $rates = []): self
    {
        if (empty($rates)) {
            $rates = [
                ['service' => 'FEDEX_GROUND', 'price' => '15.00', 'currency' => 'USD'],
                ['service' => 'FEDEX_EXPRESS_SAVER', 'price' => '28.00', 'currency' => 'USD'],
                ['service' => 'FEDEX_2_DAY', 'price' => '38.00', 'currency' => 'USD'],
                ['service' => 'PRIORITY_OVERNIGHT', 'price' => '65.00', 'currency' => 'USD'],
            ];
        }

        $rateReplyDetails = array_map(fn ($rate) => [
            'serviceType' => $rate['service'],
            'serviceName' => $this->getServiceName($rate['service']),
            'ratedShipmentDetails' => [
                [
                    'totalNetCharge' => $rate['price'],
                    'currency' => $rate['currency'],
                ],
            ],
        ], $rates);

        Mock::post('/rate/v1/rates/quotes')
            ->respondJson([
                'transactionId' => 'test_tx_' . time(),
                'output' => [
                    'rateReplyDetails' => $rateReplyDetails,
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function shipmentResponse(string $trackingNumber = '794644790138'): self
    {
        Mock::post('/ship/v1/shipments')
            ->respondJson([
                'transactionId' => 'test_tx_' . time(),
                'output' => [
                    'transactionShipments' => [
                        [
                            'masterTrackingNumber' => $trackingNumber,
                            'pieceResponses' => [
                                [
                                    'trackingNumber' => $trackingNumber,
                                    'packageDocuments' => [
                                        [
                                            'contentType' => 'LABEL',
                                            'encodedLabel' => base64_encode('fake-label-data'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function trackingResponse(string $trackingNumber = '794644790138', string $status = 'Delivered'): self
    {
        Mock::post('/track/v1/trackingnumbers')
            ->respondJson([
                'transactionId' => 'test_tx_' . time(),
                'output' => [
                    'completeTrackResults' => [
                        [
                            'trackingNumber' => $trackingNumber,
                            'trackResults' => [
                                [
                                    'latestStatusDetail' => [
                                        'statusByLocale' => $status,
                                        'description' => $status,
                                    ],
                                    'dateAndTimes' => [
                                        [
                                            'type' => 'ACTUAL_DELIVERY',
                                            'dateTime' => date('c'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function rateError(string $code = 'RATE.UNAVAILABLE', string $message = 'Rate not available'): self
    {
        Mock::post('/rate/v1/rates/quotes')
            ->respondWith(
                Response::create(400)
                    ->withHeader('Content-Type', 'application/json')
                    ->withBody(json_encode([
                        'transactionId' => 'test_tx_' . time(),
                        'errors' => [
                            [
                                'code' => $code,
                                'message' => $message,
                            ],
                        ],
                    ]))
            )
            ->mount($this->server);

        return $this;
    }

    private function getServiceName(string $serviceType): string
    {
        return match ($serviceType) {
            'FEDEX_GROUND' => 'FedEx Ground',
            'FEDEX_EXPRESS_SAVER' => 'FedEx Express Saver',
            'FEDEX_2_DAY' => 'FedEx 2Day',
            'PRIORITY_OVERNIGHT' => 'FedEx Priority Overnight',
            'STANDARD_OVERNIGHT' => 'FedEx Standard Overnight',
            default => $serviceType,
        };
    }
}
