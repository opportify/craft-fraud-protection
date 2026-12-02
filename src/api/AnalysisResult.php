<?php

namespace opportify\fraudprotection\api;

use opportify\fraudprotection\screening\RiskLevel;

/**
 * The parts of a Fraud Protection response the plugin uses.
 */
final class AnalysisResult
{
    /**
     * @param  int  $score  Composite risk score, 200 (lowest risk) to 1000 (highest risk).
     * @param  RiskLevel  $level  Risk level derived from the score.
     * @param  list<string>  $factors  Top risk factor codes, such as `email:disposable`.
     * @param  EmailSignals|null  $email  Email signals (`sources.email`), null when the API sent none.
     * @param  IpSignals|null  $ip  IP signals (`sources.ip`), null when the API sent none.
     */
    public function __construct(
        public readonly int $score,
        public readonly RiskLevel $level,
        public readonly array $factors = [],
        public readonly ?EmailSignals $email = null,
        public readonly ?IpSignals $ip = null,
    ) {
    }

    /**
     * @param  array<mixed>  $data  Decoded JSON response body.
     *
     * @throws ApiException when the body is missing `score` or `level`.
     */
    public static function fromArray(array $data): self
    {
        $score = $data['score'] ?? null;
        $level = RiskLevel::fromApi($data['level'] ?? null);

        if (! is_numeric($score) || $level === null) {
            throw ApiException::invalidResponse();
        }

        $factors = [];
        foreach ((array) ($data['factors'] ?? []) as $factor) {
            // Factor codes look like `email:disposable`; keep only those characters.
            $factor = is_string($factor) ? (string) preg_replace('/[^A-Za-z0-9_:.\-]/', '', $factor) : '';
            if ($factor !== '') {
                $factors[] = substr($factor, 0, 100);
            }
        }

        $sources = is_array($data['sources'] ?? null) ? $data['sources'] : [];

        return new self(
            (int) $score,
            $level,
            $factors,
            EmailSignals::fromArray($sources['email'] ?? null),
            IpSignals::fromArray($sources['ip'] ?? null),
        );
    }
}
