<?php

namespace opportify\fraudprotection\events;

use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\ScreeningRequest;
use yii\base\Event;

/**
 * Triggered before and after a submission is screened.
 *
 * - `beforeScreen`: change {@see $request} (for example to remove a field), or
 *   set {@see $isValid} to false to skip screening.
 * - `afterScreen`: read or replace {@see $decision}, for example to store the
 *   result on your own element or to apply custom blocking rules.
 */
class ScreeningEvent extends Event
{
    public ScreeningRequest $request;

    /** Set on `afterScreen` only. */
    public ?Decision $decision = null;

    /** Where the submission came from: `registration`, `contact-form`, `formie` or a custom value. */
    public string $source = 'custom';

    /** Set to false on `beforeScreen` to skip screening this submission. */
    public bool $isValid = true;
}
