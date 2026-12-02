<?php

namespace opportify\fraudprotection\integrations;

use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\services\Screening;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Form\Form;
use yii\base\Event;

/**
 * Screens Freeform (https://plugins.craftcms.com/freeform) submissions.
 *
 * The check runs on Freeform's form `afterValidate` event, after Freeform has
 * validated the fields of the last page and before the submission is saved,
 * so only complete, valid submissions are sent. A blocked submission is not
 * saved: email messages are shown on the email field, other messages as a
 * form error.
 */
final class Freeform
{
    public const PLUGIN_HANDLE = 'freeform';

    public const SOURCE = 'freeform';

    /** Freeform field types (`FieldInterface::getType()`) and how they are read. */
    public const FIELD_TYPES = [
        'email' => 'Email',
        'phone' => 'Phone',
        'textarea' => 'MultiLineText',
        'text' => 'SingleLineText',
        'website' => 'Website',
    ];

    /**
     * @param  callable(string): bool  $isPluginEnabled
     */
    public static function isAvailable(callable $isPluginEnabled): bool
    {
        return $isPluginEnabled(self::PLUGIN_HANDLE) && class_exists(Form::class);
    }

    public static function register(): void
    {
        Event::on(Form::class, Form::EVENT_AFTER_VALIDATE, [self::class, 'handleAfterValidate']);
    }

    public static function handleAfterValidate(ValidationEvent $event): void
    {
        $form = $event->getForm();

        // Multi-page forms are validated page by page: screen the final page only.
        if (! $form->isValid() || $form->hasErrors() || ! $form->isLastPage() || $form->isMarkedAsSpam()) {
            return;
        }

        $fields = [];
        foreach ($form->getLayout()->getFields() as $field) {
            $fields[] = [
                'type' => $field->getType(),
                'handle' => (string) $field->getHandle(),
                'value' => $field->getValue(),
            ];
        }

        $plugin = Plugin::getInstance();
        $error = self::screen($plugin->getSettings(), $plugin->getScreening(), $fields);
        if ($error === null) {
            return;
        }

        $field = $error->field !== null ? $form->getLayout()->getField($error->field) : null;
        if ($field !== null) {
            $field->addError($error->message);
        } else {
            $form->addError($error->message);
        }

        $event->setValidationOverride(false);
    }

    /**
     * Screens a submission's fields.
     *
     * @param  list<array{type: string, handle: string, value: mixed}>  $fields  Freeform field type, handle and value.
     * @return FormError|null The error to show when the submission is blocked, otherwise null.
     */
    public static function screen(Settings $settings, Screening $screening, array $fields): ?FormError
    {
        if (! $settings->screenFreeform) {
            return null;
        }

        return FormScreening::screenForError($screening, FormScreening::mapTypes($fields, self::FIELD_TYPES), self::SOURCE);
    }
}
