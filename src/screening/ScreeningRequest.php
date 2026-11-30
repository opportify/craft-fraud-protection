<?php

namespace opportify\fraudprotection\screening;

use opportify\fraudprotection\helpers\Text;

/**
 * The data sent to the Fraud Protection API for one submission.
 *
 * Every property is optional except the submission type, but the API needs at
 * least an email address or an IP address (see {@see isScreenable()}).
 * Listeners of {@see \opportify\fraudprotection\services\Screening::EVENT_BEFORE_SCREEN}
 * may change these properties, for example to remove a field before it is sent.
 */
class ScreeningRequest
{
    /** Longest email address the API accepts. */
    public const MAX_EMAIL_LENGTH = 320;

    /** `message` is shortened to this many characters to stay well inside the API's 64 KB body limit. */
    public const MAX_MESSAGE_LENGTH = 10000;

    /** Every other text field is shortened to this many characters. */
    public const MAX_FIELD_LENGTH = 1000;

    /**
     * Request properties and the API field each one is sent as.
     */
    private const FIELDS = [
        'email' => 'email',
        'userIp' => 'userIp',
        'firstName' => 'firstName',
        'lastName' => 'lastName',
        'fullName' => 'fullName',
        'username' => 'username',
        'phone' => 'phone1',
        'companyName' => 'companyName',
        'website' => 'website',
        'subject' => 'subject',
        'message' => 'message',
        'address1' => 'address1',
        'address2' => 'address2',
        'city' => 'city',
        'region' => 'region',
        'country' => 'country',
        'postalCode' => 'postalCode',
    ];

    public ?string $email = null;

    public ?string $userIp = null;

    public ?string $firstName = null;

    public ?string $lastName = null;

    public ?string $fullName = null;

    public ?string $username = null;

    public ?string $phone = null;

    public ?string $companyName = null;

    public ?string $website = null;

    public ?string $subject = null;

    public ?string $message = null;

    public ?string $address1 = null;

    public ?string $address2 = null;

    public ?string $city = null;

    public ?string $region = null;

    public ?string $country = null;

    public ?string $postalCode = null;

    /**
     * Token written into the form by the Opportify browser script, when present.
     */
    public ?string $opportifyToken = null;

    /**
     * Hostname of the page the form was submitted from. Sent only together
     * with {@see $opportifyToken}, which the API requires it for.
     */
    public ?string $origin = null;

    public function __construct(
        public SubmissionType $submissionType,
    ) {
    }

    /**
     * Whether the request has the minimum data the API needs (an email address
     * or an IP address).
     */
    public function isScreenable(): bool
    {
        $payload = $this->toPayload();

        return isset($payload['email']) || isset($payload['userIp']);
    }

    /**
     * Builds the JSON body for `POST /fraud/analyze`.
     *
     * Empty values are left out, invalid email and IP addresses are dropped,
     * and long values are shortened.
     *
     * @return array<string, string>
     */
    public function toPayload(): array
    {
        $payload = [];

        foreach (self::FIELDS as $property => $apiField) {
            $max = $property === 'message' ? self::MAX_MESSAGE_LENGTH : self::MAX_FIELD_LENGTH;
            $value = $property === 'message'
                ? Text::clean($this->{$property}, $max, true)
                : Text::clean($this->{$property}, $max);

            if ($value !== null) {
                $payload[$apiField] = $value;
            }
        }

        if (isset($payload['email'])
            && (mb_strlen($payload['email']) > self::MAX_EMAIL_LENGTH || ! str_contains($payload['email'], '@'))) {
            unset($payload['email']);
        }

        if (isset($payload['userIp']) && filter_var($payload['userIp'], FILTER_VALIDATE_IP) === false) {
            unset($payload['userIp']);
        }

        $token = Text::clean($this->opportifyToken, self::MAX_FIELD_LENGTH);
        $origin = self::normalizeOrigin($this->origin);
        if ($token !== null && $origin !== null) {
            $payload['opportifyToken'] = $token;
            $payload['origin'] = $origin;
        }

        $payload['submissionType'] = $this->submissionType->value;

        return $payload;
    }

    /**
     * Reduces a URL or host to a bare hostname (no scheme, path or port).
     */
    public static function normalizeOrigin(?string $origin): ?string
    {
        $origin = trim((string) $origin);
        if ($origin === '') {
            return null;
        }

        $host = str_contains($origin, '://')
            ? parse_url($origin, PHP_URL_HOST)
            : parse_url('http://'.$origin, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        return strtolower(trim($host, '[]'));
    }
}
