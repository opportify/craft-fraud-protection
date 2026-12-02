<?php

namespace opportify\fraudprotection\api;

use RuntimeException;
use Throwable;

/**
 * A Fraud Protection API call that did not return a usable result.
 *
 * Messages never contain request data or the API key, so they are safe to log.
 */
final class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?string $errorCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    /**
     * The API answered with a non-2xx status.
     */
    /** Error codes that mean the plan quota is used up, whatever the HTTP status. */
    public const QUOTA_ERROR_CODES = ['QUOTA_EXCEEDED'];

    /**
     * The API answered with a non-2xx status.
     *
     * The `errorCode` is read first: the API answers an exhausted quota with
     * HTTP 403 and `QUOTA_EXCEEDED`, the same status as an invalid key
     * (`INVALID_TOKEN`), while its reference documents 402 for a quota.
     */
    public static function fromStatus(int $statusCode, ?string $errorCode): self
    {
        $reason = match (true) {
            in_array(strtoupper((string) $errorCode), self::QUOTA_ERROR_CODES, true) => 'the plan quota is exhausted',
            $statusCode === 400 => 'the request was rejected as invalid',
            $statusCode === 401, $statusCode === 403 => 'the API key was rejected; check the key in the plugin settings',
            $statusCode === 402 => 'the plan quota is exhausted',
            $statusCode === 429 => 'the rate limit was exceeded',
            $statusCode >= 500 => 'the service is temporarily unavailable',
            default => 'the API returned an unexpected status',
        };

        $message = sprintf('Fraud Protection API error: %s (HTTP %d', $reason, $statusCode);
        if ($errorCode !== null) {
            $message .= ', errorCode '.$errorCode;
        }

        return new self($message.').', $statusCode, $errorCode);
    }

    /**
     * The request did not complete (DNS, connection, timeout).
     */
    public static function transport(Throwable $previous): self
    {
        $kind = (new \ReflectionClass($previous))->getShortName();

        return new self(
            sprintf('Fraud Protection API could not be reached (%s).', $kind),
            null,
            null,
            $previous,
        );
    }

    /**
     * The API answered 2xx but the body could not be read.
     */
    public static function invalidResponse(): self
    {
        return new self('Fraud Protection API returned a response the plugin could not read.');
    }

    /**
     * Short identifier for logs and decisions, e.g. `http_429` or `transport`.
     */
    public function reasonCode(): string
    {
        if ($this->statusCode !== null) {
            return 'http_'.$this->statusCode;
        }

        return $this->getPrevious() !== null ? 'transport' : 'invalid_response';
    }
}
