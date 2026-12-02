<?php

namespace opportify\fraudprotection\integrations;

/**
 * The error a form builder shows for a blocked submission: on the email
 * field when the message is about the email address and the field is known,
 * otherwise at form level.
 */
final class FormError
{
    /**
     * @param  string|null  $field  Handle of the field to put the error on, or null for a form-level error.
     */
    public function __construct(
        public readonly string $message,
        public readonly ?string $field = null,
    ) {
    }
}
