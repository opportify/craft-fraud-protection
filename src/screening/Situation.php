<?php

namespace opportify\fraudprotection\screening;

/**
 * Why a submission was stopped, used to pick the message the visitor sees.
 *
 * Email situations are shown on the email field when the form supports field
 * errors. Network situations and {@see Situation::Generic} are form-level.
 * Messages never reveal the score, the level or factor codes.
 */
enum Situation: string
{
    case EmailCorrection = 'email_correction';
    case EmailInvalid = 'email_invalid';
    case EmailDisposable = 'email_disposable';
    case EmailNoReply = 'email_noreply';
    case EmailUndeliverable = 'email_undeliverable';
    case EmailRole = 'email_role';
    case NetworkHighRisk = 'network_high_risk';
    case NetworkBlocklisted = 'network_blocklisted';
    case NetworkUnverified = 'network_unverified';
    case Generic = 'generic';

    public function isEmail(): bool
    {
        return str_starts_with($this->value, 'email_');
    }
}
