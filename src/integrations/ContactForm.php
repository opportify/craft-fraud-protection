<?php

namespace opportify\fraudprotection\integrations;

use craft\contactform\events\SendEvent;
use craft\contactform\Mailer;
use craft\contactform\models\Submission;
use opportify\fraudprotection\helpers\Text;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;
use WeakMap;
use yii\base\Event;
use yii\base\Model;

/**
 * Screens submissions of the first-party Contact Form plugin
 * (https://github.com/craftcms/contact-form).
 *
 * The check runs once Contact Form has validated the submission. When the
 * message for a blocked submission is about the email address (for example a
 * suggested correction or a disposable address), it is added as an error on
 * the `fromEmail` field, so the visitor can fix the address and send again.
 *
 * Any other blocked submission is marked as spam on Contact Form's
 * `beforeSend` event: Contact Form then skips sending the email but shows the
 * visitor the normal success response, which is its documented spam
 * behaviour.
 */
final class ContactForm
{
    /** Contact Form's email field. */
    public const EMAIL_FIELD = 'fromEmail';

    /** @var WeakMap<Submission, Decision>|null Decisions per submission, so validation and sending call the API once. */
    private static ?WeakMap $decisions = null;

    public static function register(): void
    {
        Event::on(Submission::class, Model::EVENT_AFTER_VALIDATE, [self::class, 'handleAfterValidate']);
        Event::on(Mailer::class, Mailer::EVENT_BEFORE_SEND, [self::class, 'handleBeforeSend']);
    }

    public static function handleAfterValidate(Event $event): void
    {
        $submission = $event->sender;
        if (! $submission instanceof Submission || $submission->hasErrors()) {
            return;
        }

        $plugin = Plugin::getInstance();
        $screening = $plugin->getScreening();
        $decision = self::decide($plugin->getSettings(), $screening, $submission);
        $message = $decision !== null ? self::emailError($screening, $decision) : null;

        if ($message !== null) {
            $submission->addError(self::EMAIL_FIELD, $message);
        }
    }

    public static function handleBeforeSend(SendEvent $event): void
    {
        if ($event->isSpam) {
            return;
        }

        $plugin = Plugin::getInstance();
        $decision = self::decide($plugin->getSettings(), $plugin->getScreening(), $event->submission);

        if ($decision !== null && $decision->isBlocked()) {
            $event->isSpam = true;
        }
    }

    /**
     * Screens a submission, once per submission.
     *
     * @return Decision|null Null when Contact Form submissions are not screened.
     */
    public static function decide(Settings $settings, Screening $screening, Submission $submission): ?Decision
    {
        if (! $settings->screenContactForm) {
            return null;
        }

        self::$decisions ??= new WeakMap();
        if (isset(self::$decisions[$submission])) {
            return self::$decisions[$submission];
        }

        $request = $screening->createRequest(SubmissionType::ContactForm);
        $request->email = is_string($submission->fromEmail) ? $submission->fromEmail : null;
        $request->fullName = is_string($submission->fromName) ? $submission->fromName : null;
        $request->subject = is_string($submission->subject) ? $submission->subject : null;
        // `message` is a string or, when the form posts message[...] fields, an array.
        $request->message = Text::flatten($submission->message);

        return self::$decisions[$submission] = $screening->screen($request, 'contact-form');
    }

    /**
     * The error for the email field, or null when the decision does not block
     * the submission or its message is not about the email address.
     */
    public static function emailError(Screening $screening, Decision $decision): ?string
    {
        return $decision->isBlocked() && $screening->isEmailMessage($decision) ? $screening->getMessage($decision) : null;
    }
}
