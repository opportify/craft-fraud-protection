<?php

namespace opportify\fraudprotection\integrations;

use opportify\fraudprotection\helpers\FieldMapper;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;

/**
 * Screens a form builder submission whose fields have been read into the
 * {@see FieldMapper} format. Shared by the Freeform and Wheel Form
 * integrations.
 */
final class FormScreening
{
    /**
     * @param  list<array{type: string, handle: string, value: mixed}>  $fields
     */
    public static function screen(Screening $screening, array $fields, string $source): Decision
    {
        $request = $screening->createRequest(SubmissionType::ContactForm);
        FieldMapper::apply($request, $fields);

        return $screening->screen($request, $source);
    }

    /**
     * Translates form builder field types to {@see FieldMapper} types.
     * Fields of other types are dropped.
     *
     * @param  list<array{type: string, handle: string, value: mixed}>  $fields  Fields with the form builder's own type names.
     * @param  array<string, string>  $types  Form builder type => FieldMapper type.
     * @return list<array{type: string, handle: string, value: mixed}>
     */
    public static function mapTypes(array $fields, array $types): array
    {
        $mapped = [];

        foreach ($fields as $field) {
            $type = $types[$field['type']] ?? null;
            if ($type !== null && $field['handle'] !== '') {
                $mapped[] = ['type' => $type, 'handle' => $field['handle'], 'value' => $field['value']];
            }
        }

        return $mapped;
    }
}
