<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\integrations\Freeform;
use opportify\fraudprotection\integrations\WheelForm;
use opportify\fraudprotection\models\Settings;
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
use wheelform\controllers\MessageController;
use wheelform\db\FormField;
use wheelform\db\MessageValue;
use wheelform\events\MessageEvent;
use yii\base\Event;
use yii\db\ActiveQuery;

/**
 * The Freeform and Wheel Form event handlers: reading the submitted fields
 * from each form builder and applying the decision.
 */
final class FormBuilderEventsTest extends TestCase
{
    use UsesFakeApp;

    private function freeformForm(bool $valid = true, bool $lastPage = true, bool $spam = false): Form&MockObject
    {
        $fields = [];
        foreach ([['email', 'email', 'jane.doe@example.com'], ['textarea', 'message', 'Hello there'], ['text', 'companyName', 'Acme']] as [$type, $handle, $value]) {
            $field = $this->createMock(FieldInterface::class);
            $field->method('getType')->willReturn($type);
            $field->method('getHandle')->willReturn($handle);
            $field->method('getValue')->willReturn($value);
            $fields[] = $field;
        }

        $layout = $this->createMock(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection($fields));

        $form = $this->createMock(Form::class);
        $form->method('isValid')->willReturn($valid);
        $form->method('hasErrors')->willReturn(false);
        $form->method('isLastPage')->willReturn($lastPage);
        $form->method('isMarkedAsSpam')->willReturn($spam);
        $form->method('getLayout')->willReturn($layout);

        return $form;
    }

    public function test_freeform_registers_on_form_validation(): void
    {
        Freeform::register();

        $this->assertTrue(Event::hasHandlers(Form::class, Form::EVENT_AFTER_VALIDATE));
    }

    public function test_freeform_reads_the_submitted_fields(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(new Settings(), $screening);
        $form = $this->freeformForm();
        $form->expects($this->never())->method('addError');
        $event = new ValidationEvent($form);

        Freeform::handleAfterValidate($event);

        $this->assertTrue($event->isValid);
        $payload = $screening->onlyPayload();
        $this->assertSame('jane.doe@example.com', $payload['email']);
        $this->assertSame('Hello there', $payload['message']);
        $this->assertSame('Acme', $payload['companyName']);
    }

    public function test_freeform_blocked_submission_gets_a_form_error(): void
    {
        $this->installPlugin(new Settings(), FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true));
        $form = $this->freeformForm();
        $form->expects($this->once())->method('addError')->with(FakeScreening::BLOCKED_MESSAGE);
        $event = new ValidationEvent($form);

        Freeform::handleAfterValidate($event);

        $this->assertFalse($event->isValid);
        $this->assertFalse($event->getValidationOverride());
    }

    /**
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function unfinishedFreeformSubmissions(): iterable
    {
        yield 'invalid' => [false, true, false];
        yield 'not the last page' => [true, false, false];
        yield 'already spam' => [true, true, true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unfinishedFreeformSubmissions')]
    public function test_freeform_screens_only_complete_valid_submissions(bool $valid, bool $lastPage, bool $spam): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);

        Freeform::handleAfterValidate(new ValidationEvent($this->freeformForm($valid, $lastPage, $spam)));

        $this->assertSame([], $screening->calls);
    }

    private function wheelFormValue(string $type, string $name, string $value): MessageValue&MockObject
    {
        $field = $this->createMock(FormField::class);
        $field->method('getAttribute')->willReturnMap([['type', $type], ['name', $name]]);

        $query = $this->createMock(ActiveQuery::class);
        $query->method('one')->willReturn($field);

        $messageValue = $this->createMock(MessageValue::class);
        $messageValue->method('getField')->willReturn($query);
        $messageValue->method('getAttribute')->willReturnMap([['value', $value]]);
        $messageValue->expects($this->once())->method('populateRelation')->with('field', $field);

        return $messageValue;
    }

    private function wheelFormEvent(): MessageEvent
    {
        $orphan = $this->createMock(MessageValue::class);
        $query = $this->createMock(ActiveQuery::class);
        $query->method('one')->willReturn(null);
        $orphan->method('getField')->willReturn($query);

        $event = new MessageEvent();
        $event->message = [
            $this->wheelFormValue('email', 'email', 'jane.doe@example.com'),
            $this->wheelFormValue('text', 'name', 'Jane Doe'),
            $this->wheelFormValue('textarea', 'message', 'Hello there'),
            $orphan,
            'not a message value',
        ];

        return $event;
    }

    public function test_wheel_form_registers_on_message_validation(): void
    {
        WheelForm::register();

        $this->assertTrue(Event::hasHandlers(MessageController::class, MessageController::EVENT_AFTER_VALIDATE));
    }

    public function test_wheel_form_reads_the_message_values(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(new Settings(), $screening);
        $event = $this->wheelFormEvent();

        WheelForm::handleAfterValidate($event);

        $this->assertSame([], $event->errors);
        $this->assertSame('wheel-form', $screening->calls[0]['source']);
        $payload = $screening->onlyPayload();
        $this->assertSame('jane.doe@example.com', $payload['email']);
        $this->assertSame('Jane Doe', $payload['fullName']);
        $this->assertSame('Hello there', $payload['message']);
    }

    public function test_wheel_form_blocked_submission_gets_a_form_error(): void
    {
        $this->installPlugin(new Settings(), FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true));
        $event = $this->wheelFormEvent();

        WheelForm::handleAfterValidate($event);

        $this->assertSame([WheelForm::ERROR_KEY => [FakeScreening::BLOCKED_MESSAGE]], $event->errors);
    }

    public function test_wheel_form_skips_messages_that_already_have_errors(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);
        $event = new MessageEvent();
        $event->errors = ['email' => ['Email is required.']];
        $event->message = [];

        WheelForm::handleAfterValidate($event);

        $this->assertSame(['email' => ['Email is required.']], $event->errors);
        $this->assertSame([], $screening->calls);
    }
}
