<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Tests;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Qoliber\ServerMock\Magento\MagentoStubs;
use Qoliber\ServerMock\MockServer;

class ElasticsearchAndGraphQLStubsTest extends TestCase
{
    private MockServer $server;

    private Client $client;

    private MagentoStubs $stubs;

    protected function setUp(): void
    {
        $this->server = MockServer::start();
        $this->client = new Client([
            'base_uri' => $this->server->uri(),
            'http_errors' => false,
        ]);
        $this->stubs = new MagentoStubs($this->server);
    }

    protected function tearDown(): void
    {
        $this->server->shutdown();
    }

    #[Test]
    public function elasticsearchClusterHealth(): void
    {
        $this->stubs->elasticsearch()->clusterHealth('green');

        $response = $this->client->get('/_cluster/health');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('green', $data['status']);
        $this->assertEquals('servermock-cluster', $data['cluster_name']);
    }

    #[Test]
    public function elasticsearchClusterHealthYellow(): void
    {
        $this->stubs->elasticsearch()->clusterHealth('yellow');

        $response = $this->client->get('/_cluster/health');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('yellow', $data['status']);
    }

    #[Test]
    public function elasticsearchSearchResponse(): void
    {
        $hits = [
            ['id' => '1', 'source' => ['sku' => 'SKU001', 'name' => 'Product 1']],
            ['id' => '2', 'source' => ['sku' => 'SKU002', 'name' => 'Product 2']],
        ];
        $this->stubs->elasticsearch()->searchResponse($hits, 2);

        $response = $this->client->post('/catalog_product/_search', [
            'json' => ['query' => ['match_all' => (object) []]],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(2, $data['hits']['total']['value']);
        $this->assertCount(2, $data['hits']['hits']);
        $this->assertEquals('SKU001', $data['hits']['hits'][0]['_source']['sku']);
    }

    #[Test]
    public function elasticsearchEmptySearchResponse(): void
    {
        $this->stubs->elasticsearch()->emptySearchResponse();

        $response = $this->client->post('/catalog_product/_search', [
            'json' => ['query' => ['match' => ['sku' => 'nonexistent']]],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(0, $data['hits']['total']['value']);
        $this->assertEmpty($data['hits']['hits']);
    }

    #[Test]
    public function elasticsearchBulkIndex(): void
    {
        $this->stubs->elasticsearch()->bulkIndex(5, 0);

        $response = $this->client->post('/_bulk', [
            'body' => '{"index": {"_index": "test"}}' . "\n" . '{"field": "value"}' . "\n",
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertFalse($data['errors']);
        $this->assertCount(5, $data['items']);
    }

    #[Test]
    public function elasticsearchBulkIndexWithErrors(): void
    {
        $this->stubs->elasticsearch()->bulkIndex(3, 2);

        $response = $this->client->post('/_bulk');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertTrue($data['errors']);
        $this->assertCount(5, $data['items']);
    }

    #[Test]
    public function elasticsearchCreateIndex(): void
    {
        $this->stubs->elasticsearch()->createIndex('catalog_product');

        $response = $this->client->put('/catalog_product');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue($data['acknowledged']);
        $this->assertEquals('catalog_product', $data['index']);
    }

    #[Test]
    public function elasticsearchDeleteIndex(): void
    {
        $this->stubs->elasticsearch()->deleteIndex('old_catalog');

        $response = $this->client->delete('/old_catalog');
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue($data['acknowledged']);
    }

    #[Test]
    public function magentoGraphqlProducts(): void
    {
        $products = [
            ['sku' => 'SKU001', 'name' => 'Product 1', 'price' => 29.99],
            ['sku' => 'SKU002', 'name' => 'Product 2', 'price' => 49.99],
        ];
        $this->stubs->graphql()->products($products);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'GetProducts',
                'query' => 'query GetProducts { products { items { sku name price } } }',
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertCount(2, $data['data']['products']['items']);
        $this->assertEquals('SKU001', $data['data']['products']['items'][0]['sku']);
    }

    #[Test]
    public function magentoGraphqlCart(): void
    {
        $items = [
            ['sku' => 'SKU001', 'name' => 'Product 1', 'quantity' => 2, 'price' => 29.99],
        ];
        $this->stubs->graphql()->cart('CART123', $items);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => 'query GetCart { cart(cart_id: "CART123") { id items { product { sku } quantity } } }',
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('CART123', $data['data']['cart']['id']);
        $this->assertCount(1, $data['data']['cart']['items']);
    }

    #[Test]
    public function magentoGraphqlCustomerLogin(): void
    {
        $this->stubs->graphql()->customerLogin('test-customer-token-123');

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'generateCustomerToken',
                'query' => 'mutation generateCustomerToken { generateCustomerToken(email: "test@example.com", password: "secret") { token } }',
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('test-customer-token-123', $data['data']['generateCustomerToken']['token']);
    }

    #[Test]
    public function magentoGraphqlPlaceOrder(): void
    {
        $this->stubs->graphql()->placeOrder('ORD-000001');

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'PlaceOrder',
                'query' => 'mutation PlaceOrder { placeOrder(input: {cart_id: "CART123"}) { order { order_number } } }',
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('ORD-000001', $data['data']['placeOrder']['order']['order_number']);
    }

    #[Test]
    public function magentoGraphqlCategories(): void
    {
        $categories = [
            ['id' => 1, 'name' => 'Electronics', 'url_path' => 'electronics'],
            ['id' => 2, 'name' => 'Clothing', 'url_path' => 'clothing'],
        ];
        $this->stubs->graphql()->categories($categories);

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'GetCategories',
                'query' => 'query GetCategories { categories { items { id name } } }',
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertCount(2, $data['data']['categories']['items']);
        $this->assertEquals('Electronics', $data['data']['categories']['items'][0]['name']);
    }

    #[Test]
    public function magentoGraphqlCreateCart(): void
    {
        $this->stubs->graphql()->emptyCart('NEW-CART-456');

        $response = $this->client->post('/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'operationName' => 'createEmptyCart',
                'query' => 'mutation createEmptyCart { createEmptyCart }',
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertEquals('NEW-CART-456', $data['data']['createEmptyCart']);
    }
}
