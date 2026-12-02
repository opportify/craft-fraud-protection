<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\ApiException;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\screening\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnalysisResultTest extends TestCase
{
    public function test_reads_email_and_ip_sources(): void
    {
        $result = AnalysisResult::fromArray([
            'score' => 870,
            'level' => 'high',
            'factors' => ['email:disposable-domain'],
            'sources' => [
                'email' => [
                    'emailCorrection' => 'jane.doe@gmail.com',
                    'isFormatValid' => true,
                    'emailType' => 'Disposable',
                    'isDeliverable' => 'NO',
                    'addressSignals' => ['isNoReply' => false, 'isRoleAddress' => true],
                ],
                'ip' => [
                    'connectionType' => ' Open-Proxy ',
                    'blocklisted' => ['isBlockListed' => true, 'activeReports' => 3],
                ],
                'content' => null,
            ],
        ]);

        $this->assertSame(RiskLevel::High, $result->level);
        $this->assertEquals(new EmailSignals('jane.doe@gmail.com', true, 'disposable', false, 'no', true), $result->email);
        $this->assertEquals(new IpSignals('open-proxy', true), $result->ip);
    }

    public function test_missing_sources_are_null(): void
    {
        $result = AnalysisResult::fromArray(['score' => 300, 'level' => 'low']);

        $this->assertNull($result->email);
        $this->assertNull($result->ip);
    }

    public function test_null_and_non_object_sources_are_null(): void
    {
        $this->assertNull(AnalysisResult::fromArray(['score' => 300, 'level' => 'low', 'sources' => null])->email);

        $result = AnalysisResult::fromArray(['score' => 300, 'level' => 'low', 'sources' => ['email' => null, 'ip' => 'x']]);
        $this->assertNull($result->email);
        $this->assertNull($result->ip);
    }

    public function test_unexpected_types_are_ignored(): void
    {
        $result = AnalysisResult::fromArray([
            'score' => 500,
            'level' => 'medium',
            'sources' => [
                'email' => [
                    'emailCorrection' => ['jane@gmail.com'],
                    'isFormatValid' => 'false',
                    'emailType' => 5,
                    // A boolean is not the documented string value.
                    'isDeliverable' => false,
                    'addressSignals' => 'none',
                ],
                'ip' => ['connectionType' => '', 'blocklisted' => ['isBlockListed' => 'yes']],
            ],
        ]);

        $this->assertEquals(new EmailSignals(), $result->email);
        $this->assertEquals(new IpSignals(), $result->ip);
    }

    public function test_empty_objects_give_empty_signals(): void
    {
        $result = AnalysisResult::fromArray(['score' => 500, 'level' => 'medium', 'sources' => ['email' => [], 'ip' => ['blocklisted' => null]]]);

        $this->assertEquals(new EmailSignals(), $result->email);
        $this->assertEquals(new IpSignals(), $result->ip);
    }

    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function corrections(): array
    {
        return [
            'plain address' => ['jane.doe@gmail.com', 'jane.doe@gmail.com'],
            'trimmed' => ['  jane@example.com ', 'jane@example.com'],
            'empty' => ['', null],
            'markup' => ['<b>jane</b>@example.com', null],
            'braces' => ['{suggestion}@example.com', null],
            'no domain dot' => ['jane@localhost', null],
            'spaces' => ['jane doe@example.com', null],
            'two at signs' => ['jane@doe@example.com', null],
            'too long' => [str_repeat('a', 320).'@example.com', null],
            'not a string' => [true, null],
        ];
    }

    #[DataProvider('corrections')]
    public function test_correction_is_kept_only_when_it_looks_like_an_email_address(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, EmailSignals::fromArray(['emailCorrection' => $value])?->correction);
    }

    public function test_score_and_level_are_still_required(): void
    {
        $this->expectException(ApiException::class);

        AnalysisResult::fromArray(['sources' => ['email' => ['isFormatValid' => false]]]);
    }
}
