<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\tests\Support\LoadsYii;
use opportify\fraudprotection\web\ScriptUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use yii\caching\ArrayCache;

final class ScriptUrlTest extends TestCase
{
    use LoadsYii;

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function manifests(): array
    {
        return [
            'latest' => ['{"version":"1.6.0","scriptUrl":"https://cdn.opportify.ai/f/v1.6.0.min.js"}', 'https://cdn.opportify.ai/f/v1.6.0.min.js'],
            'first with email validation' => ['{"scriptUrl":"https://cdn.opportify.ai/f/v1.4.0.min.js"}', 'https://cdn.opportify.ai/f/v1.4.0.min.js'],
            'newer major' => ['{"scriptUrl":"https://cdn.opportify.ai/f/v2.0.10.min.js"}', 'https://cdn.opportify.ai/f/v2.0.10.min.js'],
            'too old for email validation' => ['{"scriptUrl":"https://cdn.opportify.ai/f/v1.3.13.min.js"}', null],
            'other host' => ['{"scriptUrl":"https://cdn.example.com/f/v1.6.0.min.js"}', null],
            'look-alike host' => ['{"scriptUrl":"https://cdn.opportify.ai.example.com/f/v1.6.0.min.js"}', null],
            'credentials in host' => ['{"scriptUrl":"https://cdn.opportify.ai@example.com/f/v1.6.0.min.js"}', null],
            'http' => ['{"scriptUrl":"http://cdn.opportify.ai/f/v1.6.0.min.js"}', null],
            'other path' => ['{"scriptUrl":"https://cdn.opportify.ai/x/v1.6.0.min.js"}', null],
            'query string' => ['{"scriptUrl":"https://cdn.opportify.ai/f/v1.6.0.min.js?x=1"}', null],
            'missing' => ['{"version":"1.6.0"}', null],
            'not a string' => ['{"scriptUrl":["https://cdn.opportify.ai/f/v1.6.0.min.js"]}', null],
            'not json' => ['<html>', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('manifests')]
    public function test_reads_only_allowed_urls_from_the_manifest(string $body, ?string $expected): void
    {
        $this->assertSame($expected, ScriptUrl::fromManifest($body));
    }

    public function test_fallback_is_an_allowed_url(): void
    {
        $this->assertTrue(ScriptUrl::isAllowedUrl(ScriptUrl::FALLBACK_URL));
    }

    public function test_resolves_from_the_manifest_and_caches_it(): void
    {
        $cache = new ArrayCache();
        $fetches = 0;
        $resolver = new ScriptUrl($cache, function () use (&$fetches): string {
            $fetches++;

            return '{"scriptUrl":"https://cdn.opportify.ai/f/v1.7.0.min.js"}';
        });

        $first = $resolver->resolve();
        $second = $resolver->resolve();
        $this->assertSame('https://cdn.opportify.ai/f/v1.7.0.min.js', $first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $fetches);
        $this->assertSame('https://cdn.opportify.ai/f/v1.7.0.min.js', $cache->get(ScriptUrl::CACHE_KEY));
    }

    public function test_falls_back_when_the_manifest_cannot_be_fetched(): void
    {
        $cache = new ArrayCache();
        $fetches = 0;
        $resolver = new ScriptUrl($cache, function () use (&$fetches): string {
            $fetches++;

            throw new RuntimeException('timeout');
        });

        $first = $resolver->resolve();
        // The fallback is cached too, so a CDN problem does not slow every page.
        $second = $resolver->resolve();
        $this->assertSame(ScriptUrl::FALLBACK_URL, $first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $fetches);
    }

    public function test_falls_back_when_the_manifest_names_another_host(): void
    {
        $resolver = new ScriptUrl(new ArrayCache(), static fn (): string => '{"scriptUrl":"https://evil.example.com/f/v9.9.9.min.js"}');

        $this->assertSame(ScriptUrl::FALLBACK_URL, $resolver->resolve());
    }

    public function test_ignores_a_cached_value_that_is_not_allowed(): void
    {
        $cache = new ArrayCache();
        $cache->set(ScriptUrl::CACHE_KEY, 'https://evil.example.com/f/v9.9.9.min.js');
        $resolver = new ScriptUrl($cache, static fn (): string => '{"scriptUrl":"https://cdn.opportify.ai/f/v1.6.0.min.js"}');

        $this->assertSame('https://cdn.opportify.ai/f/v1.6.0.min.js', $resolver->resolve());
    }
}
