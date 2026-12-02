<?php

namespace opportify\fraudprotection\web;

use Throwable;
use yii\caching\CacheInterface;

/**
 * Resolves the URL of the Opportify browser script.
 *
 * The latest version is published at {@see ScriptUrl::MANIFEST_URL}. The URL
 * it returns is used only when it is an `https://cdn.opportify.ai/f/v<x.y.z>.min.js`
 * URL of version {@see ScriptUrl::MIN_VERSION} or later, and is cached for
 * {@see ScriptUrl::TTL} seconds. When the manifest cannot be read or returns
 * anything else, the pinned {@see ScriptUrl::FALLBACK_URL} is used and cached
 * for {@see ScriptUrl::FAILURE_TTL} seconds, so a CDN problem never slows
 * down every page.
 */
final class ScriptUrl
{
    /** Manifest that names the latest script version. */
    public const MANIFEST_URL = 'https://cdn.opportify.ai/f/latest.json';

    /** Pinned script used when the manifest cannot be used. */
    public const FALLBACK_URL = 'https://cdn.opportify.ai/f/v1.6.0.min.js';

    /** Oldest script version accepted from the manifest: the first with in-flight email validation. */
    public const MIN_VERSION = '1.4.0';

    /** Only host the script may be loaded from. */
    public const HOST = 'cdn.opportify.ai';

    public const CACHE_KEY = 'opportify-fraud-protection:script-url';

    /** Seconds a URL read from the manifest is cached (2 hours). */
    public const TTL = 7200;

    /** Seconds the fallback is cached after the manifest could not be used (10 minutes). */
    public const FAILURE_TTL = 600;

    /** Seconds to wait for the manifest. */
    public const TIMEOUT = 2.0;

    /**
     * @param  callable(): string  $fetchManifest  Returns the manifest body; throws on any failure.
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private $fetchManifest,
    ) {
    }

    /**
     * The script URL: cached, else from the manifest, else the pinned fallback.
     */
    public function resolve(): string
    {
        $cached = $this->cache->get(self::CACHE_KEY);
        if (is_string($cached) && self::isAllowedUrl($cached)) {
            return $cached;
        }

        try {
            $url = self::fromManifest(($this->fetchManifest)());
        } catch (Throwable) {
            $url = null;
        }

        $this->cache->set(self::CACHE_KEY, $url ?? self::FALLBACK_URL, $url !== null ? self::TTL : self::FAILURE_TTL);

        return $url ?? self::FALLBACK_URL;
    }

    /**
     * The `scriptUrl` of a manifest body, or null when it is missing or not allowed.
     */
    public static function fromManifest(string $body): ?string
    {
        $data = json_decode($body, true);
        if (! is_array($data) || ! is_string($data['scriptUrl'] ?? null)) {
            return null;
        }

        $url = trim($data['scriptUrl']);

        return self::isAllowedUrl($url) ? $url : null;
    }

    /**
     * Whether a URL is an Opportify CDN script of a supported version.
     */
    public static function isAllowedUrl(string $url): bool
    {
        if (preg_match('#^https://([^/]+)/f/v(\d+\.\d+\.\d+)\.min\.js$#', $url, $matches) !== 1) {
            return false;
        }

        return strtolower($matches[1]) === self::HOST && version_compare($matches[2], self::MIN_VERSION, '>=');
    }
}
