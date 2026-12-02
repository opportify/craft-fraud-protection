<?php

namespace opportify\fraudprotection\tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use opportify\fraudprotection\api\ApiException;
use opportify\fraudprotection\api\Client;
use opportify\fraudprotection\screening\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class ClientTest extends TestCase
{
    private const API_KEY = 'test-key-placeholder';

    /** @var array<mixed>|\ArrayAccess<int, mixed> Guzzle history entries: ['request' => RequestInterface, 'options' => array]. */
    private array|\ArrayAccess $history = [];

    /**
     * @param  list<Response|\Throwable>  $responses
     */
    private function client(array $responses, float $timeout = 3.0): Client
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Client(new GuzzleClient(['handler' => $stack]), self::API_KEY, $timeout, 'test-agent');
    }

    /**
     * @return array{RequestInterface, array<mixed>}
     */
    private function sent(): array
    {
        $this->assertFalse(isset($this->history[1]), 'Exactly one request is sent.');
        $entry = $this->history[0] ?? null;
        $this->assertIsArray($entry);
        $this->assertInstanceOf(RequestInterface::class, $entry['request']);
        $this->assertIsArray($entry['options']);

        return [$entry['request'], $entry['options']];
    }

    public function test_posts_json_with_api_key_header_and_timeouts(): void
    {
        $client = $this->client([new Response(200, [], (string) json_encode([
            'score' => 870,
            'level' => 'high',
            'factors' => ['email:disposable', 'ip:datacenter'],
        ]))], 4.0);

        $result = $client->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);

        $this->assertSame(870, $result->score);
        $this->assertSame(RiskLevel::High, $result->level);
        $this->assertSame(['email:disposable', 'ip:datacenter'], $result->factors);

        [$request, $options] = $this->sent();

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(Client::ENDPOINT, (string) $request->getUri());
        $this->assertSame(self::API_KEY, $request->getHeaderLine('x-opportify-token'));
        $this->assertSame('test-agent', $request->getHeaderLine('User-Agent'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('', $request->getUri()->getQuery(), 'Nothing may be sent in the query string.');
        $this->assertSame(
            ['email' => 'jane@example.com', 'submissionType' => 'registration'],
            json_decode((string) $request->getBody(), true),
        );
        $this->assertSame(4.0, $options['timeout']);
        $this->assertSame(2.0, $options['connect_timeout']);
    }

    public function test_connect_timeout_never_exceeds_timeout(): void
    {
        $client = $this->client([new Response(200, [], '{"score":300,"level":"low","factors":[]}')], 1.0);

        $client->analyze(['userIp' => '203.0.113.10', 'submissionType' => 'contactForm']);

        $this->assertSame(1.0, $this->sent()[1]['connect_timeout']);
    }

    /**
     * @return iterable<string, array{int, string, string, string|null}>
     */
    public static function errorResponses(): iterable
    {
        yield 'bad request' => [400, '{"errorCode":"INVALID_REQUEST","errorMessage":"email is invalid"}', 'http_400', 'INVALID_REQUEST'];
        yield 'invalid key' => [403, '{"errorCode":"INVALID_TOKEN"}', 'http_403', 'INVALID_TOKEN'];
        yield 'quota' => [402, '{"errorCode":"QUOTA_EXCEEDED"}', 'http_402', 'QUOTA_EXCEEDED'];
        yield 'quota answered with 403' => [403, '{"errorCode":"QUOTA_EXCEEDED","errorMessage":"The account has exceeded its allocated quota."}', 'http_403', 'QUOTA_EXCEEDED'];
        yield 'rate limit' => [429, '{"errorCode":"TOO_MANY_REQUESTS"}', 'http_429', 'TOO_MANY_REQUESTS'];
        yield 'server error without body' => [500, '', 'http_500', null];
        yield 'gateway html' => [502, '<html>Bad gateway</html>', 'http_502', null];
        yield 'unsafe error code is sanitised' => [400, '{"errorCode":"BAD\nCODE <x>"}', 'http_400', 'BADCODEx'];
    }

    #[DataProvider('errorResponses')]
    public function test_error_statuses_throw_api_exception(int $status, string $body, string $reason, ?string $errorCode): void
    {
        $client = $this->client([new Response($status, [], $body)]);

        try {
            $client->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame($status, $e->statusCode);
            $this->assertSame($errorCode, $e->errorCode);
            $this->assertSame($reason, $e->reasonCode());
            $this->assertStringNotContainsString('jane@example.com', $e->getMessage());
            $this->assertStringNotContainsString(self::API_KEY, $e->getMessage());
            $this->assertStringNotContainsString('email is invalid', $e->getMessage(), 'API messages are not copied into logs.');
        }
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function errorMessages(): iterable
    {
        // What the API answers for an exhausted quota (observed 2026-12-02).
        yield 'quota, 403' => [403, '{"errorCode":"QUOTA_EXCEEDED"}', 'Fraud Protection API error: the plan quota is exhausted (HTTP 403, errorCode QUOTA_EXCEEDED).'];
        // What the API reference documents for a quota.
        yield 'quota, 402' => [402, '{"errorCode":"QUOTA_EXCEEDED"}', 'Fraud Protection API error: the plan quota is exhausted (HTTP 402, errorCode QUOTA_EXCEEDED).'];
        yield 'quota, 402 without a code' => [402, '', 'Fraud Protection API error: the plan quota is exhausted (HTTP 402).'];
        yield 'invalid key, 403' => [403, '{"errorCode":"INVALID_TOKEN"}', 'Fraud Protection API error: the API key was rejected; check the key in the plugin settings (HTTP 403, errorCode INVALID_TOKEN).'];
        yield 'lowercase quota code' => [403, '{"errorCode":"quota_exceeded"}', 'Fraud Protection API error: the plan quota is exhausted (HTTP 403, errorCode quota_exceeded).'];
    }

    #[DataProvider('errorMessages')]
    public function test_quota_is_told_apart_from_a_rejected_key(int $status, string $body, string $message): void
    {
        $client = $this->client([new Response($status, [], $body)]);

        try {
            $client->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function test_connection_failure_throws_transport_exception(): void
    {
        $client = $this->client([
            new ConnectException('cURL error 28: Operation timed out', new Request('POST', Client::ENDPOINT)),
        ]);

        try {
            $client->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertNull($e->statusCode);
            $this->assertSame('transport', $e->reasonCode());
            $this->assertSame('Fraud Protection API could not be reached (ConnectException).', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableBodies(): iterable
    {
        yield 'empty' => [''];
        yield 'not json' => ['ok'];
        yield 'missing level' => ['{"score":500}'];
        yield 'unknown level' => ['{"score":500,"level":"extreme"}'];
        yield 'non-numeric score' => ['{"score":"high","level":"high"}'];
    }

    #[DataProvider('unreadableBodies')]
    public function test_unreadable_success_body_throws_invalid_response(string $body): void
    {
        $client = $this->client([new Response(200, [], $body)]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('could not read');

        $client->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);
    }

    public function test_factor_codes_are_sanitised(): void
    {
        $client = $this->client([new Response(200, [], (string) json_encode([
            'score' => 600,
            'level' => 'medium',
            'factors' => ['email:free-provider', "bad\ncode", 42, ''],
        ]))]);

        $this->assertSame(['email:free-provider', 'badcode'], $client->analyze(['userIp' => '203.0.113.10'])->factors);
    }
}
