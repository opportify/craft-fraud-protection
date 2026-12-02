<?php

namespace opportify\fraudprotection\screening;

use opportify\fraudprotection\api\AnalysisResult;

/**
 * What the plugin decided for one submission.
 */
final class Decision
{
    /**
     * @param  string|null  $reason  Short code explaining a skipped or failed screening, e.g. `no_api_key` or `http_429`,
     *                              or {@see Decision::REASON_EMAIL_GUIDANCE} for a submission stopped below the risk level.
     * @param  Situation|null  $situation  Why a blocked submission was stopped; picks the visitor's message. Null for
     *                                     other outcomes.
     */
    public function __construct(
        public readonly Outcome $outcome,
        public readonly ?AnalysisResult $result = null,
        public readonly ?string $reason = null,
        public readonly ?Situation $situation = null,
    ) {
    }

    /** Reason of a submission stopped below the risk level so the visitor can fix the email address. */
    public const REASON_EMAIL_GUIDANCE = 'email_guidance';

    public static function skipped(string $reason): self
    {
        return new self(Outcome::Skipped, null, $reason);
    }

    public static function error(string $reason): self
    {
        return new self(Outcome::Error, null, $reason);
    }

    public function isBlocked(): bool
    {
        return $this->outcome === Outcome::Blocked;
    }

    /**
     * One log line with no personal data: outcome, level, score and factor codes.
     */
    public function summary(SubmissionType $type): string
    {
        $parts = [
            'submissionType='.$type->value,
            'outcome='.$this->outcome->value,
        ];

        if ($this->result !== null) {
            $parts[] = 'level='.$this->result->level->value;
            $parts[] = 'score='.$this->result->score;
            if ($this->result->factors !== []) {
                $parts[] = 'factors='.implode(',', $this->result->factors);
            }
        }

        if ($this->situation !== null) {
            $parts[] = 'message='.$this->situation->value;
        }

        if ($this->reason !== null) {
            $parts[] = 'reason='.$this->reason;
        }

        return 'Fraud Protection: '.implode(' ', $parts);
    }
}
