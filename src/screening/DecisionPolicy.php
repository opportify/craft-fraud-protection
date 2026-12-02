<?php

namespace opportify\fraudprotection\screening;

use opportify\fraudprotection\api\AnalysisResult;

/**
 * Turns an API result into a decision using the site's settings.
 *
 * Results are advisory: unless blocking is turned on, a risky result is only
 * flagged (logged) and the submission continues.
 *
 * A blocked decision carries the most specific {@see Situation}, which picks
 * the message the visitor sees. With “Help visitors fix email problems” on, a
 * submission whose email address the visitor can fix (a correction, invalid
 * format, disposable, no-reply or undeliverable address, and a role address
 * when that is also on) is stopped with the email message at any risk level.
 */
final class DecisionPolicy
{
    /**
     * @param  bool  $emailGuidance  Whether email situations may be used: true only for submissions made by the visitor.
     * @param  bool  $helpFixEmail  Stop fixable email problems below the risk level too.
     * @param  bool  $helpFixRole  With $helpFixEmail, also stop role addresses below the risk level.
     * @param  bool  $canStop  Whether the caller can stop the submission. When false, nothing is stopped
     *                         below the risk level.
     */
    public function __construct(
        public readonly bool $blockingEnabled,
        public readonly RiskLevel $threshold,
        public readonly bool $emailGuidance = false,
        public readonly bool $helpFixEmail = false,
        public readonly bool $helpFixRole = false,
        public readonly bool $canStop = true,
    ) {
    }

    public function decide(AnalysisResult $result): Decision
    {
        $meetsThreshold = $result->level->meetsOrExceeds($this->threshold);

        if ($meetsThreshold && $this->blockingEnabled) {
            return new Decision(Outcome::Blocked, $result, null, Guidance::forBlocked($result, $this->emailGuidance));
        }

        if ($this->helpFixEmail && $this->emailGuidance && $this->canStop) {
            $situation = Guidance::email($result->email, $this->helpFixRole);
            if ($situation !== null) {
                return new Decision(Outcome::Blocked, $result, Decision::REASON_EMAIL_GUIDANCE, $situation);
            }
        }

        return new Decision($meetsThreshold ? Outcome::Flagged : Outcome::Allowed, $result);
    }
}
