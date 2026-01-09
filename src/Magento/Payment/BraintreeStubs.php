<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\Payment;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;

class BraintreeStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function transactionSale(string $transactionId = 'tx_test_123', string $amount = '100.00'): self
    {
        Mock::post('/merchants/test_merchant/transactions')
            ->respondWith(
                Response::create(201)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody($this->buildTransactionXml($transactionId, 'submitted_for_settlement', $amount))
            )
            ->mount($this->server);

        return $this;
    }

    public function transactionAuthorize(string $transactionId = 'tx_test_123', string $amount = '100.00'): self
    {
        Mock::post('/merchants/test_merchant/transactions')
            ->respondWith(
                Response::create(201)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody($this->buildTransactionXml($transactionId, 'authorized', $amount))
            )
            ->mount($this->server);

        return $this;
    }

    public function transactionCapture(string $transactionId = 'tx_test_123'): self
    {
        Mock::putMatching('#^/merchants/.+/transactions/.+/submit_for_settlement$#')
            ->respondWith(
                Response::create(200)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody($this->buildTransactionXml($transactionId, 'submitted_for_settlement', '100.00'))
            )
            ->mount($this->server);

        return $this;
    }

    public function transactionVoid(string $transactionId = 'tx_test_123'): self
    {
        Mock::putMatching('#^/merchants/.+/transactions/.+/void$#')
            ->respondWith(
                Response::create(200)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody($this->buildTransactionXml($transactionId, 'voided', '100.00'))
            )
            ->mount($this->server);

        return $this;
    }

    public function transactionRefund(string $refundId = 'tx_refund_123'): self
    {
        Mock::postMatching('#^/merchants/.+/transactions/.+/refund$#')
            ->respondWith(
                Response::create(201)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody($this->buildTransactionXml($refundId, 'submitted_for_settlement', '100.00'))
            )
            ->mount($this->server);

        return $this;
    }

    public function clientToken(string $token = 'test_client_token_123'): self
    {
        Mock::post('/merchants/test_merchant/client_token')
            ->respondWith(
                Response::create(201)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody(<<<XML
<?xml version="1.0" encoding="UTF-8"?>
<client-token>
  <value>{$token}</value>
</client-token>
XML)
            )
            ->mount($this->server);

        return $this;
    }

    public function transactionDeclined(string $code = '2000', string $message = 'Do Not Honor'): self
    {
        Mock::post('/merchants/test_merchant/transactions')
            ->respondWith(
                Response::create(422)
                    ->withHeader('Content-Type', 'application/xml')
                    ->withBody(<<<XML
<?xml version="1.0" encoding="UTF-8"?>
<api-error-response>
  <errors>
    <errors type="array"/>
    <transaction-errors type="array">
      <error>
        <code>{$code}</code>
        <message>{$message}</message>
      </error>
    </transaction-errors>
  </errors>
  <message>Do Not Honor</message>
  <transaction>
    <status>processor_declined</status>
    <processor-response-code>{$code}</processor-response-code>
    <processor-response-text>{$message}</processor-response-text>
  </transaction>
</api-error-response>
XML)
            )
            ->mount($this->server);

        return $this;
    }

    private function buildTransactionXml(string $id, string $status, string $amount): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<transaction>
  <id>{$id}</id>
  <status>{$status}</status>
  <type>sale</type>
  <amount>{$amount}</amount>
  <currency-iso-code>USD</currency-iso-code>
  <created-at type="datetime">2024-01-01T00:00:00Z</created-at>
  <updated-at type="datetime">2024-01-01T00:00:00Z</updated-at>
</transaction>
XML;
    }
}
