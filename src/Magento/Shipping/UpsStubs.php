<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\Shipping;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;

class UpsStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    /**
     * @param array<int, array{service: string, price: string, currency: string}> $rates
     */
    public function rateResponse(array $rates = []): self
    {
        if (empty($rates)) {
            $rates = [
                ['service' => 'Ground', 'price' => '12.50', 'currency' => 'USD'],
                ['service' => '3 Day Select', 'price' => '24.00', 'currency' => 'USD'],
                ['service' => '2nd Day Air', 'price' => '35.00', 'currency' => 'USD'],
                ['service' => 'Next Day Air', 'price' => '55.00', 'currency' => 'USD'],
            ];
        }

        $ratedShipments = array_map(fn ($rate) => [
            'Service' => ['Code' => $this->getServiceCode($rate['service'])],
            'TotalCharges' => [
                'CurrencyCode' => $rate['currency'],
                'MonetaryValue' => $rate['price'],
            ],
        ], $rates);

        Mock::post('/api/rating/v1/Rate')
            ->respondJson([
                'RateResponse' => [
                    'Response' => [
                        'ResponseStatus' => [
                            'Code' => '1',
                            'Description' => 'Success',
                        ],
                    ],
                    'RatedShipment' => $ratedShipments,
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function shipmentResponse(string $trackingNumber = '1Z999AA10123456784'): self
    {
        Mock::post('/api/shipments/v1/ship')
            ->respondJson([
                'ShipmentResponse' => [
                    'Response' => [
                        'ResponseStatus' => [
                            'Code' => '1',
                            'Description' => 'Success',
                        ],
                    ],
                    'ShipmentResults' => [
                        'ShipmentIdentificationNumber' => $trackingNumber,
                        'PackageResults' => [
                            'TrackingNumber' => $trackingNumber,
                            'ShippingLabel' => [
                                'ImageFormat' => ['Code' => 'GIF'],
                                'GraphicImage' => base64_encode('fake-label-data'),
                            ],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function trackingResponse(string $trackingNumber = '1Z999AA10123456784', string $status = 'Delivered'): self
    {
        Mock::getMatching('#^/api/track/v1/details/.+$#')
            ->respondJson([
                'trackResponse' => [
                    'shipment' => [
                        [
                            'package' => [
                                [
                                    'trackingNumber' => $trackingNumber,
                                    'currentStatus' => [
                                        'description' => $status,
                                    ],
                                    'activity' => [
                                        [
                                            'status' => ['description' => $status],
                                            'date' => date('Ymd'),
                                            'time' => date('His'),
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

    public function authToken(string $token = 'ups_test_token_123'): self
    {
        Mock::post('/security/v1/oauth/token')
            ->respondJson([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => 14399,
            ])
            ->mount($this->server);

        return $this;
    }

    public function rateError(string $errorCode = '111210', string $errorMessage = 'Invalid postal code'): self
    {
        Mock::post('/api/rating/v1/Rate')
            ->respondWith(
                Response::create(400)
                    ->withHeader('Content-Type', 'application/json')
                    ->withBody(json_encode([
                        'response' => [
                            'errors' => [
                                [
                                    'code' => $errorCode,
                                    'message' => $errorMessage,
                                ],
                            ],
                        ],
                    ]))
            )
            ->mount($this->server);

        return $this;
    }

    private function getServiceCode(string $service): string
    {
        return match ($service) {
            'Ground' => '03',
            '3 Day Select' => '12',
            '2nd Day Air' => '02',
            'Next Day Air' => '01',
            default => '03',
        };
    }
}
