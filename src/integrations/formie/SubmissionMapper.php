<?php

namespace opportify\fraudprotection\integrations\formie;

use opportify\fraudprotection\helpers\FieldMapper;
use opportify\fraudprotection\screening\ScreeningRequest;
use verbb\formie\elements\Submission;

/**
 * Reads a Formie submission's top-level fields into a screening request.
 */
final class SubmissionMapper
{
    public static function fill(ScreeningRequest $request, Submission $submission): void
    {
        $fields = [];

        foreach ($submission->getFields() as $field) {
            $handle = (string) ($field->handle ?? '');
            if ($handle === '') {
                continue;
            }

            $fields[] = [
                'type' => (new \ReflectionClass($field))->getShortName(),
                'handle' => $handle,
                'value' => $submission->getFieldValue($handle),
            ];
        }

        FieldMapper::apply($request, $fields);
    }
}
