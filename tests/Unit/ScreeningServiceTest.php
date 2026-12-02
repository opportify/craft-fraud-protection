<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\config\GeneralConfig;
use craft\console\Request as ConsoleRequest;
use craft\elements\User;
use craft\models\Site;
use craft\services\Config;
use craft\services\Sites;
use craft\web\Request;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\events\ScreeningEvent;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\Outcome;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use yii\log\Logger;
use yii\web\HeaderCollection;
use yii\web\Session as YiiSession;

final class ScreeningServiceTest extends TestCase
{
    use UsesFakeApp;

    /** @var array<mixed>|\ArrayAccess<int, mixed> */
    private array|\ArrayAccess $history = [];

    private static function settings(): Settings
    {
        $settings = new Settings();
        $settings->apiKey = 'test-key-placeholder';

        return $settings;
    }

    /**
     * Serves the given API responses through Craft's Guzzle client factory.
     *
     * @param  list<Response>  $responses
     */
    private function apiResponds(array $responses): void
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $config = $this->createMock(Config::class);
        $config->method('getConfigFromFile')->willReturn(['handler' => $stack]);
        $config->method('getGeneral')->willReturn($this->createMock(GeneralConfig::class));
        $this->app->config = $config;
    }

    private static function apiResult(int $score, string $level): Response
    {
        return new Response(200, [], (string) json_encode(['score' => $score, 'level' => $level, 'factors' => ['email:disposable']]));
    }

    private function sentRequest(): RequestInterface
    {
        $this->assertFalse(isset($this->history[1]), 'Exactly one request is sent.');
        $entry = $this->history[0] ?? null;
        $this->assertIsArray($entry);
        $this->assertInstanceOf(RequestInterface::class, $entry['request']);

        return $entry['request'];
    }

    private static function emailRequest(): ScreeningRequest
    {
        $request = new ScreeningRequest(SubmissionType::Registration);
        $request->email = 'jane.doe@example.com';

        return $request;
    }

    /**
     * A front-end site request from a visitor.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $body
     */
    private function visitorRequest(array $headers = [], array $body = [], ?int $impersonatorId = null): void
    {
        $headerCollection = new HeaderCollection();
        foreach ($headers as $name => $value) {
            $headerCollection->set($name, $value);
        }

        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsSiteRequest')->willReturn(true);
        $request->method('getUserIP')->willReturn('203.0.113.7');
        $request->method('getHeaders')->willReturn($headerCollection);
        $request->method('getBodyParam')->willReturnCallback(static fn (string $name): ?string => $body[$name] ?? null);
        $request->method('getHostName')->willReturn('fallback.example.com');
        $this->app->request = $request;

        $session = $this->createMock(YiiSession::class);
        $session->method('getIsActive')->willReturn(true);
        $session->method('get')->willReturnCallback(
            static fn (string $key): ?int => $key === User::IMPERSONATE_KEY ? $impersonatorId : null,
        );
        $this->app->session = $session;

        $site = $this->createMock(Site::class);
        $site->method('getBaseUrl')->willReturn('https://site.example.com/');
        $sites = $this->createMock(Sites::class);
        $sites->method('getCurrentSite')->willReturn($site);
        $this->app->sites = $sites;
    }

    public function test_sends_the_request_and_decides_on_the_result(): void
    {
        $this->installPlugin(self::settings());
        $this->apiResponds([self::apiResult(950, 'highest')]);

        $decision = (new Screening())->screen(self::emailRequest(), 'registration');

        $this->assertSame(Outcome::Flagged, $decision->outcome);
        $this->assertSame(950, $decision->result?->score);

        $sent = $this->sentRequest();
        $this->assertSame('test-key-placeholder', $sent->getHeaderLine('x-opportify-token'));
        $this->assertSame('opportify-craft-fraud-protection/1.0.0 craft/5.0.0', $sent->getHeaderLine('User-Agent'));
        $this->assertSame(
            ['email' => 'jane.doe@example.com', 'submissionType' => 'registration'],
            json_decode((string) $sent->getBody(), true),
        );
    }

    public function test_logs_one_line_without_personal_data(): void
    {
        $this->installPlugin(self::settings());
        $this->apiResponds([self::apiResult(950, 'highest')]);

        (new Screening())->screen(self::emailRequest(), 'registration');

        $this->assertSame(
            ['Fraud Protection: submissionType=registration outcome=flagged level=highest score=950 factors=email:disposable source=registration'],
            $this->app->logged(Logger::LEVEL_INFO),
        );
    }

    public function test_logging_can_be_turned_off(): void
    {
        $settings = self::settings();
        $settings->logResults = false;
        $this->installPlugin($settings);
        $this->apiResponds([self::apiResult(300, 'low')]);

        (new Screening())->screen(self::emailRequest());

        $this->assertSame([], $this->app->logged(Logger::LEVEL_INFO));
    }

    public function test_blocks_when_blocking_is_on_in_settings(): void
    {
        $settings = self::settings();
        $settings->blockingEnabled = true;
        $this->installPlugin($settings);
        $this->apiResponds([self::apiResult(950, 'highest')]);

        $this->assertTrue((new Screening())->screen(self::emailRequest())->isBlocked());
    }

    public function test_caller_can_override_the_blocking_setting(): void
    {
        $settings = self::settings();
        $settings->blockingEnabled = true;
        $this->installPlugin($settings);
        $this->apiResponds([self::apiResult(950, 'highest')]);

        $decision = (new Screening())->screen(self::emailRequest(), 'commerce', false);

        $this->assertSame(Outcome::Flagged, $decision->outcome);
    }

    public function test_is_skipped_without_an_api_key(): void
    {
        $this->installPlugin(new Settings());
        $this->apiResponds([]);

        $decision = (new Screening())->screen(self::emailRequest());

        $this->assertSame(Outcome::Skipped, $decision->outcome);
        $this->assertSame('no_api_key', $decision->reason);
        $this->assertFalse(isset($this->history[0]), 'No request is sent.');
    }

    public function test_is_skipped_without_email_or_ip(): void
    {
        $this->installPlugin(self::settings());
        $this->apiResponds([]);

        $decision = (new Screening())->screen(new ScreeningRequest(SubmissionType::ContactForm));

        $this->assertSame('no_email_or_ip', $decision->reason);
        $this->assertFalse(isset($this->history[0]), 'No request is sent.');
    }

    public function test_before_screen_listener_can_skip_screening(): void
    {
        $this->installPlugin(self::settings());
        $this->apiResponds([]);
        $screening = new Screening();
        $sources = [];
        $screening->on(Screening::EVENT_BEFORE_SCREEN, static function (ScreeningEvent $event) use (&$sources): void {
            $sources[] = $event->source;
            $event->isValid = false;
        });

        $decision = $screening->screen(self::emailRequest(), 'my-form');

        $this->assertSame(['my-form'], $sources);
        $this->assertSame(Outcome::Skipped, $decision->outcome);
        $this->assertSame('event', $decision->reason);
        $this->assertFalse(isset($this->history[0]), 'No request is sent.');
    }

    public function test_after_screen_listener_can_replace_the_decision(): void
    {
        $this->installPlugin(self::settings());
        $this->apiResponds([self::apiResult(300, 'low')]);
        $screening = new Screening();
        $replacement = new Decision(Outcome::Blocked, new AnalysisResult(300, RiskLevel::Low));
        $screening->on(Screening::EVENT_AFTER_SCREEN, static function (ScreeningEvent $event) use ($replacement): void {
            if ($event->decision?->outcome === Outcome::Allowed) {
                $event->decision = $replacement;
            }
        });

        $this->assertSame($replacement, $screening->screen(self::emailRequest()));
    }

    public function test_api_errors_fail_open_and_log_a_warning(): void
    {
        $settings = self::settings();
        $settings->blockingEnabled = true;
        $this->installPlugin($settings);
        $this->apiResponds([new Response(503)]);

        $decision = (new Screening())->screen(self::emailRequest());

        $this->assertSame(Outcome::Error, $decision->outcome);
        $this->assertSame('http_503', $decision->reason);
        $this->assertFalse($decision->isBlocked());
        $warnings = $this->app->logged(Logger::LEVEL_WARNING);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('HTTP 503', $warnings[0]);
        $this->assertStringNotContainsString('jane.doe@example.com', $warnings[0]);
        $this->assertStringNotContainsString('test-key-placeholder', $warnings[0]);
    }

    public function test_reuses_one_api_client(): void
    {
        $this->installPlugin(self::settings());
        $this->apiResponds([self::apiResult(300, 'low'), self::apiResult(400, 'low')]);
        $screening = new Screening();

        $screening->screen(self::emailRequest());
        $this->app->config = null;
        $decision = $screening->screen(self::emailRequest());

        $this->assertSame(400, $decision->result?->score);
    }

    public function test_blocked_message_comes_from_settings(): void
    {
        $settings = self::settings();
        $settings->blockedMessage = 'Please try again later.';
        $this->installPlugin($settings);

        $this->assertSame('Please try again later.', (new Screening())->getBlockedMessage());
    }

    public function test_visitor_request_gets_ip_context_and_browser_signals(): void
    {
        $this->visitorRequest(
            ['User-Agent' => 'Mozilla/5.0 (test)', 'Origin' => 'https://shop.example.com', 'Cookie' => 'session=secret'],
            ['opportifyToken' => 'tok_test', 'opportifyFormUUID' => 'form-uuid'],
        );

        $request = (new Screening())->createRequest(SubmissionType::LeadCapture);

        $this->assertSame([
            'userIp' => '203.0.113.7',
            'formData' => ['user_agent' => 'Mozilla/5.0 (test)'],
            'opportifyToken' => 'tok_test',
            'opportifyFormUUID' => 'form-uuid',
            'origin' => 'shop.example.com',
            'submissionType' => 'leadCapture',
        ], $request->toPayload());
    }

    public function test_origin_falls_back_to_the_site_url(): void
    {
        $this->visitorRequest([], ['opportifyToken' => 'tok_test', 'opportifyFormUUID' => 'form-uuid']);

        $this->assertSame('site.example.com', (new Screening())->createRequest(SubmissionType::LeadCapture)->origin);
    }

    public function test_browser_signals_need_both_token_and_form_id(): void
    {
        $this->visitorRequest(['User-Agent' => 'Mozilla/5.0 (test)'], ['opportifyToken' => 'tok_test']);

        $request = (new Screening())->createRequest(SubmissionType::LeadCapture);

        $this->assertSame('203.0.113.7', $request->userIp);
        $this->assertNull($request->opportifyToken);
        $this->assertNull($request->opportifyFormUUID);
        $this->assertNull($request->origin);
    }

    public function test_impersonated_requests_get_no_visitor_data(): void
    {
        $this->visitorRequest(['User-Agent' => 'Mozilla/5.0 (test)'], [], impersonatorId: 1);
        $screening = new Screening();

        $this->assertFalse($screening->isVisitorRequest());
        $this->assertSame(['submissionType' => 'registration'], $screening->createRequest(SubmissionType::Registration)->toPayload());
    }

    public function test_control_panel_requests_get_no_visitor_data(): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsSiteRequest')->willReturn(false);
        $request->expects($this->never())->method('getUserIP');
        $this->app->request = $request;
        $screening = new Screening();

        $this->assertFalse($screening->isVisitorRequest());
        $this->assertSame(['submissionType' => 'registration'], $screening->createRequest(SubmissionType::Registration)->toPayload());
    }

    public function test_console_requests_get_no_visitor_data(): void
    {
        $this->app->request = $this->createMock(ConsoleRequest::class);
        $screening = new Screening();

        $this->assertFalse($screening->isVisitorRequest());
        $this->assertSame(['submissionType' => 'registration'], $screening->createRequest(SubmissionType::Registration)->toPayload());
    }

    public function test_front_end_requests_are_visitor_requests(): void
    {
        $this->visitorRequest();

        $this->assertTrue((new Screening())->isVisitorRequest());
    }

    private static function apiResultWithSources(int $score, string $level): Response
    {
        return new Response(200, [], (string) json_encode([
            'score' => $score,
            'level' => $level,
            'factors' => ['email:disposable-domain'],
            'sources' => [
                'email' => ['emailType' => 'disposable', 'isFormatValid' => true, 'isDeliverable' => 'yes'],
                'ip' => ['connectionType' => 'tor', 'blocklisted' => ['isBlockListed' => false]],
            ],
        ]));
    }

    public function test_visitor_submission_gets_the_email_message_and_logs_it(): void
    {
        $this->visitorRequest();
        $settings = self::settings();
        $settings->blockingEnabled = true;
        $this->installPlugin($settings);
        $this->apiResponds([self::apiResultWithSources(990, 'highest')]);
        $screening = new Screening();

        $decision = $screening->screen(self::emailRequest(), 'registration');

        $this->assertTrue($decision->isBlocked());
        $this->assertTrue($screening->isEmailMessage($decision));
        $this->assertSame(Settings::DEFAULT_MESSAGES['email_disposable'], $screening->getMessage($decision));
        $this->assertStringContainsString(' message=email_disposable ', $this->app->logged(Logger::LEVEL_INFO)[0]);
    }

    public function test_non_visitor_submission_never_gets_email_guidance(): void
    {
        $settings = self::settings();
        $settings->blockingEnabled = true;
        $settings->helpFixEmail = true;
        $this->installPlugin($settings);
        $this->apiResponds([self::apiResultWithSources(990, 'highest')]);
        $screening = new Screening();

        $decision = $screening->screen(self::emailRequest(), 'custom');

        $this->assertFalse($screening->isEmailMessage($decision));
        $this->assertSame(Settings::DEFAULT_MESSAGES['network_high_risk'], $screening->getMessage($decision));
    }

    public function test_help_fix_email_stops_a_low_risk_visitor_submission_unless_the_caller_cannot_stop_it(): void
    {
        $this->visitorRequest();
        $settings = self::settings();
        $settings->helpFixEmail = true;
        $this->installPlugin($settings);
        $this->apiResponds([self::apiResultWithSources(300, 'low'), self::apiResultWithSources(300, 'low')]);
        $screening = new Screening();

        $this->assertTrue($screening->screen(self::emailRequest())->isBlocked());
        $this->assertFalse($screening->screen(self::emailRequest(), 'commerce', false, false)->isBlocked());
    }
}
