<?php

namespace opportify\fraudprotection\api;

/**
 * The email signals of a Fraud Protection response (`sources.email`) that the
 * plugin uses to pick a helpful message. Every value is null when the API did
 * not send it or sent an unexpected type.
 */
final class EmailSignals
{
    /** Longest email address accepted as a correction (RFC 5321 limit plus local part). */
    public const MAX_CORRECTION_LENGTH = 320;

    /**
     * @param  string|null  $correction  Suggested address, such as `jane.doe@gmail.com` for `jane.doe@gmial.com`.
     * @param  bool|null  $formatValid  Whether the address has a valid format.
     * @param  string|null  $type  Address type, such as `disposable`, `free` or `private` (lowercase).
     * @param  bool|null  $noReply  Whether the address is a no-reply address.
     * @param  string|null  $deliverable  `yes`, `no` or `unknown` (lowercase). A string, not a boolean.
     * @param  bool|null  $roleAddress  Whether the address is a shared role inbox, such as `info@`.
     */
    public function __construct(
        public readonly ?string $correction = null,
        public readonly ?bool $formatValid = null,
        public readonly ?string $type = null,
        public readonly ?bool $noReply = null,
        public readonly ?string $deliverable = null,
        public readonly ?bool $roleAddress = null,
    ) {
    }

    /**
     * Reads `sources.email`. Returns null when it is missing or not an object.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data)) {
            return null;
        }

        $address = is_array($data['addressSignals'] ?? null) ? $data['addressSignals'] : [];

        return new self(
            self::correction($data['emailCorrection'] ?? null),
            self::bool($data['isFormatValid'] ?? null),
            self::lowercase($data['emailType'] ?? null),
            self::bool($address['isNoReply'] ?? null),
            self::lowercase($data['isDeliverable'] ?? null),
            self::bool($address['isRoleAddress'] ?? null),
        );
    }

    private static function bool(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    private static function lowercase(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return $value === '' ? null : $value;
    }

    /**
     * Keeps a correction only when it looks like a plain email address, so a
     * visitor never sees markup or other unexpected text in the message.
     */
    private static function correction(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || strlen($value) > self::MAX_CORRECTION_LENGTH
            || preg_match('/^[^\s@<>"\'`{}\\\\]+@[^\s@<>"\'`{}\\\\]+\.[^\s@<>"\'`{}\\\\]+$/u', $value) !== 1) {
            return null;
        }

        return $value;
    }
}
