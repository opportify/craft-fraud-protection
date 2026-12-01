<?php

namespace opportify\fraudprotection\helpers;

use opportify\fraudprotection\screening\ScreeningRequest;

/**
 * Maps form builder fields to screening request properties.
 *
 * Fields are matched by field type first (Email, Name, Phone, Address,
 * MultiLineText), then by handle for plain text fields (`subject`,
 * `company`/`companyName`, `website`, `username`). A second Phone field
 * fills `phone2`. The first match for each property
 * wins; properties already set on the request are kept.
 */
final class FieldMapper
{
    /** Plain text field handles (lowercase) and the property they fill. */
    private const HANDLES = [
        'subject' => 'subject',
        'company' => 'companyName',
        'companyname' => 'companyName',
        'organization' => 'companyName',
        'website' => 'website',
        'url' => 'website',
        'username' => 'username',
    ];

    /**
     * @param  list<array{type: string, handle: string, value: mixed}>  $fields
     *                                                                           `type` is the field class short name, such as `Email`.
     */
    public static function apply(ScreeningRequest $request, array $fields): void
    {
        foreach ($fields as $field) {
            $value = $field['value'];

            switch ($field['type']) {
                case 'Email':
                    self::set($request, 'email', $value);
                    break;
                case 'Name':
                    self::applyName($request, $value);
                    break;
                case 'Phone':
                    // The first phone number is sent as phone1, the next one as phone2.
                    $property = $request->phone === null || $request->phone === '' ? 'phone' : 'phone2';
                    self::set($request, $property, self::stringOrProperty($value, 'number'));
                    break;
                case 'Address':
                    self::applyAddress($request, $value);
                    break;
                case 'MultiLineText':
                    self::set($request, 'message', $value);
                    break;
                case 'SingleLineText':
                    $property = self::HANDLES[strtolower($field['handle'])] ?? null;
                    if ($property !== null) {
                        self::set($request, $property, $value);
                    }
                    break;
            }
        }
    }

    private static function applyName(ScreeningRequest $request, mixed $value): void
    {
        if (is_object($value) && (isset($value->firstName) || isset($value->lastName))) {
            self::set($request, 'firstName', $value->firstName ?? null);
            self::set($request, 'lastName', $value->lastName ?? null);
        }

        self::set($request, 'fullName', $value);
    }

    private static function applyAddress(ScreeningRequest $request, mixed $value): void
    {
        if (! is_object($value)) {
            return;
        }

        $map = [
            'address1' => 'address1',
            'address2' => 'address2',
            'city' => 'city',
            'state' => 'region',
            'zip' => 'postalCode',
            'country' => 'country',
        ];

        foreach ($map as $from => $to) {
            self::set($request, $to, $value->{$from} ?? null);
        }
    }

    private static function stringOrProperty(mixed $value, string $property): mixed
    {
        if (is_object($value) && ! $value instanceof \Stringable && isset($value->{$property})) {
            return $value->{$property};
        }

        return $value;
    }

    private static function set(ScreeningRequest $request, string $property, mixed $value): void
    {
        if ($request->{$property} !== null && $request->{$property} !== '') {
            return;
        }

        $text = Text::flatten($value);
        if (trim($text) !== '') {
            $request->{$property} = $text;
        }
    }
}
