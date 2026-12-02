<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\elements\User;
use craft\web\Request;
use craft\web\User as WebUser;
use opportify\fraudprotection\integrations\UserRegistration;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use yii\base\Event;
use yii\base\ModelEvent;

final class UserRegistrationTest extends TestCase
{
    use UsesFakeApp;

    /**
     * @param  list<string>  $action
     */
    private function siteRequest(array $action = ['users', 'save-user'], bool $isGuest = true, bool $isSiteRequest = true): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsSiteRequest')->willReturn($isSiteRequest);
        $request->method('getActionSegments')->willReturn($action);
        $this->app->request = $request;

        $user = $this->createMock(WebUser::class);
        $user->method('getIsGuest')->willReturn($isGuest);
        $this->app->user = $user;
    }

    private function newUser(): User&MockObject
    {
        $user = $this->createMock(User::class);
        $user->id = null;
        $user->email = 'jane.doe@example.com';
        $user->firstName = 'Jane';
        $user->lastName = 'Doe';
        $user->fullName = 'Jane Doe';
        $user->username = 'janedoe';

        return $user;
    }

    private static function validate(User $user): ModelEvent
    {
        $event = new ModelEvent(['sender' => $user]);
        UserRegistration::handleBeforeValidate($event);

        return $event;
    }

    public function test_registers_on_user_validation(): void
    {
        UserRegistration::register();

        $this->assertTrue(Event::hasHandlers(User::class, User::EVENT_BEFORE_VALIDATE));
    }

    public function test_sends_the_new_user_details(): void
    {
        $this->siteRequest();
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(new Settings(), $screening);

        $this->assertTrue(self::validate($this->newUser())->isValid);

        $this->assertSame('registration', $screening->calls[0]['source']);
        $this->assertSame([
            'email' => 'jane.doe@example.com',
            'userIp' => '203.0.113.7',
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'fullName' => 'Jane Doe',
            'username' => 'janedoe',
            'formData' => ['user_agent' => 'Mozilla/5.0 (test)'],
            'opportifyToken' => 'tok_test',
            'opportifyFormUUID' => 'form-uuid',
            'origin' => 'shop.example.com',
            'submissionType' => 'registration',
        ], $screening->onlyPayload());
    }

    public function test_uses_the_unverified_email_and_skips_a_username_equal_to_it(): void
    {
        $this->siteRequest();
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(new Settings(), $screening);
        $user = $this->newUser();
        $user->email = null;
        $user->unverifiedEmail = 'new@example.com';
        $user->username = 'new@example.com';

        self::validate($user);

        $payload = $screening->onlyPayload();
        $this->assertSame('new@example.com', $payload['email']);
        $this->assertArrayNotHasKey('username', $payload);
    }

    public function test_a_blocked_registration_gets_an_email_error(): void
    {
        $this->siteRequest();
        $this->installPlugin(new Settings(), FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true));
        $user = $this->newUser();
        $user->expects($this->once())->method('addError')->with('email', FakeScreening::BLOCKED_MESSAGE);

        $this->assertFalse(self::validate($user)->isValid);
    }

    public function test_revalidating_the_same_user_screens_it_once(): void
    {
        $this->siteRequest();
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);
        $user = $this->newUser();
        $user->expects($this->exactly(2))->method('addError');

        $this->assertFalse(self::validate($user)->isValid);
        $this->assertFalse(self::validate($user)->isValid);
        $this->assertCount(1, $screening->calls);
    }

    public function test_monitor_mode_lets_a_risky_registration_through(): void
    {
        $this->siteRequest();
        $this->installPlugin(new Settings(), FakeScreening::withLevel(RiskLevel::Highest, 950));
        $user = $this->newUser();
        $user->expects($this->never())->method('addError');

        $this->assertTrue(self::validate($user)->isValid);
    }

    public function test_setting_off_skips_screening(): void
    {
        $this->siteRequest();
        $settings = new Settings();
        $settings->screenRegistrations = false;
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin($settings, $screening);

        $this->assertTrue(self::validate($this->newUser())->isValid);
        $this->assertSame([], $screening->calls);
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: bool, 2: bool, 3: int|null}>
     */
    public static function notPublicRegistrations(): iterable
    {
        yield 'existing user' => [['users', 'save-user'], true, true, 5];
        yield 'logged-in user' => [['users', 'save-user'], false, true, null];
        yield 'control panel request' => [['users', 'save-user'], true, false, null];
        yield 'other action' => [['users', 'save-address'], true, true, null];
    }

    /**
     * @param  list<string>  $action
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('notPublicRegistrations')]
    public function test_only_public_registrations_are_screened(array $action, bool $isGuest, bool $isSiteRequest, ?int $userId): void
    {
        $this->siteRequest($action, $isGuest, $isSiteRequest);
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);
        $user = $this->newUser();
        $user->id = $userId;

        $this->assertTrue(self::validate($user)->isValid);
        $this->assertSame([], $screening->calls);
    }

    public function test_console_requests_are_not_screened(): void
    {
        $this->app->request = $this->createMock(\craft\console\Request::class);
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);
        $this->installPlugin(new Settings(), $screening);

        $this->assertTrue(self::validate($this->newUser())->isValid);
        $this->assertSame([], $screening->calls);
    }
}
