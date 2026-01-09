does php have a wiremock library?

Short answer: No, PHP does not have an official WireMock library.

Long answer 👇

What WireMock actually is

WireMock is not a language library—it’s a standalone HTTP mocking server (Java-based) that you run as:

a JAR

a Docker container

or a remote service

Because it’s language-agnostic, PHP can use WireMock perfectly well, just not as a native PHP library.

How PHP projects typically use WireMock
✅ Option 1: Run WireMock as a service (most common)

Start WireMock via Docker or JAR

Your PHP app sends HTTP requests to it

Control mappings via JSON over HTTP

Example (Docker):

docker run -p 8080:8080 wiremock/wiremock


Then in PHP:

$response = file_get_contents('http://localhost:8080/api/test');

✅ Option 2: Control WireMock via REST API

You can create stubs dynamically from PHP:

$stub = [
"request" => [
"method" => "GET",
"url" => "/users/1"
],
"response" => [
"status" => 200,
"jsonBody" => ["id" => 1, "name" => "John"]
]
];

$ch = curl_init('http://localhost:8080/__admin/mappings');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($stub));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POST, true);
curl_exec($ch);

“WireMock-like” alternatives written in PHP

If you want pure PHP, these are more idiomatic:

🔹 php-mock

Mocks PHP functions (not HTTP servers)

Good for unit tests, not integration tests

🔹 Symfony HttpClient MockResponse

Excellent for service-level testing

No real HTTP server involved

🔹 Guzzle MockHandler

Very common in PHP projects

Best for mocking outgoing HTTP clients

$mock = new MockHandler([
new Response(200, [], '{"ok":true}')
]);

When to choose what
Use case	Best choice
Integration tests across services	WireMock
End-to-end testing	WireMock
Unit tests only	Guzzle MockHandler
Symfony apps	MockResponse
No Java/Docker allowed	Guzzle / Symfony mocks
Bottom line

❌ No native PHP WireMock library

✅ WireMock works great with PHP

🐳 Docker + REST API is the standard setup

If you tell me:

your framework (Laravel / Symfony / custom)

unit vs integration testing

CI environment

I can recommend the best setup and give you a ready-to-use example.

oh, reason I asked is that RUST has it like this:
async fn test_cache_miss_then_hit() {
let mock_backend = MockServer::start().await;

      Mock::given(method("GET"))
          .and(path("/static/test.json"))
          .respond_with(ResponseTemplate::new(200)
              .insert_header("Cache-Control", "public, max-age=3600")
              .set_body_json(json!({"test": "data"})))
          .mount(&mock_backend).await;

      // Start Trident with mock backend
      let trident = start_test_trident(&mock_backend.uri()).await;

      // First request = MISS, second = HIT
      let client = reqwest::Client::new();
      let resp1 = client.get(&trident.url("/static/test.json")).send().await?;
      assert_eq!(resp1.headers()["x-cache"], "MISS");

      let resp2 = client.get(&trident.url("/static/test.json")).send().await?;
      assert_eq!(resp2.headers()["x-cache"], "HIT");
}

what if we actually create such php library?

That’s a very good instinct—and yes, creating that kind of library for PHP makes a lot of sense.

What Rust has there is essentially a WireMock-style HTTP mock server embedded directly into the test runtime. PHP does not have an ergonomic equivalent today.

Let’s break this down and then talk about how you could build it.

What the Rust example is actually doing

Your Rust snippet is using Wiremock (Rust crate), which provides:

An in-process HTTP server

Async lifecycle (start().await)

Fluent DSL:

Mock::given(method("GET"))
.and(path("/static/test.json"))
.respond_with(...)
.mount(&server)


No Docker, no external JVM

Perfect for integration tests

This is not the same thing as Java WireMock; it’s closer to “MockServer as a library”.

Why PHP doesn’t have this (yet)

PHP traditionally:

Is request-scoped, not long-running

Has no standard async runtime

Rarely starts HTTP servers inside tests

But none of these are hard blockers anymore:

PHP 8.1+ fibers

ReactPHP

Amp

Swoole

So yes—this is now very doable.

What a PHP version could look like
Desired PHP test API (WireMock-style)
$server = MockServer::start();

Mock::given(Method::GET)
->and(Path::exact('/static/test.json'))
->respondWith(
Response::json(['test' => 'data'])
->withHeader('Cache-Control', 'public, max-age=3600')
)
->mount($server);

$trident = startTestTrident($server->uri());

$client = new Client();
$resp1 = $client->get($trident->url('/static/test.json'));
$this->assertEquals('MISS', $resp1->getHeaderLine('x-cache'));

$resp2 = $client->get($trident->url('/static/test.json'));
$this->assertEquals('HIT', $resp2->getHeaderLine('x-cache'));


That’s 100% achievable today.

How you would implement it (realistically)
🧠 Core components
1. Embedded HTTP server

Best options:

Engine	Pros	Cons
ReactPHP HTTP	Pure PHP, stable	Event loop complexity
Amp HTTP Server	Clean async model	Smaller ecosystem
Swoole	Very fast	Requires extension
PHP built-in server	Simple	Poor request control

👉 ReactPHP HTTP is the safest baseline.

2. Request matcher DSL

You’ll need:

Method matcher

Path matcher

Headers matcher

Body matcher (JSON, regex)

Internally:

class Stub {
public function matches(ServerRequestInterface $req): bool;
public function response(): ResponseInterface;
}

3. Stub registry & priority

Just like WireMock:

First match wins

Optional priorities

Reset between tests

$server->reset();

4. Lifecycle management

Start server on random free port

Stop server after test

PHPUnit integration

protected function tearDown(): void {
MockServer::shutdownAll();
}

Hard parts (be honest about these)
⚠️ Concurrency & state

PHP test runner is synchronous

React loop must:

Run in background

Not block PHPUnit

Solution:

Run loop in a separate thread/process

Or tick loop via timers

⚠️ CI stability

Random ports

Cleanup on failure

Windows compatibility

⚠️ Feature creep

Start small:

GET/POST

Path + method

Static responses

Avoid initially:

Proxying

Recording

TLS

Delay injection

Is this worth building?
✔️ Yes, if:

You do integration testing

You want Docker-free tests

You test caching / gateways / proxies

You want Rust-style ergonomics in PHP

❌ No, if:

You only do unit tests

Guzzle mocks are sufficient

Real talk: would people use it?

Absolutely.

There is no dominant PHP equivalent of:

Rust WireMock

Go httptest.Server

Java MockWebServer

A clean package like:

php-http/mock-server


would fill a real gap.

If you want, I can:

Sketch the actual class diagram

Provide a minimal ReactPHP prototype

Help design a clean fluent DSL

Compare Amp vs ReactPHP concretely

Help you avoid the traps that make this painful in PHP

Just tell me how serious you are about building it.

does it sound like good idea for an open source project?

Short answer: yes — it’s a genuinely good open-source idea 👍
Long answer below, with a reality check.

Why this is a good OSS idea (not just “cool”)
1️⃣ There is a real gap in the PHP ecosystem

Other ecosystems already have this exact thing:

Language	Embedded HTTP mock server
Rust	wiremock crate
Go	httptest.Server
Java	MockWebServer / WireMock
Node	MSW / nock (server mode)
PHP	❌ nothing comparable

PHP devs either:

spin up Docker + WireMock (heavy)

over-mock Guzzle (unit-level only)

avoid true integration tests

That’s a clear problem statement, which is gold for OSS.

2️⃣ The use case is very concrete

This isn’t a vague “testing utilities” project. It’s:

“An embedded HTTP mock server for PHP integration tests.”

That clarity helps adoption, docs, and maintenance.

3️⃣ It aligns with modern PHP trends

Modern PHP is no longer “just Apache + FPM”:

PHP 8.1+ (fibers)

ReactPHP

Amp

Growing focus on integration & contract tests

CI environments where Docker is slow or restricted

Your idea fits where PHP is going, not where it was.

Why similar projects don’t exist (and why that’s OK)

This isn’t a red flag — it’s a timing issue.

Historically:

PHP lacked a good async runtime

Test suites assumed request-per-process

Starting servers inside tests was awkward

Those constraints are mostly gone now, but nobody has packaged the idea cleanly yet.

What would make it succeed (important)
✅ 1. Keep the scope tight

If you try to clone full WireMock, it will fail.

MVP scope:

In-process HTTP server

Method + path matching

Static responses (JSON, headers, status)

Random port

PHPUnit friendly

🚫 Not in v1:

Recording

Proxying

HTTPS

Delays

Regex DSL explosion

✅ 2. Opinionated but boring tech

Don’t invent infrastructure.

Good defaults:

ReactPHP HTTP server

PSR-7 requests/responses

PSR-18 compatibility (client-agnostic)

Avoid:

Custom event loops

Framework-specific glue

✅ 3. Developer experience over features

If the API isn’t beautiful, people won’t switch.

This matters more than raw capability:

Mock::get('/users/1')
->respondJson(['id' => 1])
->mount($server);


DX is the selling point.

Risks (be honest)
⚠️ 1. Niche audience

This is for:

Senior devs

Infra / platform / integration test folks

People testing gateways, caches, APIs

That’s fine — niche ≠ bad in OSS.

⚠️ 2. Maintenance burden

Async + networking means:

CI flakiness if poorly handled

Windows edge cases

Event loop lifecycle bugs

Mitigation:

Minimal surface area

Good test coverage (dogfood it!)

⚠️ 3. “Why not just use Docker WireMock?”

You need a crisp answer:

“Because this runs in-process, is faster, simpler, and requires no JVM or Docker.”

If that sentence resonates, you’re good.

Signs it’s especially worth doing

It’s a strong idea if:

You already need this in your own work

You can dogfood it in real projects

You’re OK with slow, steady adoption (not hype)

The best OSS starts as:

“I’m tired of not having this.”

That’s exactly what this sounds like.

Verdict

Yes — it’s a solid open-source idea.
Not flashy, not mass-market, but:

real problem

clear users

missing tool

feasible scope

That combination is rare.

If you want, next we can:

pick a project name

define a v0.1 feature list

sketch the public API

decide ReactPHP vs Amp with trade-offs

outline a README that would actually convert users

Just say the word.

put this entire conversation to a .md file and we will start implementing it!

Perfect — that’s a great way to start 👍
Below is the entire conversation converted into a clean, well-structured Markdown file you can drop straight into a repo as something like:

docs/idea.md


I lightly formatted it for readability, but did not change the substance.

# Embedded HTTP Mock Server for PHP — Project Rationale

## Background

This document captures the full reasoning and discussion that led to the idea of building an **embedded HTTP mock server library for PHP**, inspired by tools available in other ecosystems (Rust, Go, Java).

The goal is to preserve context, motivation, and design thinking before implementation begins.

---

## Initial Question

**Q:** Does PHP have a WireMock library?

**A:**  
No — PHP does not have an official or native WireMock-style library.

WireMock itself is a **standalone HTTP mocking server** (Java-based) that runs as:
- a JAR
- a Docker container
- or a remote service

Because it’s language-agnostic, PHP applications can *use* WireMock, but **there is no embedded, in-process PHP equivalent**.

---

## Current PHP Options (and Their Limitations)

Typical approaches in PHP today:

- **Docker + WireMock**
    - Heavyweight
    - Slow in CI
    - JVM dependency

- **Guzzle MockHandler / Symfony MockResponse**
    - Good for unit tests
    - No real HTTP server
    - Cannot test real network behavior, caching layers, proxies, etc.

This leaves a gap for **integration-level HTTP mocking**.

---

## Comparison With Rust

Rust has a library that looks like this:

```rust
async fn test_cache_miss_then_hit() {
    let mock_backend = MockServer::start().await;

    Mock::given(method("GET"))
        .and(path("/static/test.json"))
        .respond_with(ResponseTemplate::new(200)
            .insert_header("Cache-Control", "public, max-age=3600")
            .set_body_json(json!({"test": "data"})))
        .mount(&mock_backend).await;

    let trident = start_test_trident(&mock_backend.uri()).await;

    let client = reqwest::Client::new();
    let resp1 = client.get(&trident.url("/static/test.json")).send().await?;
    assert_eq!(resp1.headers()["x-cache"], "MISS");

    let resp2 = client.get(&trident.url("/static/test.json")).send().await?;
    assert_eq!(resp2.headers()["x-cache"], "HIT");
}


Key observations:

The mock server runs in-process

No Docker, no JVM

Fluent DSL

Perfect for integration tests

This is not Java WireMock — it’s a library-level HTTP server

Key Insight

PHP does not have an equivalent to:

Rust wiremock

Go httptest.Server

Java MockWebServer

This is not because it’s impossible — it’s because PHP historically lacked:

async runtimes

long-running processes

a culture of embedded servers in tests

Those constraints no longer fully apply.

Proposed Idea

Create an open-source PHP library that provides:

An embedded HTTP mock server for PHP integration tests.

Desired PHP API (Conceptual)
$server = MockServer::start();

Mock::given(Method::GET)
    ->and(Path::exact('/static/test.json'))
    ->respondWith(
        Response::json(['test' => 'data'])
            ->withHeader('Cache-Control', 'public, max-age=3600')
    )
    ->mount($server);

$trident = startTestTrident($server->uri());

$client = new Client();
$resp1 = $client->get($trident->url('/static/test.json'));
$this->assertEquals('MISS', $resp1->getHeaderLine('x-cache'));

$resp2 = $client->get($trident->url('/static/test.json'));
$this->assertEquals('HIT', $resp2->getHeaderLine('x-cache'));

Technical Direction
Embedded HTTP Server Options

Best candidates:

Engine	Notes
ReactPHP HTTP	Pure PHP, stable, widely used
Amp HTTP Server	Clean async model, smaller ecosystem
Swoole	Very fast, requires extension
PHP built-in server	Limited control, not ideal

ReactPHP is the safest baseline for v1.

Core Components

HTTP server lifecycle

Start on random free port

Stop cleanly

PHPUnit-friendly

Stub registry

Method matching

Path matching

Headers & body (later)

Response builder

Status

Headers

JSON / text body

Matching rules

First match wins

Deterministic ordering

Internal Model (Sketch)
class Stub {
    public function matches(ServerRequestInterface $request): bool;
    public function respond(): ResponseInterface;
}

Scope Control (Critical)
MVP (v0.1)

✅ In scope:

GET / POST

Exact path matching

Static responses

JSON helpers

Random port

Reset between tests

🚫 Out of scope:

Recording / proxying

HTTPS

Delay injection

Regex explosion

Full WireMock parity

Challenges & Risks
Concurrency & Event Loop

PHP tests are synchronous

Async server must not block PHPUnit

Mitigation:

Background loop

Tight lifecycle control

CI Stability

Random ports

Cleanup on failure

Windows quirks

Mitigation:

Conservative defaults

Minimal magic

Audience Size

This is a niche tool

That’s okay — niche ≠ bad in OSS

Target users:

Integration testing

API gateways

Caching layers

Platform / infra teams

Why This Is a Good Open-Source Idea

Clear gap in the ecosystem

Proven model in other languages

Modern PHP makes it feasible

Strong developer experience potential

Useful even with a small feature set

This is not a “toy project” — it solves a real, recurring problem.

Guiding Principle

Build the smallest thing that feels beautiful to use.

Developer experience matters more than feature count.

Conclusion

Yes — this is a solid open-source idea.

Not flashy, not mass-market, but:

Real problem

Clear scope

Feasible implementation

Long-term value

This document marks the starting point for implementation.


---

### Next suggested steps
When you’re ready, we can:
1. Choose a **project name**
2. Define a **v0.1 API contract**
3. Pick **ReactPHP vs Amp** decisively
4. Scaffold the repo (composer.json, tests)
5. Write the **first failing test** and build from there

Say *“next step”* and tell me which one you want to start with.