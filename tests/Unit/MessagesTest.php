<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\Outcome;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\Situation;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\LoadsYii;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessagesTest extends TestCase
{
    use LoadsYii;

    /** The default texts, exactly as published. */
    private const DEFAULTS = [
        'email_correction' => 'Did you mean {suggestion}? Please confirm your email address.',
        'email_invalid' => 'The email address provided does not look valid. Please review it.',
        'email_disposable' => 'Temporary or disposable email addresses are not accepted. Please use a permanent email address.',
        'email_noreply' => 'This address cannot receive replies. Please use an email address you can check.',
        'email_undeliverable' => 'We could not confirm this email address with the provider. Could you double-check it?',
        'email_role' => 'This looks like a shared inbox. For your account, please use a personal email address.',
        'network_high_risk' => 'The connection you are using was flagged as high risk. Please switch to your regular internet connection to continue.',
        'network_blocklisted' => 'Your connection was flagged for suspicious activity. Please try a different network or contact support.',
        'network_unverified' => 'We could not verify your connection. Please try again from a standard home or office network.',
        'generic' => "We couldn't verify some of the details you entered. Please check them and try again.",
    ];

    public function test_default_texts(): void
    {
        $this->assertSame(self::DEFAULTS, Settings::DEFAULT_MESSAGES);

        $settings = new Settings();
        foreach (Situation::cases() as $situation) {
            $this->assertSame(self::DEFAULTS[$situation->value], $settings->getMessage($situation), $situation->value);
        }
    }

    public function test_every_situation_has_a_setting(): void
    {
        $settings = new Settings();
        foreach (Situation::cases() as $situation) {
            $attribute = Settings::MESSAGE_ATTRIBUTES[$situation->value];
            $this->assertTrue($settings->hasProperty($attribute), $attribute);
        }

        $this->assertSame('blockedMessage', Settings::MESSAGE_ATTRIBUTES['generic']);
    }

    public function test_custom_text_and_empty_fallback(): void
    {
        $settings = new Settings();
        $settings->emailRoleMessage = '  Please use your own address.  ';
        $settings->blockedMessage = 'We could not process your request.';
        $settings->networkUnverifiedMessage = '   ';

        $this->assertSame('Please use your own address.', $settings->getMessage(Situation::EmailRole));
        $this->assertSame('We could not process your request.', $settings->getMessage(Situation::Generic));
        $this->assertSame(self::DEFAULTS['network_unverified'], $settings->getMessage(Situation::NetworkUnverified));
    }

    /**
     * @return array<string, array{Situation|null, string}>
     */
    public static function decisions(): array
    {
        return [
            'correction' => [Situation::EmailCorrection, 'Did you mean jane.doe@gmail.com? Please confirm your email address.'],
            'invalid' => [Situation::EmailInvalid, self::DEFAULTS['email_invalid']],
            'disposable' => [Situation::EmailDisposable, self::DEFAULTS['email_disposable']],
            'no-reply' => [Situation::EmailNoReply, self::DEFAULTS['email_noreply']],
            'undeliverable' => [Situation::EmailUndeliverable, self::DEFAULTS['email_undeliverable']],
            'role' => [Situation::EmailRole, self::DEFAULTS['email_role']],
            'high risk network' => [Situation::NetworkHighRisk, self::DEFAULTS['network_high_risk']],
            'blocklisted' => [Situation::NetworkBlocklisted, self::DEFAULTS['network_blocklisted']],
            'unverified' => [Situation::NetworkUnverified, self::DEFAULTS['network_unverified']],
            'generic' => [Situation::Generic, self::DEFAULTS['generic']],
            'no situation' => [null, self::DEFAULTS['generic']],
        ];
    }

    #[DataProvider('decisions')]
    public function test_message_for_each_situation(?Situation $situation, string $expected): void
    {
        $screening = new FakeScreening();
        $screening->settings = new Settings();
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(correction: 'jane.doe@gmail.com'), new IpSignals('tor'));

        $decision = new Decision(Outcome::Blocked, $result, null, $situation);

        $this->assertSame($expected, $screening->getMessage($decision));
        $this->assertSame($situation?->isEmail() ?? false, $screening->isEmailMessage($decision));
    }

    public function test_messages_are_translated_before_the_suggestion_is_added(): void
    {
        $screening = new FakeScreening();
        $screening->settings = new Settings();
        $decision = new Decision(Outcome::Blocked, new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(correction: 'jane@gmail.com')), null, Situation::EmailCorrection);

        $screening->getMessage($decision);

        $this->assertSame([self::DEFAULTS['email_correction']], $screening->translated);
    }

    public function test_correction_without_a_suggestion_uses_the_generic_message(): void
    {
        $screening = new FakeScreening();
        $screening->settings = new Settings();

        $this->assertSame(self::DEFAULTS['generic'], $screening->getMessage(new Decision(Outcome::Blocked, null, null, Situation::EmailCorrection)));
        $this->assertSame(self::DEFAULTS['generic'], $screening->getSituationMessage(Situation::EmailCorrection, ''));
    }

    public function test_generic_message_is_the_blocked_message(): void
    {
        $screening = new FakeScreening();

        $this->assertSame(FakeScreening::BLOCKED_MESSAGE, $screening->getBlockedMessage());
        $this->assertSame(FakeScreening::BLOCKED_MESSAGE, $screening->getMessage(Decision::error('http_500')));
    }

    public function test_messages_never_contain_risk_details(): void
    {
        foreach (self::DEFAULTS as $key => $message) {
            $this->assertDoesNotMatchRegularExpression('/fraud|score|level|factor|\d{3}/i', $message, $key);
        }
    }
}
