<?php

namespace opportify\fraudprotection\services;

use Craft;
use craft\elements\User as UserElement;
use craft\helpers\Session;
use craft\web\Request;
use opportify\fraudprotection\api\ApiException;
use opportify\fraudprotection\api\Client;
use opportify\fraudprotection\events\ScreeningEvent;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\DecisionPolicy;
use opportify\fraudprotection\screening\RequestContext;
use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use yii\base\Component;

/**
 * Sends submissions to Fraud Protection and decides what to do with them.
 *
 * Use it from your own code to screen custom forms:
 *
 * ```php
 * use opportify\fraudprotection\Plugin;
 * use opportify\fraudprotection\screening\SubmissionType;
 *
 * $screening = Plugin::getInstance()->getScreening();
 * $request = $screening->createRequest(SubmissionType::LeadCapture);
 * $request->email = $email;
 * $decision = $screening->screen($request, 'my-form');
 *
 * if ($decision->isBlocked()) {
 *     // reject the submission
 * }
 * ```
 */
class Screening extends Component
{
    /** @event ScreeningEvent Before a request is sent. Set `$event->isValid = false` to skip it. */
    public const EVENT_BEFORE_SCREEN = 'beforeScreen';

    /** @event ScreeningEvent After a decision is made. `$event->decision` may be replaced. */
    public const EVENT_AFTER_SCREEN = 'afterScreen';

    public const LOG_CATEGORY = 'opportify-fraud-protection';

    private ?Client $client = null;

    /**
     * Creates a request for the current web request.
     *
     * On a front-end site request it is filled with the visitor's IP
     * address, the Request Context headers (user agent, accept language,
     * referrer and Client Hints) and, when the form posted them, the Opportify
     * browser script's token and form ID together with the page hostname as
     * `origin` (from the browser's `Origin` header, else the site URL).
     * Console requests, control panel requests and requests made while an
     * admin is impersonating a user get none of these, because they describe
     * the person acting, not the visitor the submission belongs to.
     */
    public function createRequest(SubmissionType $type): ScreeningRequest
    {
        $request = new ScreeningRequest($type);
        $web = Craft::$app->getRequest();

        if (! $web instanceof Request || ! self::isVisitorWebRequest($web)) {
            return $request;
        }

        $request->userIp = $web->getUserIP();

        $headers = $web->getHeaders();
        $request->requestContext = RequestContext::fromHeaders(
            static fn (string $name): mixed => $headers->get($name),
        );

        $token = $web->getBodyParam('opportifyToken');
        $formUuid = $web->getBodyParam('opportifyFormUUID');
        if (is_string($token) && $token !== '' && is_string($formUuid) && $formUuid !== '') {
            $request->opportifyToken = $token;
            $request->opportifyFormUUID = $formUuid;
            $request->origin = RequestContext::originHost(
                $headers->get('Origin'),
                Craft::$app->getSites()->getCurrentSite()->getBaseUrl(),
                $web->getHostName(),
            );
        }

        return $request;
    }

    /**
     * Screens a submission. Never throws: when the API cannot be reached the
     * decision is {@see \opportify\fraudprotection\screening\Outcome::Error}
     * and the submission should continue.
     *
     * @param  string  $source  Where the submission came from, passed to event listeners.
     * @param  bool|null  $blockingEnabled  Whether a result at or above the risk level blocks the
     *                                      submission. Null uses the “Block risky submissions” setting.
     */
    public function screen(ScreeningRequest $request, string $source = 'custom', ?bool $blockingEnabled = null): Decision
    {
        $settings = $this->settings();

        $before = new ScreeningEvent(['request' => $request, 'source' => $source]);
        if ($this->hasEventHandlers(self::EVENT_BEFORE_SCREEN)) {
            $this->trigger(self::EVENT_BEFORE_SCREEN, $before);
        }

        $decision = match (true) {
            ! $before->isValid => Decision::skipped('event'),
            $settings->getApiKey() === '' => Decision::skipped('no_api_key'),
            ! $request->isScreenable() => Decision::skipped('no_email_or_ip'),
            default => $this->callApi($request, $settings, $blockingEnabled ?? $settings->blockingEnabled),
        };

        if ($this->hasEventHandlers(self::EVENT_AFTER_SCREEN)) {
            $after = new ScreeningEvent(['request' => $request, 'source' => $source, 'decision' => $decision]);
            $this->trigger(self::EVENT_AFTER_SCREEN, $after);
            $decision = $after->decision ?? $decision;
        }

        if ($settings->logResults) {
            Craft::info($decision->summary($request->submissionType).' source='.$source, self::LOG_CATEGORY);
        }

        return $decision;
    }

    /**
     * The message shown to visitors whose submission is blocked.
     */
    public function getBlockedMessage(): string
    {
        return Craft::t('site', $this->settings()->blockedMessage);
    }

    /**
     * Whether the current request was made by the visitor whose submission is
     * screened: a front-end site web request, not a console or control panel
     * request, and not an admin impersonating a user.
     */
    public function isVisitorRequest(): bool
    {
        $web = Craft::$app->getRequest();

        return $web instanceof Request && self::isVisitorWebRequest($web);
    }

    private function callApi(ScreeningRequest $request, Settings $settings, bool $blockingEnabled): Decision
    {
        try {
            $result = $this->client($settings)->analyze($request->toPayload());
        } catch (ApiException $e) {
            // Fail open: a fraud check must never stop a site's forms working.
            Craft::warning($e->getMessage().' The submission was allowed.', self::LOG_CATEGORY);

            return Decision::error($e->reasonCode());
        }

        return (new DecisionPolicy($blockingEnabled, $settings->getRiskThreshold()))->decide($result);
    }

    private static function isVisitorWebRequest(Request $web): bool
    {
        if ($web->getIsConsoleRequest() || ! $web->getIsSiteRequest()) {
            return false;
        }

        // Read from the session so this works before Craft 5.6 added User::getImpersonatorId().
        return Session::get(UserElement::IMPERSONATE_KEY) === null;
    }

    private function client(Settings $settings): Client
    {
        if ($this->client === null) {
            $this->client = new Client(
                Craft::createGuzzleClient(),
                $settings->getApiKey(),
                $settings->timeout,
                sprintf('opportify-craft-fraud-protection/%s craft/%s', Plugin::getInstance()->getVersion(), Craft::$app->getVersion()),
            );
        }

        return $this->client;
    }

    private function settings(): Settings
    {
        /** @var Settings $settings */
        $settings = Plugin::getInstance()->getSettings();

        return $settings;
    }
}
