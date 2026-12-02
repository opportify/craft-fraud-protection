<?php

namespace opportify\fraudprotection\api;

/**
 * The IP signals of a Fraud Protection response (`sources.ip`) that the
 * plugin uses to pick a helpful message. Every value is null when the API did
 * not send it or sent an unexpected type.
 */
final class IpSignals
{
    /**
     * @param  string|null  $connectionType  Connection type, such as `tor`, `open-proxy`, `vpn` or `cloud-provider` (lowercase).
     * @param  bool|null  $blocklisted  Whether the IP address is on a blocklist.
     */
    public function __construct(
        public readonly ?string $connectionType = null,
        public readonly ?bool $blocklisted = null,
    ) {
    }

    /**
     * Reads `sources.ip`. Returns null when it is missing or not an object.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data)) {
            return null;
        }

        $type = $data['connectionType'] ?? null;
        $type = is_string($type) ? strtolower(trim($type)) : '';
        $blocklisted = is_array($data['blocklisted'] ?? null) ? ($data['blocklisted']['isBlockListed'] ?? null) : null;

        return new self(
            $type === '' ? null : $type,
            is_bool($blocklisted) ? $blocklisted : null,
        );
    }
}
