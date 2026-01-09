<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento;

use Qoliber\ServerMock\Magento\GraphQL\MagentoGraphQLStubs;
use Qoliber\ServerMock\Magento\Payment\BraintreeStubs;
use Qoliber\ServerMock\Magento\Payment\PayPalStubs;
use Qoliber\ServerMock\Magento\Payment\StripeStubs;
use Qoliber\ServerMock\Magento\Search\ElasticsearchStubs;
use Qoliber\ServerMock\Magento\Shipping\FedExStubs;
use Qoliber\ServerMock\Magento\Shipping\UpsStubs;
use Qoliber\ServerMock\MockServer;

/**
 * Factory for Magento-specific mock stubs.
 *
 * Usage:
 *   $stubs = new MagentoStubs($server);
 *   $stubs->stripe()->chargeSuccess();
 *   $stubs->paypal()->oauthToken()->createOrder();
 *   $stubs->graphql()->products();
 *   $stubs->elasticsearch()->searchResponse();
 */
class MagentoStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function stripe(): StripeStubs
    {
        return new StripeStubs($this->server);
    }

    public function paypal(): PayPalStubs
    {
        return new PayPalStubs($this->server);
    }

    public function braintree(): BraintreeStubs
    {
        return new BraintreeStubs($this->server);
    }

    public function ups(): UpsStubs
    {
        return new UpsStubs($this->server);
    }

    public function fedex(): FedExStubs
    {
        return new FedExStubs($this->server);
    }

    public function elasticsearch(): ElasticsearchStubs
    {
        return new ElasticsearchStubs($this->server);
    }

    public function opensearch(): ElasticsearchStubs
    {
        return new ElasticsearchStubs($this->server);
    }

    public function graphql(string $path = '/graphql'): MagentoGraphQLStubs
    {
        return new MagentoGraphQLStubs($this->server, $path);
    }
}
