<?php

namespace opportify\fraudprotection\screening;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;

/**
 * Picks the most specific situation for a result, following the order of
 * the Fraud Protection implementation guide:
 *
 * 1. a correction is available, 2. invalid format, 3. disposable,
 * 4. no-reply, 5. undeliverable, 6. role address, 7. network problems (only
 * when the level is high or highest), 8. otherwise the generic message.
 *
 * Every signal may be missing; a missing signal never matches.
 *
 * @see https://www.opportify.ai/docs/fraud-protection/api-implementation-guide
 */
final class Guidance
{
    /** Connection types that call for a different network. */
    public const HIGH_RISK_CONNECTIONS = ['tor', 'open-proxy'];

    /** Connection types that could not be verified as a regular network. */
    public const UNVERIFIED_CONNECTIONS = ['cloud-provider', 'vpn'];

    /**
     * The situation of a blocked submission.
     *
     * @param  bool  $emailGuidance  Whether email situations may be used. False for submissions that do
     *                               not come from the visitor (control panel, console, API, imports).
     */
    public static function forBlocked(AnalysisResult $result, bool $emailGuidance): Situation
    {
        if ($emailGuidance) {
            $email = self::email($result->email, true);
            if ($email !== null) {
                return $email;
            }
        }

        if ($result->level->meetsOrExceeds(RiskLevel::High)) {
            $network = self::network($result->ip);
            if ($network !== null) {
                return $network;
            }
        }

        return Situation::Generic;
    }

    /**
     * The email situation a visitor can fix, or null when the address shows none.
     *
     * @param  bool  $includeRole  Whether a role address (such as `info@`) counts.
     */
    public static function email(?EmailSignals $email, bool $includeRole): ?Situation
    {
        if ($email === null) {
            return null;
        }

        return match (true) {
            $email->correction !== null => Situation::EmailCorrection,
            $email->formatValid === false => Situation::EmailInvalid,
            $email->type === 'disposable' => Situation::EmailDisposable,
            $email->noReply === true => Situation::EmailNoReply,
            $email->deliverable === 'no' => Situation::EmailUndeliverable,
            $includeRole && $email->roleAddress === true => Situation::EmailRole,
            default => null,
        };
    }

    /**
     * The network situation, or null when the connection shows none. Callers
     * only use it when the overall level is high or highest.
     */
    public static function network(?IpSignals $ip): ?Situation
    {
        if ($ip === null) {
            return null;
        }

        return match (true) {
            in_array($ip->connectionType, self::HIGH_RISK_CONNECTIONS, true) => Situation::NetworkHighRisk,
            $ip->blocklisted === true => Situation::NetworkBlocklisted,
            in_array($ip->connectionType, self::UNVERIFIED_CONNECTIONS, true) => Situation::NetworkUnverified,
            default => null,
        };
    }
}
