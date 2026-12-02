<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\helpers\FieldMapper;
use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use PHPUnit\Framework\TestCase;

final class FieldMapperTest extends TestCase
{
    public function test_maps_fields_by_type_and_handle(): void
    {
        $name = new class () {
            public ?string $firstName = 'Jane';

            public ?string $lastName = 'Doe';

            public function __toString(): string
            {
                return 'Jane Doe';
            }
        };

        $address = (object) [
            'address1' => '1 Main St',
            'address2' => null,
            'city' => 'Springfield',
            'state' => 'IL',
            'zip' => '62701',
            'country' => 'US',
        ];

        $request = new ScreeningRequest(SubmissionType::ContactForm);

        FieldMapper::apply($request, [
            ['type' => 'Name', 'handle' => 'yourName', 'value' => $name],
            ['type' => 'Email', 'handle' => 'emailAddress', 'value' => 'jane@example.com'],
            ['type' => 'Email', 'handle' => 'secondEmail', 'value' => 'other@example.com'],
            ['type' => 'Phone', 'handle' => 'phone', 'value' => '+1 555 0100'],
            ['type' => 'Address', 'handle' => 'address', 'value' => $address],
            ['type' => 'SingleLineText', 'handle' => 'Company', 'value' => 'Acme'],
            ['type' => 'SingleLineText', 'handle' => 'favouriteColour', 'value' => 'blue'],
            ['type' => 'MultiLineText', 'handle' => 'message', 'value' => 'Hello there'],
            ['type' => 'Dropdown', 'handle' => 'subject', 'value' => 'ignored: not a text field'],
        ]);

        $this->assertSame([
            'email' => 'jane@example.com',
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'fullName' => 'Jane Doe',
            'phone1' => '+1 555 0100',
            'companyName' => 'Acme',
            'message' => 'Hello there',
            'address1' => '1 Main St',
            'city' => 'Springfield',
            'region' => 'IL',
            'country' => 'US',
            'postalCode' => '62701',
            'submissionType' => 'contactForm',
        ], $request->toPayload());
    }

    public function test_single_field_name_fills_full_name(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);

        FieldMapper::apply($request, [['type' => 'Name', 'handle' => 'name', 'value' => 'Jane Doe']]);

        $this->assertSame('Jane Doe', $request->fullName);
        $this->assertNull($request->firstName);
    }

    public function test_values_already_on_the_request_are_kept(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);
        $request->email = 'first@example.com';

        FieldMapper::apply($request, [['type' => 'Email', 'handle' => 'email', 'value' => 'second@example.com']]);

        $this->assertSame('first@example.com', $request->email);
    }

    public function test_second_phone_field_fills_phone2(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);

        FieldMapper::apply($request, [
            ['type' => 'Phone', 'handle' => 'mobile', 'value' => '+14155551234'],
            ['type' => 'Phone', 'handle' => 'office', 'value' => '+14155559876'],
            ['type' => 'Phone', 'handle' => 'other', 'value' => '+14155550000'],
            ['type' => 'SingleLineText', 'handle' => 'username', 'value' => 'jane_d'],
        ]);

        $this->assertSame('+14155551234', $request->phone);
        $this->assertSame('+14155559876', $request->phone2);
        $this->assertSame('jane_d', $request->username);
    }

    public function test_text_fields_named_like_name_and_address_parts(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);

        FieldMapper::apply($request, [
            ['type' => 'SingleLineText', 'handle' => 'firstName', 'value' => 'Jane'],
            ['type' => 'SingleLineText', 'handle' => 'LastName', 'value' => 'Doe'],
            ['type' => 'SingleLineText', 'handle' => 'name', 'value' => 'Jane Doe'],
            ['type' => 'SingleLineText', 'handle' => 'address', 'value' => '1 Main St'],
            ['type' => 'SingleLineText', 'handle' => 'address2', 'value' => 'Suite 2'],
            ['type' => 'SingleLineText', 'handle' => 'city', 'value' => 'Springfield'],
            ['type' => 'SingleLineText', 'handle' => 'state', 'value' => 'IL'],
            ['type' => 'SingleLineText', 'handle' => 'zip', 'value' => '62701'],
            ['type' => 'SingleLineText', 'handle' => 'country', 'value' => 'US'],
            ['type' => 'Website', 'handle' => 'homepage', 'value' => 'https://example.com'],
        ]);

        $this->assertSame([
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'fullName' => 'Jane Doe',
            'website' => 'https://example.com',
            'address1' => '1 Main St',
            'address2' => 'Suite 2',
            'city' => 'Springfield',
            'region' => 'IL',
            'country' => 'US',
            'postalCode' => '62701',
            'submissionType' => 'contactForm',
        ], $request->toPayload());
    }

    public function test_email_handle_is_the_first_email_field_with_a_value(): void
    {
        $this->assertSame('workEmail', FieldMapper::emailHandle([
            ['type' => 'SingleLineText', 'handle' => 'email', 'value' => 'not-an-email-field@example.com'],
            ['type' => 'Email', 'handle' => 'personalEmail', 'value' => '  '],
            ['type' => 'Email', 'handle' => 'workEmail', 'value' => 'jane@example.com'],
            ['type' => 'Email', 'handle' => 'otherEmail', 'value' => 'john@example.com'],
        ]));
        $this->assertNull(FieldMapper::emailHandle([['type' => 'Email', 'handle' => '', 'value' => 'jane@example.com']]));
        $this->assertNull(FieldMapper::emailHandle([]));
    }
}
