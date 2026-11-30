<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use PHPUnit\Framework\TestCase;

final class ScreeningRequestTest extends TestCase
{
    public function test_builds_payload_with_api_field_names_and_without_empty_values(): void
    {
        $request = new ScreeningRequest(SubmissionType::Registration);
        $request->email = ' jane@example.com ';
        $request->userIp = '203.0.113.10';
        $request->firstName = 'Jane';
        $request->lastName = '';
        $request->phone = '+1 555 0100';
        $request->postalCode = null;

        $this->assertSame([
            'email' => 'jane@example.com',
            'userIp' => '203.0.113.10',
            'firstName' => 'Jane',
            'phone1' => '+1 555 0100',
            'submissionType' => 'registration',
        ], $request->toPayload());
    }

    public function test_uses_documented_submission_type_values(): void
    {
        $this->assertSame('contactForm', (new ScreeningRequest(SubmissionType::ContactForm))->toPayload()['submissionType']);
        $this->assertSame('checkout', (new ScreeningRequest(SubmissionType::Checkout))->toPayload()['submissionType']);
    }

    public function test_invalid_ip_and_email_are_dropped(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);
        $request->email = 'not-an-email';
        $request->userIp = '999.1.1.1';

        $payload = $request->toPayload();

        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('userIp', $payload);
        $this->assertFalse($request->isScreenable());
    }

    public function test_email_longer_than_api_limit_is_dropped(): void
    {
        $request = new ScreeningRequest(SubmissionType::Registration);
        $request->email = str_repeat('a', 320).'@example.com';

        $this->assertArrayNotHasKey('email', $request->toPayload());
    }

    public function test_ipv6_is_accepted(): void
    {
        $request = new ScreeningRequest(SubmissionType::Registration);
        $request->userIp = '2001:db8::1';

        $this->assertTrue($request->isScreenable());
        $this->assertSame('2001:db8::1', $request->toPayload()['userIp']);
    }

    public function test_long_values_are_shortened(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);
        $request->email = 'jane@example.com';
        $request->subject = str_repeat('s', ScreeningRequest::MAX_FIELD_LENGTH + 50);
        $request->message = str_repeat('m', ScreeningRequest::MAX_MESSAGE_LENGTH + 50);

        $payload = $request->toPayload();

        $this->assertSame(ScreeningRequest::MAX_FIELD_LENGTH, mb_strlen($payload['subject']));
        $this->assertSame(ScreeningRequest::MAX_MESSAGE_LENGTH, mb_strlen($payload['message']));
    }

    public function test_message_keeps_line_breaks(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);
        $request->message = "Line one\r\nLine two";

        $this->assertSame("Line one\nLine two", $request->toPayload()['message']);
    }

    public function test_browser_token_is_sent_only_with_an_origin_hostname(): void
    {
        $request = new ScreeningRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->opportifyToken = 'token-value';

        $this->assertArrayNotHasKey('opportifyToken', $request->toPayload());

        $request->origin = 'https://Shop.Example.com:8443/register?x=1';
        $payload = $request->toPayload();

        $this->assertSame('token-value', $payload['opportifyToken']);
        $this->assertSame('shop.example.com', $payload['origin']);
    }

    public function test_origin_is_not_sent_without_a_token(): void
    {
        $request = new ScreeningRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->origin = 'example.com';

        $this->assertArrayNotHasKey('origin', $request->toPayload());
    }

    public function test_normalize_origin(): void
    {
        $this->assertSame('example.com', ScreeningRequest::normalizeOrigin('example.com'));
        $this->assertSame('example.com', ScreeningRequest::normalizeOrigin('example.com:8080'));
        $this->assertSame('example.com', ScreeningRequest::normalizeOrigin('http://EXAMPLE.com/path'));
        $this->assertNull(ScreeningRequest::normalizeOrigin(''));
        $this->assertNull(ScreeningRequest::normalizeOrigin(null));
    }

    public function test_request_without_email_or_ip_is_not_screenable(): void
    {
        $request = new ScreeningRequest(SubmissionType::ContactForm);
        $request->fullName = 'Jane Doe';
        $request->message = 'Hello';

        $this->assertFalse($request->isScreenable());
    }
}
