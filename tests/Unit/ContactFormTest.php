<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\contactform\events\SendEvent;
use craft\contactform\Mailer;
use craft\contactform\models\Submission;
use opportify\fraudprotection\integrations\ContactForm;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\TestCase;
use yii\base\Event;

final class ContactFormTest extends TestCase
{
    use UsesFakeApp;

    private static function sendEvent(): SendEvent
    {
        $submission = new Submission();
        $submission->fromEmail = 'jane.doe@example.com';
        $submission->fromName = 'Jane Doe';
        $submission->subject = 'Pricing question';
        $submission->message = ['body' => 'Hello there', 'Company' => 'Acme'];

        return new SendEvent(['submission' => $submission]);
    }

    public function test_registers_on_contact_form_send(): void
    {
        ContactForm::register();

        $this->assertTrue(Event::hasHandlers(Mailer::class, Mailer::EVENT_BEFORE_SEND));
    }

    public function test_maps_the_submission(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(new Settings(), $screening);
        $event = self::sendEvent();

        ContactForm::handleBeforeSend($event);

        $this->assertFalse($event->isSpam);
        $this->assertSame('contact-form', $screening->calls[0]['source']);
        $payload = $screening->onlyPayload();
        $this->assertSame('jane.doe@example.com', $payload['email']);
        $this->assertSame('Jane Doe', $payload['fullName']);
        $this->assertSame('Pricing question', $payload['subject']);
        $this->assertSame("Hello there\nAcme", $payload['message']);
        $this->assertSame('contactForm', $payload['submissionType']);
    }

    public function test_a_blocked_submission_is_marked_as_spam(): void
    {
        $this->installPlugin(new Settings(), FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true));
        $event = self::sendEvent();

        ContactForm::handleBeforeSend($event);

        $this->assertTrue($event->isSpam);
    }

    public function test_non_string_values_are_not_sent(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(new Settings(), $screening);
        $event = self::sendEvent();
        $event->submission->fromEmail = null;
        $event->submission->fromName = null;
        $event->submission->subject = null;

        ContactForm::handleBeforeSend($event);

        $payload = $screening->onlyPayload();
        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('fullName', $payload);
        $this->assertArrayNotHasKey('subject', $payload);
    }

    public function test_spam_already_caught_is_not_screened(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);
        $event = self::sendEvent();
        $event->isSpam = true;

        ContactForm::handleBeforeSend($event);

        $this->assertSame([], $screening->calls);
    }

    public function test_setting_off_skips_screening(): void
    {
        $settings = new Settings();
        $settings->screenContactForm = false;
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin($settings, $screening);
        $event = self::sendEvent();

        ContactForm::handleBeforeSend($event);

        $this->assertFalse($event->isSpam);
        $this->assertSame([], $screening->calls);
    }
}
