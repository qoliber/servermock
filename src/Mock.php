<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

use Qoliber\ServerMock\Fault\Fault;
use Qoliber\ServerMock\Matcher\BodyMatcher;
use Qoliber\ServerMock\Matcher\GraphQLMatcher;
use Qoliber\ServerMock\Matcher\HeaderMatcher;
use Qoliber\ServerMock\Matcher\MatcherInterface;
use Qoliber\ServerMock\Matcher\MethodMatcher;
use Qoliber\ServerMock\Matcher\PathMatcher;
use Qoliber\ServerMock\Matcher\QueryParamMatcher;

class Mock
{
    private Stub $stub;

    private function __construct()
    {
        $this->stub = new Stub();
    }

    public static function given(MatcherInterface $matcher): self
    {
        $mock = new self();
        $mock->stub->addMatcher($matcher);

        return $mock;
    }

    public static function get(string $path): self
    {
        return self::given(new MethodMatcher('GET'))
            ->and(PathMatcher::exact($path));
    }

    public static function post(string $path): self
    {
        return self::given(new MethodMatcher('POST'))
            ->and(PathMatcher::exact($path));
    }

    public static function put(string $path): self
    {
        return self::given(new MethodMatcher('PUT'))
            ->and(PathMatcher::exact($path));
    }

    public static function patch(string $path): self
    {
        return self::given(new MethodMatcher('PATCH'))
            ->and(PathMatcher::exact($path));
    }

    public static function delete(string $path): self
    {
        return self::given(new MethodMatcher('DELETE'))
            ->and(PathMatcher::exact($path));
    }

    public static function any(): self
    {
        return new self();
    }

    public static function getMatching(string $pathRegex): self
    {
        return self::given(new MethodMatcher('GET'))
            ->and(PathMatcher::regex($pathRegex));
    }

    public static function postMatching(string $pathRegex): self
    {
        return self::given(new MethodMatcher('POST'))
            ->and(PathMatcher::regex($pathRegex));
    }

    public static function putMatching(string $pathRegex): self
    {
        return self::given(new MethodMatcher('PUT'))
            ->and(PathMatcher::regex($pathRegex));
    }

    public static function deleteMatching(string $pathRegex): self
    {
        return self::given(new MethodMatcher('DELETE'))
            ->and(PathMatcher::regex($pathRegex));
    }

    public function and(MatcherInterface $matcher): self
    {
        $this->stub->addMatcher($matcher);

        return $this;
    }

    public function withHeader(string $name, ?string $value = null): self
    {
        if ($value === null) {
            return $this->and(HeaderMatcher::exists($name));
        }

        return $this->and(HeaderMatcher::equals($name, $value));
    }

    public function withQueryParam(string $name, ?string $value = null): self
    {
        if ($value === null) {
            return $this->and(QueryParamMatcher::exists($name));
        }

        return $this->and(QueryParamMatcher::equals($name, $value));
    }

    public function withBody(string $body): self
    {
        return $this->and(BodyMatcher::exact($body));
    }

    public function withBodyContaining(string $substring): self
    {
        return $this->and(BodyMatcher::contains($substring));
    }

    public function withBodyMatching(string $regex): self
    {
        return $this->and(BodyMatcher::regex($regex));
    }

    public function withJsonBody(array $expected): self
    {
        return $this->and(BodyMatcher::json($expected));
    }

    public function withJsonPath(string $path, mixed $value): self
    {
        return $this->and(BodyMatcher::jsonPath($path, $value));
    }

    public static function graphql(string $path = '/graphql'): self
    {
        return self::post($path)
            ->withHeader('Content-Type', 'application/json');
    }

    public function withOperationName(string $name): self
    {
        return $this->and(GraphQLMatcher::operationName($name));
    }

    public function withQuery(): self
    {
        return $this->and(GraphQLMatcher::operationType('query'));
    }

    public function withMutation(): self
    {
        return $this->and(GraphQLMatcher::operationType('mutation'));
    }

    public function withQueryContaining(string $fragment): self
    {
        return $this->and(GraphQLMatcher::queryContains($fragment));
    }

    public function withVariable(string $name, mixed $value = null): self
    {
        return $this->and(GraphQLMatcher::variable($name, $value));
    }

    public function respondGraphQL(array $data, ?array $errors = null): self
    {
        $response = ['data' => $data];
        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return $this->respondJson($response);
    }

    public function respondGraphQLError(string $message, string $code = 'INTERNAL_ERROR'): self
    {
        return $this->respondJson([
            'data' => null,
            'errors' => [
                [
                    'message' => $message,
                    'extensions' => ['code' => $code],
                ],
            ],
        ]);
    }

    public function respondWith(Response $response): self
    {
        $this->stub->setResponse($response);

        return $this;
    }

    public function respondJson(mixed $data, int $status = 200): self
    {
        return $this->respondWith(Response::json($data, $status));
    }

    public function respondOk(string $body = ''): self
    {
        return $this->respondWith(Response::ok()->withBody($body));
    }

    public function respondNotFound(string $body = 'Not Found'): self
    {
        return $this->respondWith(Response::notFound()->withBody($body));
    }

    public function respondServerError(string $body = 'Internal Server Error'): self
    {
        return $this->respondWith(Response::serverError()->withBody($body));
    }

    public function respondWithSequence(ResponseSequence $sequence): self
    {
        $this->stub->setResponseSequence($sequence);

        return $this;
    }

    public function respondWithTemplate(TemplatedResponse $template): self
    {
        $this->stub->setTemplatedResponse($template);

        return $this;
    }

    /**
     * Respond with a templated JSON body.
     *
     * Template variables:
     * - {{request.path}} - Request path
     * - {{request.method}} - Request method
     * - {{request.query.param}} - Query parameter
     * - {{request.header.name}} - Request header
     * - {{request.jsonBody.field}} - JSON body field
     * - {{now}} - Current timestamp
     * - {{uuid}} - Random UUID
     *
     * Example:
     *   ->respondJsonTemplate('{"id": "{{uuid}}", "echo": "{{request.jsonBody.name}}"}')
     */
    public function respondJsonTemplate(string $template, int $status = 200): self
    {
        return $this->respondWithTemplate(TemplatedResponse::json($template, $status));
    }

    public function withDelay(int $milliseconds): self
    {
        $this->stub->setDelay($milliseconds);

        return $this;
    }

    public function withPriority(int $priority): self
    {
        $this->stub->setPriority($priority);

        return $this;
    }

    /**
     * Add fault injection for testing error handling.
     *
     * Usage:
     *   Mock::get('/api/unstable')
     *       ->withFault(Fault::randomServerError(0.3))  // 30% chance of 500
     *       ->respondJson(['data' => 'ok']);
     */
    public function withFault(Fault $fault): self
    {
        $this->stub->setFault($fault);

        return $this;
    }

    /**
     * Build and return the underlying Stub.
     */
    public function build(): Stub
    {
        return $this->stub;
    }

    public function mount(MockServer $server): Stub
    {
        $server->addStub($this->stub);

        return $this->stub;
    }

    public function getStub(): Stub
    {
        return $this->stub;
    }
}
