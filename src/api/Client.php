<?php

namespace opportify\fraudprotection\api;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use JsonException;

/**
 * Minimal client for the Fraud Protection analyze endpoint.
 *
 * @see https://www.opportify.ai/docs/api-reference/fraud-intel/analyze-fraud
 */
final class Client
{
    public const ENDPOINT = 'https://api.opportify.ai/intel/v1/fraud/analyze';

    /** Seconds allowed to open the connection. */
    public const CONNECT_TIMEOUT = 2.0;

    public function __construct(
        private readonly ClientInterface $http,
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly float $timeout = 3.0,
        private readonly string $userAgent = 'opportify-craft-fraud-protection',
        private readonly string $endpoint = self::ENDPOINT,
    ) {
    }

    /**
     * Sends one submission for analysis.
     *
     * @param  array<string, string|array<string, string>>  $payload  Body built by {@see \opportify\fraudprotection\screening\ScreeningRequest::toPayload()}.
     *
     * @throws ApiException when the call fails or the response cannot be read.
     */
    public function analyze(array $payload): AnalysisResult
    {
        try {
            $response = $this->http->request('POST', $this->endpoint, [
                RequestOptions::HEADERS => [
                    'Accept' => 'application/json',
                    'User-Agent' => $this->userAgent,
                    'x-opportify-token' => $this->apiKey,
                ],
                RequestOptions::JSON => $payload,
                RequestOptions::TIMEOUT => $this->timeout,
                RequestOptions::CONNECT_TIMEOUT => min(self::CONNECT_TIMEOUT, $this->timeout),
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::ALLOW_REDIRECTS => false,
            ]);
        } catch (GuzzleException $e) {
            throw ApiException::transport($e);
        }

        $status = $response->getStatusCode();
        $data = self::decode((string) $response->getBody());

        if ($status < 200 || $status >= 300) {
            throw ApiException::fromStatus($status, self::errorCode($data));
        }

        if ($data === null) {
            throw ApiException::invalidResponse();
        }

        return AnalysisResult::fromArray($data);
    }

    /**
     * @return array<mixed>|null
     */
    private static function decode(string $body): ?array
    {
        if ($body === '') {
            return null;
        }

        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    /**
     * Reads `errorCode` from an error body, keeping only characters that are
     * safe to write to a log.
     *
     * @param  array<mixed>|null  $data
     */
    private static function errorCode(?array $data): ?string
    {
        $code = $data['errorCode'] ?? null;
        if (! is_string($code)) {
            return null;
        }

        $code = (string) preg_replace('/[^A-Za-z0-9_.\-]/', '', $code);

        return $code === '' ? null : substr($code, 0, 64);
    }
}
