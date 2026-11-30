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
     */
    public function __construct(
        public readonly int $score,
        public readonly RiskLevel $level,
        public readonly array $factors = [],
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

        return new self((int) $score, $level, $factors);
    }
}
