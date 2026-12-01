<?php

namespace opportify\fraudprotection\integrations\commerce;

use craft\elements\Address;
use craft\errors\InvalidFieldException;
use opportify\fraudprotection\helpers\Text;
use opportify\fraudprotection\screening\ScreeningRequest;

/**
 * Reads an order's customer email and billing address into a screening request.
 */
final class CheckoutMapper
{
    /** Request properties that can be filled from the billing address. */
    public const BILLING_PROPERTIES = [
        'firstName',
        'lastName',
        'fullName',
        'companyName',
        'phone',
        'address1',
        'address2',
        'city',
        'region',
        'country',
        'postalCode',
    ];

    /**
     * Handles of a custom phone field on the address field layout. Craft
     * addresses have no phone attribute of their own.
     */
    public const PHONE_FIELD_HANDLES = ['phone', 'phoneNumber', 'telephone'];

    /**
     * @param  array<string, mixed>  $billing  Request property => value, see {@see BILLING_PROPERTIES}.
     */
    public static function apply(ScreeningRequest $request, ?string $email, array $billing): void
    {
        $request->email = $email;

        foreach (self::BILLING_PROPERTIES as $property) {
            $value = Text::flatten($billing[$property] ?? null);
            if (trim($value) !== '') {
                $request->{$property} = $value;
            }
        }
    }

    /**
     * The billing address as request properties.
     *
     * @return array<string, mixed>
     */
    public static function fromAddress(?Address $address): array
    {
        if ($address === null) {
            return [];
        }

        return [
            'firstName' => $address->firstName,
            'lastName' => $address->lastName,
            'fullName' => $address->fullName,
            'companyName' => $address->organization,
            'phone' => self::phone($address),
            'address1' => $address->addressLine1,
            'address2' => $address->addressLine2,
            'city' => $address->locality,
            'region' => $address->administrativeArea,
            'country' => $address->countryCode,
            'postalCode' => $address->postalCode,
        ];
    }

    private static function phone(Address $address): mixed
    {
        $layout = $address->getFieldLayout();
        if ($layout === null) {
            return null;
        }

        foreach (self::PHONE_FIELD_HANDLES as $handle) {
            if ($layout->getFieldByHandle($handle) !== null) {
                try {
                    return $address->getFieldValue($handle);
                } catch (InvalidFieldException) {
                    return null;
                }
            }
        }

        return null;
    }
}
