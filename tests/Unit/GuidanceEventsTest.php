<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\contactform\events\SendEvent;
use craft\contactform\models\Submission as ContactFormSubmission;
use craft\elements\User;
use craft\web\Request;
use craft\web\User as WebUser;
use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\integrations\ContactForm;
use opportify\fraudprotection\integrations\formie\OpportifyCaptcha;
use opportify\fraudprotection\integrations\Freeform;
use opportify\fraudprotection\integrations\UserRegistration;
use opportify\fraudprotection\integrations\WheelForm;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\Outcome;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Library\Collections\FieldCollection;
use verbb\formie\elements\Form as FormieForm;
use verbb\formie\elements\Submission as FormieSubmission;
use verbb\formie\fields\Email;
use verbb\formie\fields\SingleLineText;
use verbb\formie\Formie;
use verbb\formie\services\Integrations;
use wheelform\db\FormField;
use wheelform\db\MessageValue;
use wheelform\events\MessageEvent;
use yii\base\Event;
use yii\base\Model;
use yii\base\ModelEvent;
use yii\db\ActiveQuery;

/**
 * Where each integration shows the most specific message: email messages on
 * the email field, other messages at form level (or as spam where the form
 * builder handles blocks that way).
 */
final class GuidanceEventsTest extends TestCase
{
    use UsesFakeApp;

    private const CORRECTION = 'Did you mean jane.doe@gmail.com? Please confirm your email address.';

    private static function emailProblem(): FakeScreening
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(correction: 'jane.doe@gmail.com'));

        return FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);
    }

    private static function networkProblem(): FakeScreening
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(formatValid: true), new IpSignals('tor'));

        return FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);
    }

    protected function tearDown(): void
    {
        Formie::$plugin = null;
        parent::tearDown();
    }

    // Registration ---------------------------------------------------------

    public function test_registration_shows_the_specific_message_on_the_email_field(): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsSiteRequest')->willReturn(true);
        $request->method('getActionSegments')->willReturn(['users', 'save-user']);
        $this->app->request = $request;
        $webUser = $this->createMock(WebUser::class);
        $webUser->method('getIsGuest')->willReturn(true);
        $this->app->user = $webUser;
        $this->installPlugin(new Settings(), self::emailProblem());

        $user = $this->createMock(User::class);
        $user->id = null;
        $user->email = 'jane.doe@gmial.com';
        $user->expects($this->once())->method('addError')->with('email', self::CORRECTION);
        $event = new ModelEvent(['sender' => $user]);

        UserRegistration::handleBeforeValidate($event);

        $this->assertFalse($event->isValid);
    }

    // Freeform -------------------------------------------------------------

    /**
     * @return array{Form&MockObject, FieldInterface&MockObject}
     */
    private function freeform(bool $layoutFindsEmailField = true): array
    {
        $email = $this->createMock(FieldInterface::class);
        $email->method('getType')->willReturn('email');
        $email->method('getHandle')->willReturn('email');
        $email->method('getValue')->willReturn('jane.doe@gmial.com');

        $layout = $this->createMock(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection([$email]));
        $layout->method('getField')->willReturn($layoutFindsEmailField ? $email : null);

        $form = $this->createMock(Form::class);
        $form->method('isValid')->willReturn(true);
        $form->method('hasErrors')->willReturn(false);
        $form->method('isLastPage')->willReturn(true);
        $form->method('isMarkedAsSpam')->willReturn(false);
        $form->method('getLayout')->willReturn($layout);

        return [$form, $email];
    }

    public function test_freeform_email_message_goes_on_the_email_field(): void
    {
        $this->installPlugin(new Settings(), self::emailProblem());
        [$form, $email] = $this->freeform();
        $email->expects($this->once())->method('addError')->with(self::CORRECTION);
        $form->expects($this->never())->method('addError');
        $event = new ValidationEvent($form);

        Freeform::handleAfterValidate($event);

        $this->assertFalse($event->getValidationOverride());
    }

    public function test_freeform_email_message_is_a_form_error_when_the_field_is_not_found(): void
    {
        $this->installPlugin(new Settings(), self::emailProblem());
        [$form] = $this->freeform(false);
        $form->expects($this->once())->method('addError')->with(self::CORRECTION);

        Freeform::handleAfterValidate(new ValidationEvent($form));
    }

    public function test_freeform_network_message_is_a_form_error(): void
    {
        $this->installPlugin(new Settings(), self::networkProblem());
        [$form, $email] = $this->freeform();
        $email->expects($this->never())->method('addError');
        $form->expects($this->once())->method('addError')->with(Settings::DEFAULT_MESSAGES['network_high_risk']);

        Freeform::handleAfterValidate(new ValidationEvent($form));
    }

    // Wheel Form -----------------------------------------------------------

    private function wheelFormEvent(): MessageEvent
    {
        $field = $this->createMock(FormField::class);
        $field->method('getAttribute')->willReturnMap([['type', 'email'], ['name', 'your_email']]);
        $query = $this->createMock(ActiveQuery::class);
        $query->method('one')->willReturn($field);
        $value = $this->createMock(MessageValue::class);
        $value->method('getField')->willReturn($query);
        $value->method('getAttribute')->willReturnMap([['value', 'jane.doe@gmial.com']]);

        $event = new MessageEvent();
        $event->message = [$value];

        return $event;
    }

    public function test_wheel_form_email_message_goes_under_the_email_field_name(): void
    {
        $this->installPlugin(new Settings(), self::emailProblem());
        $event = $this->wheelFormEvent();

        WheelForm::handleAfterValidate($event);

        $this->assertSame(['your_email' => [self::CORRECTION]], $event->errors);
    }

    public function test_wheel_form_network_message_is_a_form_error(): void
    {
        $this->installPlugin(new Settings(), self::networkProblem());
        $event = $this->wheelFormEvent();

        WheelForm::handleAfterValidate($event);

        $this->assertSame([WheelForm::ERROR_KEY => [Settings::DEFAULT_MESSAGES['network_high_risk']]], $event->errors);
    }

    // Contact Form ---------------------------------------------------------

    private static function contactSubmission(): ContactFormSubmission
    {
        $submission = new ContactFormSubmission();
        $submission->fromName = 'Jane Doe';
        $submission->fromEmail = 'jane.doe@gmial.com';
        $submission->subject = 'Hello';
        $submission->message = 'Hello there';

        return $submission;
    }

    public function test_contact_form_listens_for_validation_and_sending(): void
    {
        ContactForm::register();

        $this->assertTrue(Event::hasHandlers(ContactFormSubmission::class, Model::EVENT_AFTER_VALIDATE));
    }

    public function test_contact_form_email_problem_is_a_field_error_and_not_spam(): void
    {
        $screening = self::emailProblem();
        $this->installPlugin(new Settings(), $screening);
        $submission = self::contactSubmission();

        ContactForm::handleAfterValidate(new Event(['sender' => $submission]));

        $this->assertSame([ContactForm::EMAIL_FIELD => [self::CORRECTION]], $submission->getErrors());

        // A send without validation still treats the blocked submission as spam, with one API call.
        $send = new SendEvent(['submission' => $submission]);
        ContactForm::handleBeforeSend($send);
        $this->assertTrue($send->isSpam);
        $this->assertCount(1, $screening->calls);
    }

    public function test_contact_form_other_blocks_stay_spam_without_a_field_error(): void
    {
        $screening = self::networkProblem();
        $this->installPlugin(new Settings(), $screening);
        $submission = self::contactSubmission();

        ContactForm::handleAfterValidate(new Event(['sender' => $submission]));
        $this->assertSame([], $submission->getErrors());

        $send = new SendEvent(['submission' => $submission]);
        ContactForm::handleBeforeSend($send);
        $this->assertTrue($send->isSpam);
        $this->assertCount(1, $screening->calls);
    }

    public function test_contact_form_skips_invalid_submissions_and_other_senders(): void
    {
        $screening = self::emailProblem();
        $this->installPlugin(new Settings(), $screening);
        $submission = self::contactSubmission();
        $submission->addError('fromName', 'Name is required.');

        ContactForm::handleAfterValidate(new Event(['sender' => $submission]));
        ContactForm::handleAfterValidate(new Event(['sender' => new \stdClass()]));

        $this->assertSame([], $screening->calls);
    }

    public function test_contact_form_setting_off_skips_both_events(): void
    {
        $settings = new Settings();
        $settings->screenContactForm = false;
        $screening = self::emailProblem();
        $this->installPlugin($settings, $screening);
        $submission = self::contactSubmission();

        ContactForm::handleAfterValidate(new Event(['sender' => $submission]));
        $send = new SendEvent(['submission' => $submission]);
        ContactForm::handleBeforeSend($send);

        $this->assertFalse($send->isSpam);
        $this->assertSame([], $submission->getErrors());
        $this->assertSame([], $screening->calls);
    }

    public function test_contact_form_email_error_only_for_blocked_email_situations(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);

        $decision = ContactForm::decide(new Settings(), $screening, self::contactSubmission());

        $this->assertNotNull($decision);
        $this->assertSame(Outcome::Allowed, $decision->outcome);
        $this->assertNull(ContactForm::emailError($screening, $decision));
    }

    // Formie ---------------------------------------------------------------

    /**
     * @param  list<object>  $captchas  Captchas enabled for the form.
     */
    private function formieSubmission(array $captchas): FormieSubmission&MockObject
    {
        $email = (new \ReflectionClass(Email::class))->newInstanceWithoutConstructor();
        $email->handle = 'emailAddress';
        $text = (new \ReflectionClass(SingleLineText::class))->newInstanceWithoutConstructor();
        $text->handle = 'company';
        $values = ['emailAddress' => 'jane.doe@gmial.com', 'company' => 'Acme'];

        $submission = $this->createMock(FormieSubmission::class);
        $submission->method('getFields')->willReturn([$text, $email]);
        $submission->method('getFieldValue')->willReturnCallback(static fn (string $handle): mixed => $values[$handle] ?? null);
        $submission->method('getForm')->willReturn($this->createMock(FormieForm::class));

        $integrations = $this->createMock(Integrations::class);
        $integrations->method('getAllEnabledCaptchasForForm')->willReturn($captchas);
        $formie = $this->createMock(Formie::class);
        $formie->method('getIntegrations')->willReturn($integrations);
        Formie::$plugin = $formie;

        return $submission;
    }

    private static function captcha(): OpportifyCaptcha
    {
        return (new \ReflectionClass(OpportifyCaptcha::class))->newInstanceWithoutConstructor();
    }

    public function test_formie_listens_for_submission_validation(): void
    {
        OpportifyCaptcha::registerValidation();

        $this->assertTrue(Event::hasHandlers(FormieSubmission::class, FormieSubmission::EVENT_AFTER_VALIDATE));
    }

    public function test_formie_email_problem_is_an_error_on_the_email_field(): void
    {
        $screening = self::emailProblem();
        $this->installPlugin(new Settings(), $screening);
        $submission = $this->formieSubmission([self::captcha()]);
        $submission->expects($this->once())->method('addError')->with('field:emailAddress', self::CORRECTION);

        OpportifyCaptcha::handleAfterValidate(new Event(['sender' => $submission]));

        // The captcha reuses the decision: one API call.
        self::captcha()->validateSubmission($submission);
        $this->assertCount(1, $screening->calls);
    }

    public function test_formie_other_blocks_are_left_to_the_captcha(): void
    {
        $screening = self::networkProblem();
        $this->installPlugin(new Settings(), $screening);
        $submission = $this->formieSubmission([self::captcha()]);
        $submission->expects($this->never())->method('addError');

        OpportifyCaptcha::handleAfterValidate(new Event(['sender' => $submission]));
        $captcha = self::captcha();

        $this->assertFalse($captcha->validateSubmission($submission));
        $this->assertCount(1, $screening->calls);
    }

    public function test_formie_skips_forms_without_the_captcha_and_non_visitor_requests(): void
    {
        $screening = self::emailProblem();
        $this->installPlugin(new Settings(), $screening);

        OpportifyCaptcha::handleAfterValidate(new Event(['sender' => $this->formieSubmission([])]));
        $withoutCaptcha = count($screening->calls);

        $screening->visitorRequest = false;
        OpportifyCaptcha::handleAfterValidate(new Event(['sender' => $this->formieSubmission([self::captcha()])]));

        $this->assertSame(0, $withoutCaptcha);
        $this->assertCount(0, $screening->calls);
    }

    public function test_formie_skips_partial_invalid_and_spam_submissions(): void
    {
        $screening = self::emailProblem();
        $this->installPlugin(new Settings(), $screening);

        $partial = $this->formieSubmission([self::captcha()]);
        $partial->validateCurrentPageOnly = true;
        $spam = $this->formieSubmission([self::captcha()]);
        $spam->isSpam = true;
        $invalid = $this->createMock(FormieSubmission::class);
        $invalid->method('hasErrors')->willReturn(true);

        foreach ([$partial, $spam, $invalid, new \stdClass()] as $sender) {
            OpportifyCaptcha::handleAfterValidate(new Event(['sender' => $sender]));
        }

        $this->assertSame([], $screening->calls);
    }

    public function test_formie_email_message_without_an_email_field_is_a_form_error(): void
    {
        $this->installPlugin(new Settings(), self::emailProblem());
        $submission = $this->createMock(FormieSubmission::class);
        $submission->method('getFields')->willReturn([]);
        $submission->method('getForm')->willReturn($this->createMock(FormieForm::class));
        $this->formieSubmission([self::captcha()]);
        $submission->expects($this->once())->method('addError')->with('form', self::CORRECTION);

        OpportifyCaptcha::handleAfterValidate(new Event(['sender' => $submission]));
    }
}
