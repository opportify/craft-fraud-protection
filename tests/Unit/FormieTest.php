<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\web\AssetManager;
use opportify\fraudprotection\integrations\formie\OpportifyCaptcha;
use opportify\fraudprotection\integrations\formie\SubmissionMapper;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use verbb\formie\base\Field;
use verbb\formie\elements\Submission;
use verbb\formie\fields\Email;
use verbb\formie\fields\MultiLineText;
use verbb\formie\fields\SingleLineText;

final class FormieTest extends TestCase
{
    use UsesFakeApp;

    /**
     * A Formie field of the given class, built without Craft's field service.
     *
     * @param  class-string<Field>  $class
     */
    private static function field(string $class, ?string $handle): Field
    {
        $field = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $field->handle = $handle;

        return $field;
    }

    private function submission(): Submission&MockObject
    {
        $values = [
            'email' => 'jane.doe@example.com',
            'company' => 'Acme',
            'comments' => 'Hello there',
        ];

        $submission = $this->createMock(Submission::class);
        $submission->method('getFields')->willReturn([
            self::field(Email::class, 'email'),
            self::field(SingleLineText::class, 'company'),
            self::field(MultiLineText::class, 'comments'),
            self::field(SingleLineText::class, null),
        ]);
        $submission->method('getFieldValue')->willReturnCallback(static fn (string $handle): mixed => $values[$handle] ?? null);

        return $submission;
    }

    private static function captcha(): OpportifyCaptcha
    {
        return (new \ReflectionClass(OpportifyCaptcha::class))->newInstanceWithoutConstructor();
    }

    public function test_reads_fields_by_type_and_handle(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);

        SubmissionMapper::fill($request, $this->submission());

        $this->assertSame([
            'email' => 'jane.doe@example.com',
            'companyName' => 'Acme',
            'message' => 'Hello there',
            'submissionType' => 'contactForm',
        ], $request->toPayload());
    }

    public function test_allows_a_submission_below_the_risk_level(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Medium, 600, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);
        $captcha = self::captcha();

        $this->assertTrue($captcha->validateSubmission($this->submission()));
        $this->assertNull($captcha->spamReason);
        $this->assertSame('formie', $screening->calls[0]['source']);
        $this->assertSame('jane.doe@example.com', $screening->onlyPayload()['email']);
    }

    public function test_marks_a_blocked_submission_as_spam_with_the_level_and_score(): void
    {
        $this->installPlugin(new Settings(), FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true));
        $captcha = self::captcha();

        $this->assertFalse($captcha->validateSubmission($this->submission()));
        $this->assertSame('Opportify Fraud Protection: risk level highest (score 950).', $captcha->spamReason);
    }

    public function test_api_errors_let_the_submission_through(): void
    {
        $screening = FakeScreening::unreachable();
        $screening->blockingEnabled = true;
        $this->installPlugin(new Settings(), $screening);

        $this->assertTrue(self::captcha()->validateSubmission($this->submission()));
    }

    public function test_settings_are_valid_only_with_an_api_key(): void
    {
        $settings = new Settings();
        $this->installPlugin($settings);
        $captcha = self::captcha();

        $this->assertFalse($captcha->hasValidSettings());

        $settings->apiKey = 'test-key-placeholder';
        $this->assertTrue($captcha->hasValidSettings());
    }

    public function test_describes_itself_in_formie(): void
    {
        $assets = $this->createMock(AssetManager::class);
        $assets->method('getPublishedUrl')->with('@opportify/fraudprotection/icon.svg', true)->willReturn('/cpresources/abc/icon.svg');
        $this->app->assetManager = $assets;
        $captcha = self::captcha();

        $this->assertSame('Opportify Fraud Protection', OpportifyCaptcha::displayName());
        $this->assertSame('Opportify Fraud Protection', $captcha->getName());
        $this->assertStringContainsString('plugin settings', $captcha->getDescription());
        $this->assertSame('/cpresources/abc/icon.svg', $captcha->getIconUrl());
        $this->assertSame('', $captcha->getCpIconPath());
        $this->assertSame('opportifyFraudProtection', $captcha->handle);
    }
}
