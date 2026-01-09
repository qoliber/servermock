<?php

declare(strict_types=1);

namespace Qoliber\ServerMock\Magento\GraphQL;

use Qoliber\ServerMock\Mock;
use Qoliber\ServerMock\MockServer;

class MagentoGraphQLStubs
{
    public function __construct(
        private readonly MockServer $server,
        private readonly string $graphqlPath = '/graphql'
    ) {
    }

    /**
     * @param array<int, array{sku: string, name: string, price: float, url_key?: string}> $products
     */
    public function products(array $products = []): self
    {
        if (empty($products)) {
            $products = [
                ['sku' => 'SKU001', 'name' => 'Test Product 1', 'price' => 99.99, 'url_key' => 'test-product-1'],
                ['sku' => 'SKU002', 'name' => 'Test Product 2', 'price' => 149.99, 'url_key' => 'test-product-2'],
            ];
        }

        $items = array_map(fn ($p) => [
            'sku' => $p['sku'],
            'name' => $p['name'],
            'url_key' => $p['url_key'] ?? strtolower(str_replace(' ', '-', $p['name'])),
            'price_range' => [
                'minimum_price' => [
                    'regular_price' => ['value' => $p['price'], 'currency' => 'USD'],
                    'final_price' => ['value' => $p['price'], 'currency' => 'USD'],
                ],
            ],
        ], $products);

        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('products')
            ->respondGraphQL([
                'products' => [
                    'total_count' => count($items),
                    'items' => $items,
                    'page_info' => [
                        'current_page' => 1,
                        'page_size' => 20,
                        'total_pages' => 1,
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array{sku: string, name: string, price: float, description?: string} $product
     */
    public function productDetail(array $product): self
    {
        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('product(')
            ->respondGraphQL([
                'products' => [
                    'items' => [
                        [
                            'sku' => $product['sku'],
                            'name' => $product['name'],
                            'description' => ['html' => $product['description'] ?? ''],
                            'url_key' => strtolower(str_replace(' ', '-', $product['name'])),
                            'price_range' => [
                                'minimum_price' => [
                                    'regular_price' => ['value' => $product['price'], 'currency' => 'USD'],
                                    'final_price' => ['value' => $product['price'], 'currency' => 'USD'],
                                ],
                            ],
                            'media_gallery' => [],
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function emptyCart(string $cartId = 'test_cart_123'): self
    {
        Mock::graphql($this->graphqlPath)
            ->withOperationName('createEmptyCart')
            ->respondGraphQL(['createEmptyCart' => $cartId])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{sku: string, name: string, quantity: int, price: float}> $items
     */
    public function cart(string $cartId = 'test_cart_123', array $items = []): self
    {
        $cartItems = array_map(fn ($item, $idx) => [
            'id' => (string) ($idx + 1),
            'quantity' => $item['quantity'],
            'product' => [
                'sku' => $item['sku'],
                'name' => $item['name'],
            ],
            'prices' => [
                'row_total' => ['value' => $item['price'] * $item['quantity'], 'currency' => 'USD'],
                'price' => ['value' => $item['price'], 'currency' => 'USD'],
            ],
        ], $items, array_keys($items));

        $subtotal = array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items));

        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('cart(')
            ->respondGraphQL([
                'cart' => [
                    'id' => $cartId,
                    'items' => $cartItems,
                    'prices' => [
                        'subtotal_excluding_tax' => ['value' => $subtotal, 'currency' => 'USD'],
                        'grand_total' => ['value' => $subtotal, 'currency' => 'USD'],
                    ],
                    'total_quantity' => array_sum(array_column($items, 'quantity')),
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function addToCart(string $cartId = 'test_cart_123'): self
    {
        Mock::graphql($this->graphqlPath)
            ->withMutation()
            ->withQueryContaining('addProductsToCart')
            ->respondGraphQL([
                'addProductsToCart' => [
                    'cart' => [
                        'id' => $cartId,
                        'total_quantity' => 1,
                    ],
                    'user_errors' => [],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function customerLogin(string $token = 'customer_token_123'): self
    {
        Mock::graphql($this->graphqlPath)
            ->withMutation()
            ->withOperationName('generateCustomerToken')
            ->respondGraphQL([
                'generateCustomerToken' => [
                    'token' => $token,
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function customerLoginFailed(string $message = 'Invalid credentials'): self
    {
        Mock::graphql($this->graphqlPath)
            ->withMutation()
            ->withOperationName('generateCustomerToken')
            ->respondGraphQLError($message, 'AUTHENTICATION_ERROR')
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array{firstname: string, lastname: string, email: string} $customer
     */
    public function customer(array $customer): self
    {
        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('customer {')
            ->respondGraphQL([
                'customer' => [
                    'firstname' => $customer['firstname'],
                    'lastname' => $customer['lastname'],
                    'email' => $customer['email'],
                    'is_subscribed' => false,
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function placeOrder(string $orderNumber = '000000123'): self
    {
        Mock::graphql($this->graphqlPath)
            ->withMutation()
            ->withQueryContaining('placeOrder')
            ->respondGraphQL([
                'placeOrder' => [
                    'order' => [
                        'order_number' => $orderNumber,
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    public function placeOrderFailed(string $message = 'Unable to place order'): self
    {
        Mock::graphql($this->graphqlPath)
            ->withMutation()
            ->withQueryContaining('placeOrder')
            ->respondGraphQLError($message, 'ORDER_ERROR')
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{name: string, id: int, children?: array<int, array{name: string, id: int}>}> $categories
     */
    public function categories(array $categories = []): self
    {
        if (empty($categories)) {
            $categories = [
                ['name' => 'Electronics', 'id' => 3, 'children' => [
                    ['name' => 'Phones', 'id' => 4],
                    ['name' => 'Laptops', 'id' => 5],
                ]],
                ['name' => 'Clothing', 'id' => 6],
            ];
        }

        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('categories')
            ->respondGraphQL([
                'categories' => [
                    'items' => $this->formatCategories($categories),
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{name: string, id: int, children?: array<int, array{name: string, id: int}>}> $categories
     * @return array<int, array<string, mixed>>
     */
    private function formatCategories(array $categories): array
    {
        return array_map(function ($cat) {
            $formatted = [
                'id' => $cat['id'],
                'name' => $cat['name'],
                'url_key' => strtolower(str_replace(' ', '-', $cat['name'])),
                'children_count' => count($cat['children'] ?? []),
            ];

            if (!empty($cat['children'])) {
                $formatted['children'] = $this->formatCategories($cat['children']);
            }

            return $formatted;
        }, $categories);
    }

    public function storeConfig(): self
    {
        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('storeConfig')
            ->respondGraphQL([
                'storeConfig' => [
                    'store_code' => 'default',
                    'store_name' => 'Default Store View',
                    'base_currency_code' => 'USD',
                    'default_display_currency_code' => 'USD',
                    'locale' => 'en_US',
                    'timezone' => 'America/Chicago',
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{code: string, title: string, price: float}> $methods
     */
    public function shippingMethods(array $methods = []): self
    {
        if (empty($methods)) {
            $methods = [
                ['code' => 'flatrate_flatrate', 'title' => 'Flat Rate', 'price' => 5.00],
                ['code' => 'freeshipping_freeshipping', 'title' => 'Free Shipping', 'price' => 0.00],
            ];
        }

        $formattedMethods = array_map(fn ($m) => [
            'carrier_code' => explode('_', $m['code'])[0],
            'method_code' => explode('_', $m['code'])[1] ?? $m['code'],
            'carrier_title' => $m['title'],
            'method_title' => $m['title'],
            'amount' => ['value' => $m['price'], 'currency' => 'USD'],
        ], $methods);

        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('shipping_addresses')
            ->respondGraphQL([
                'cart' => [
                    'shipping_addresses' => [
                        [
                            'available_shipping_methods' => $formattedMethods,
                        ],
                    ],
                ],
            ])
            ->mount($this->server);

        return $this;
    }

    /**
     * @param array<int, array{code: string, title: string}> $methods
     */
    public function paymentMethods(array $methods = []): self
    {
        if (empty($methods)) {
            $methods = [
                ['code' => 'checkmo', 'title' => 'Check / Money order'],
                ['code' => 'stripe_payments', 'title' => 'Credit Card (Stripe)'],
            ];
        }

        $formattedMethods = array_map(fn ($m) => [
            'code' => $m['code'],
            'title' => $m['title'],
        ], $methods);

        Mock::graphql($this->graphqlPath)
            ->withQueryContaining('available_payment_methods')
            ->respondGraphQL([
                'cart' => [
                    'available_payment_methods' => $formattedMethods,
                ],
            ])
            ->mount($this->server);

        return $this;
    }
}
