<?php

namespace opportify\fraudprotection\integrations;

use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\services\Screening;
use wheelform\controllers\MessageController;
use wheelform\db\FormField;
use wheelform\db\MessageValue;
use wheelform\events\MessageEvent;
use yii\base\Event;

/**
 * Screens Wheel Form (https://plugins.craftcms.com/wheelform) submissions.
 *
 * The check runs on Wheel Form's `afterValidate` event, after Wheel Form has
 * validated the posted values and before the message is saved or emailed. A
 * blocked submission gets an error under the email field's name for email
 * messages, otherwise under the `form` key, so Wheel Form shows it like its
 * other errors and does not save or send the message.
 */
final class WheelForm
{
    public const PLUGIN_HANDLE = 'wheelform';

    public const SOURCE = 'wheel-form';

    /** Key of the error added to a blocked submission. */
    public const ERROR_KEY = 'form';

    /** Wheel Form field types and how they are read. */
    public const FIELD_TYPES = [
        'email' => 'Email',
        'tel' => 'Phone',
        'textarea' => 'MultiLineText',
        'text' => 'SingleLineText',
    ];

    /**
     * @param  callable(string): bool  $isPluginEnabled
     */
    public static function isAvailable(callable $isPluginEnabled): bool
    {
        return $isPluginEnabled(self::PLUGIN_HANDLE) && class_exists(MessageController::class);
    }

    public static function register(): void
    {
        Event::on(MessageController::class, MessageController::EVENT_AFTER_VALIDATE, [self::class, 'handleAfterValidate']);
    }

    public static function handleAfterValidate(MessageEvent $event): void
    {
        if (! empty($event->errors) || ! is_array($event->message)) {
            return;
        }

        $fields = [];
        foreach ($event->message as $value) {
            if (! $value instanceof MessageValue) {
                continue;
            }

            $field = $value->getField()->one();
            if (! $field instanceof FormField) {
                continue;
            }

            // Wheel Form reads the same relation later; keep the loaded record.
            $value->populateRelation('field', $field);
            $type = $field->getAttribute('type');
            $name = $field->getAttribute('name');

            $fields[] = [
                'type' => is_string($type) ? $type : '',
                'handle' => is_string($name) ? $name : '',
                'value' => $value->getAttribute('value'),
            ];
        }

        $plugin = Plugin::getInstance();
        $error = self::screen($plugin->getSettings(), $plugin->getScreening(), $fields);

        if ($error !== null) {
            self::addError($event, $error->message, $error->field ?? self::ERROR_KEY);
        }
    }

    /**
     * Screens a submission's fields.
     *
     * @param  list<array{type: string, handle: string, value: mixed}>  $fields  Wheel Form field type, name and value.
     * @return FormError|null The error to show when the submission is blocked, otherwise null.
     */
    public static function screen(Settings $settings, Screening $screening, array $fields): ?FormError
    {
        if (! $settings->screenWheelForm) {
            return null;
        }

        return FormScreening::screenForError($screening, FormScreening::mapTypes($fields, self::FIELD_TYPES), self::SOURCE);
    }

    /**
     * Adds an error, which stops Wheel Form from saving and sending the message.
     *
     * @param  string  $key  Field name, or {@see ERROR_KEY} for a form-level error.
     */
    public static function addError(MessageEvent $event, string $message, string $key = self::ERROR_KEY): void
    {
        $errors = $event->errors;
        $errors[$key] = array_merge((array) ($errors[$key] ?? []), [$message]);
        $event->errors = $errors;
    }
}
