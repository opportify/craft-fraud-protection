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
 * so only complete, valid submissions are sent. A blocked submission gets a
 * form error and is not saved.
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
        $message = self::screen($plugin->getSettings(), $plugin->getScreening(), $fields);

        if ($message !== null) {
            $form->addError($message);
            $event->setValidationOverride(false);
        }
    }

    /**
     * Screens a submission's fields.
     *
     * @param  list<array{type: string, handle: string, value: mixed}>  $fields  Freeform field type, handle and value.
     * @return string|null The message to show when the submission is blocked, otherwise null.
     */
    public static function screen(Settings $settings, Screening $screening, array $fields): ?string
    {
        if (! $settings->screenFreeform) {
            return null;
        }

        $decision = FormScreening::screen($screening, FormScreening::mapTypes($fields, self::FIELD_TYPES), self::SOURCE);

        return $decision->isBlocked() ? $screening->getBlockedMessage() : null;
    }
}
