<?php

declare(strict_types=1);

namespace Qoliber\ServerMock;

use Psr\Http\Message\ServerRequestInterface;
use Qoliber\ServerMock\Fault\Fault;
use Qoliber\ServerMock\Matcher\MatcherInterface;

class Stub
{
    /** @var MatcherInterface[] */
    private array $matchers = [];

    private Response $response;

    private ?ResponseSequence $responseSequence = null;

    private ?TemplatedResponse $templatedResponse = null;

    private ?Fault $fault = null;

    private int $priority = 0;

    private int $callCount = 0;

    private ?int $remoteId = null;

    private int $delay = 0;

    public function __construct()
    {
        $this->response = Response::ok();
    }

    public function addMatcher(MatcherInterface $matcher): self
    {
        $this->matchers[] = $matcher;

        return $this;
    }

    public function setResponse(Response $response): self
    {
        $this->response = $response;
        $this->responseSequence = null;

        return $this;
    }

    public function setResponseSequence(ResponseSequence $sequence): self
    {
        $this->responseSequence = $sequence;
        $this->templatedResponse = null;

        return $this;
    }

    public function setTemplatedResponse(TemplatedResponse $template): self
    {
        $this->templatedResponse = $template;
        $this->responseSequence = null;

        return $this;
    }

    public function getTemplatedResponse(): ?TemplatedResponse
    {
        return $this->templatedResponse;
    }

    public function setPriority(int $priority): self
    {
        $this->priority = $priority;

        return $this;
    }

    public function setDelay(int $milliseconds): self
    {
        $this->delay = $milliseconds;

        return $this;
    }

    public function setFault(Fault $fault): self
    {
        $this->fault = $fault;

        return $this;
    }

    public function getFault(): ?Fault
    {
        return $this->fault;
    }

    public function setRemoteId(int $id): self
    {
        $this->remoteId = $id;

        return $this;
    }

    public function matches(ServerRequestInterface $request): bool
    {
        foreach ($this->matchers as $matcher) {
            if (!$matcher->matches($request)) {
                return false;
            }
        }

        return true;
    }

    public function getResponse(): Response
    {
        $this->callCount++;

        if ($this->responseSequence !== null) {
            $responses = $this->responseSequence->getResponses();
            $index = $this->callCount - 1;

            if ($index < count($responses)) {
                return $responses[$index];
            }

            if ($this->responseSequence->shouldRepeat() && count($responses) > 0) {
                return $responses[$index % count($responses)];
            }

            return $responses[count($responses) - 1] ?? $this->response;
        }

        return $this->response;
    }

    public function getResponseDefinition(): Response
    {
        return $this->response;
    }

    public function getResponseSequence(): ?ResponseSequence
    {
        return $this->responseSequence;
    }

    /**
     * @return MatcherInterface[]
     */
    public function getMatchers(): array
    {
        return $this->matchers;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function getDelay(): int
    {
        return $this->delay;
    }

    public function getCallCount(): int
    {
        return $this->callCount;
    }

    public function getRemoteId(): ?int
    {
        return $this->remoteId;
    }

    public function wasCalled(): bool
    {
        return $this->callCount > 0;
    }

    public function wasCalledTimes(int $times): bool
    {
        return $this->callCount === $times;
    }
}
