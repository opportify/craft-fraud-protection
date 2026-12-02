<?php

namespace opportify\fraudprotection\integrations;

use craft\contactform\events\SendEvent;
use craft\contactform\Mailer;
use opportify\fraudprotection\helpers\Text;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\SubmissionType;
use yii\base\Event;

/**
 * Screens submissions of the first-party Contact Form plugin
 * (https://github.com/craftcms/contact-form).
 *
 * A blocked submission is marked as spam on Contact Form's `beforeSend`
 * event: Contact Form then skips sending the email but shows the visitor the
 * normal success response, which is its documented spam behaviour.
 */
final class ContactForm
{
    public static function register(): void
    {
        Event::on(Mailer::class, Mailer::EVENT_BEFORE_SEND, [self::class, 'handleBeforeSend']);
    }

    public static function handleBeforeSend(SendEvent $event): void
    {
        $plugin = Plugin::getInstance();
        if ($event->isSpam || ! $plugin->getSettings()->screenContactForm) {
            return;
        }

        $submission = $event->submission;
        $screening = $plugin->getScreening();

        $request = $screening->createRequest(SubmissionType::ContactForm);
        $request->email = is_string($submission->fromEmail) ? $submission->fromEmail : null;
        $request->fullName = is_string($submission->fromName) ? $submission->fromName : null;
        $request->subject = is_string($submission->subject) ? $submission->subject : null;
        // `message` is a string or, when the form posts message[...] fields, an array.
        $request->message = Text::flatten($submission->message);

        if ($screening->screen($request, 'contact-form')->isBlocked()) {
            $event->isSpam = true;
        }
    }
}
