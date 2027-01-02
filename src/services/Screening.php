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
use opportify\fraudprotection\screening\Situation;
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
 *     // reject the submission with $screening->getMessage($decision),
 *     // on the email field when $screening->isEmailMessage($decision)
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
            $origin = $headers->get('Origin');
            $request->origin = RequestContext::originHost(
                is_string($origin) ? $origin : null,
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
     * @param  bool  $canStop  Whether the caller can stop the submission. Pass false when the result is
     *                         only recorded, so “Help visitors fix email problems” never reports a block.
     */
    public function screen(ScreeningRequest $request, string $source = 'custom', ?bool $blockingEnabled = null, bool $canStop = true): Decision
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
            default => $this->callApi($request, $settings, $blockingEnabled ?? $settings->blockingEnabled, $canStop),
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
     * The generic message shown to visitors whose submission is blocked.
     */
    public function getBlockedMessage(): string
    {
        return $this->getSituationMessage(Situation::Generic);
    }

    /**
     * The most specific message for a blocked decision, translated in the
     * `site` category. Decisions without a situation get the generic message.
     */
    public function getMessage(Decision $decision): string
    {
        return $this->getSituationMessage(
            $decision->situation ?? Situation::Generic,
            $decision->result?->email?->correction,
        );
    }

    /**
     * Whether a blocked decision's message is about the email address, so it
     * belongs on the email field.
     */
    public function isEmailMessage(Decision $decision): bool
    {
        return $decision->situation?->isEmail() ?? false;
    }

    /**
     * The message of a situation, translated in the `site` category. For a
     * correction, `{suggestion}` is replaced with the suggested address; when
     * there is no suggestion the generic message is used instead.
     */
    public function getSituationMessage(Situation $situation, ?string $suggestion = null): string
    {
        if ($situation === Situation::EmailCorrection && ($suggestion === null || $suggestion === '')) {
            $situation = Situation::Generic;
        }

        $message = $this->translate($this->settings()->getMessage($situation));

        return $situation === Situation::EmailCorrection
            ? str_replace('{suggestion}', (string) $suggestion, $message)
            : $message;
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

    /**
     * Translates a visitor-facing message in the `site` category, so sites
     * can translate each message with Craft's static translations.
     */
    protected function translate(string $message): string
    {
        return Craft::t('site', $message);
    }

    private function callApi(ScreeningRequest $request, Settings $settings, bool $blockingEnabled, bool $canStop): Decision
    {
        try {
            $result = $this->client($settings)->analyze($request->toPayload());
        } catch (ApiException $e) {
            // Fail open: a fraud check must never stop a site's forms working.
            Craft::warning($e->getMessage().' The submission was allowed.', self::LOG_CATEGORY);

            return Decision::error($e->reasonCode());
        }

        return self::policy($settings, $blockingEnabled, $this->isVisitorRequest(), $canStop)->decide($result);
    }

    /**
     * The decision policy for the settings. Email guidance applies only to
     * submissions made by the visitor: never to control panel, console, API
     * or imported submissions.
     */
    public static function policy(Settings $settings, bool $blockingEnabled, bool $visitorRequest, bool $canStop = true): DecisionPolicy
    {
        return new DecisionPolicy(
            $blockingEnabled,
            $settings->getRiskThreshold(),
            emailGuidance: $visitorRequest,
            helpFixEmail: $settings->helpFixEmail,
            helpFixRole: $settings->helpFixRoleAddress,
            canStop: $canStop,
        );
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

    protected function settings(): Settings
    {
        /** @var Settings $settings */
        $settings = Plugin::getInstance()->getSettings();

        return $settings;
    }
}
