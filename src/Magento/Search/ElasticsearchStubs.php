<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\Search;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;
use Qoliber\ServerMock\Response;

class ElasticsearchStubs
{
    public function __construct(
        private readonly MockServer $server
    ) {
    }

    public function clusterHealth(string $status = 'green'): self
    {
        Mock::get('/_cluster/health')
            ->respondJson([
                'cluster_name' => 'servermock-cluster',
                'status' => $status,
                'timed_out' => false,
                'number_of_nodes' => 1,
                'number_of_data_nodes' => 1,
                'active_primary_shards' => 5,
                'active_shards' => 5,
                'relocating_shards' => 0,
                'initializing_shards' => 0,
                'unassigned_shards' => 0,
            ])
            ->mount($this->server);

        return $this;
    }

    public function indexExists(string $index = 'magento2_product'): self
    {
        Mock::given(new \Qoliber\ServerMock\Matcher\MethodMatcher('HEAD'))
            ->and(\Qoliber\ServerMock\Matcher\PathMatcher::exact("/{$index}"))
            ->respondWith(Response::ok())
            ->mount($this->server);

        return $this;
    }

    public function indexNotExists(string $index = 'magento2_product'): self
    {
        Mock::given(new \Qoliber\ServerMock\Matcher\MethodMatcher('HEAD'))
            ->and(\Qoliber\ServerMock\Matcher\PathMatcher::exact("/{$index}"))
            ->respondWith(Response::notFound())
            ->mount($this->server);

        return $this;
    }

    public function createIndex(string $index = 'magento2_product'): self
    {
        Mock::put("/{$index}")
            ->respondJson([
                'acknowledged' => true,
                'shards_acknowledged' => true,
                'index' => $index,
            ])
            ->mount($this->server);

        return $this;
    }

    public function deleteIndex(string $index = 'magento2_product'): self
    {
        Mock::delete("/{$index}")
            ->respondJson(['acknowledged' => true])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{id: string|int, source: array<string, mixed>}> $hits
     */
    public function searchResponse(array $hits = [], int $total = 0): self
    {
        if (empty($hits)) {
            $hits = [
                ['id' => '1', 'source' => ['name' => 'Product 1', 'sku' => 'SKU001', 'price' => 99.99]],
                ['id' => '2', 'source' => ['name' => 'Product 2', 'sku' => 'SKU002', 'price' => 149.99]],
            ];
        }

        $formattedHits = array_map(fn ($hit) => [
            '_index' => 'magento2_product',
            '_type' => '_doc',
            '_id' => (string) $hit['id'],
            '_score' => 1.0,
            '_source' => $hit['source'],
        ], $hits);

        Mock::postMatching('#^/.+/_search$#')
            ->respondJson([
                'took' => 5,
                'timed_out' => false,
                '_shards' => [
                    'total' => 5,
                    'successful' => 5,
                    'skipped' => 0,
                    'failed' => 0,
                ],
                'hits' => [
                    'total' => ['value' => $total ?: count($hits), 'relation' => 'eq'],
                    'max_score' => 1.0,
                    'hits' => $formattedHits,
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function emptySearchResponse(): self
    {
        Mock::postMatching('#^/.+/_search$#')
            ->respondJson([
                'took' => 5,
                'timed_out' => false,
                '_shards' => [
                    'total' => 5,
                    'successful' => 5,
                    'skipped' => 0,
                    'failed' => 0,
                ],
                'hits' => [
                    'total' => ['value' => 0, 'relation' => 'eq'],
                    'max_score' => null,
                    'hits' => [],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<string, array<string, int>> $aggregations
     */
    public function searchWithAggregations(array $aggregations = []): self
    {
        if (empty($aggregations)) {
            $aggregations = [
                'category' => [
                    'Electronics' => 15,
                    'Clothing' => 25,
                    'Home' => 10,
                ],
                'price_range' => [
                    '0-50' => 20,
                    '50-100' => 30,
                    '100+' => 15,
                ],
            ];
        }

        $formattedAggs = [];
        foreach ($aggregations as $name => $buckets) {
            $formattedAggs[$name] = [
                'doc_count_error_upper_bound' => 0,
                'sum_other_doc_count' => 0,
                'buckets' => array_map(fn ($key, $count) => [
                    'key' => $key,
                    'doc_count' => $count,
                ], array_keys($buckets), array_values($buckets)),
            ];
        }

        Mock::postMatching('#^/.+/_search$#')
            ->respondJson([
                'took' => 10,
                'timed_out' => false,
                '_shards' => ['total' => 5, 'successful' => 5, 'skipped' => 0, 'failed' => 0],
                'hits' => [
                    'total' => ['value' => array_sum(array_map('array_sum', $aggregations)), 'relation' => 'eq'],
                    'max_score' => null,
                    'hits' => [],
                ],
                'aggregations' => $formattedAggs,
            ])
            ->mount($this->server);

        return $this;
    }

    public function bulkIndex(int $successCount = 10, int $errorCount = 0): self
    {
        $items = [];

        for ($i = 0; $i < $successCount; $i++) {
            $items[] = [
                'index' => [
                    '_index' => 'magento2_product',
                    '_id' => (string) ($i + 1),
                    'status' => 201,
                    'result' => 'created',
                ],
            ];
        }

        for ($i = 0; $i < $errorCount; $i++) {
            $items[] = [
                'index' => [
                    '_index' => 'magento2_product',
                    '_id' => 'error_' . ($i + 1),
                    'status' => 400,
                    'error' => [
                        'type' => 'mapper_parsing_exception',
                        'reason' => 'failed to parse',
                    ],
                ],
            ];
        }

        Mock::post('/_bulk')
            ->respondJson([
                'took' => 30,
                'errors' => $errorCount > 0,
                'items' => $items,
            ])
            ->mount($this->server);

        return $this;
    }

    public function getMapping(string $index = 'magento2_product'): self
    {
        Mock::get("/{$index}/_mapping")
            ->respondJson([
                $index => [
                    'mappings' => [
                        'properties' => [
                            'name' => ['type' => 'text'],
                            'sku' => ['type' => 'keyword'],
                            'price' => ['type' => 'float'],
                            'category_ids' => ['type' => 'integer'],
                            'visibility' => ['type' => 'integer'],
                            'status' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function putMapping(string $index = 'magento2_product'): self
    {
        Mock::put("/{$index}/_mapping")
            ->respondJson(['acknowledged' => true])
            ->mount($this->server);

        return $this;
    }

    public function connectionError(): self
    {
        Mock::any()
            ->respondWith(Response::serverError()->withBody('Connection refused'))
            ->withPriority(-1000)
            ->mount($this->server);

        return $this;
    }
}
