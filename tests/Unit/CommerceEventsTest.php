<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\base\FieldInterface;
use craft\commerce\elements\Order;
use craft\commerce\errors\PaymentException;
use craft\commerce\events\ProcessPaymentEvent;
use craft\commerce\services\Payments;
use craft\db\Command;
use craft\db\Connection;
use craft\elements\Address;
use craft\errors\InvalidFieldException;
use craft\models\FieldLayout;
use craft\web\Request;
use craft\web\View;
use opportify\fraudprotection\integrations\commerce\Checkout;
use opportify\fraudprotection\integrations\commerce\CheckoutMapper;
use opportify\fraudprotection\integrations\commerce\OrderResults;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use yii\base\Event;
use yii\db\QueryBuilder;
use yii\log\Logger;

/**
 * The Commerce event handlers, the billing address mapping and the stored
 * order results.
 */
final class CommerceEventsTest extends TestCase
{
    use UsesFakeApp;

    private static function blockingSettings(): Settings
    {
        $settings = new Settings();
        $settings->blockCommerceCheckouts = true;

        return $settings;
    }

    private function order(?int $id = 42, bool $isCompleted = false, ?Address $billing = null): Order&MockObject
    {
        $order = $this->createMock(Order::class);
        $order->id = $id;
        $order->isCompleted = $isCompleted;
        $order->method('getEmail')->willReturn('jane.doe@example.com');
        $order->method('getBillingAddress')->willReturn($billing);

        return $order;
    }

    /**
     * @param  list<string>|null  $action
     */
    private function request(?array $action = ['commerce', 'payments', 'pay'], bool $isCpRequest = false): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsCpRequest')->willReturn($isCpRequest);
        $request->method('getActionSegments')->willReturn($action);
        $this->app->request = $request;
    }

    /**
     * A database that expects one upsert of the order result row.
     *
     * @param  array<string, mixed>  $row
     */
    private function expectUpsert(array $row): void
    {
        $command = $this->createMock(Command::class);
        $command->expects($this->once())->method('upsert')->with(OrderResults::TABLE, $row)->willReturnSelf();
        $command->expects($this->once())->method('execute')->willReturn(1);

        $db = $this->createMock(Connection::class);
        $db->method('createCommand')->willReturn($command);
        $this->app->db = $db;
    }

    /**
     * A database whose order result query returns this row.
     *
     * @param  array<string, mixed>|false  $row
     */
    private function storedRow(array|false $row): void
    {
        $builder = $this->createMock(QueryBuilder::class);
        $builder->method('build')->willReturn(['SELECT 1', []]);

        $command = $this->createMock(Command::class);
        $command->method('queryOne')->willReturn($row);

        $db = $this->createMock(Connection::class);
        $db->method('getQueryBuilder')->willReturn($builder);
        $db->method('createCommand')->willReturn($command);
        $this->app->db = $db;
    }

    public function test_registers_payment_and_completion_handlers(): void
    {
        $this->request(isCpRequest: false);
        $view = $this->createMock(View::class);
        $view->expects($this->never())->method('hook');
        $this->app->view = $view;

        Checkout::register();

        $this->assertTrue(Event::hasHandlers(Payments::class, Payments::EVENT_BEFORE_PROCESS_PAYMENT));
        $this->assertTrue(Event::hasHandlers(Order::class, Order::EVENT_BEFORE_COMPLETE_ORDER));
    }

    public function test_adds_the_order_panel_on_control_panel_requests(): void
    {
        $this->request(isCpRequest: true);
        $view = $this->createMock(View::class);
        $view->expects($this->once())->method('hook')->with(Checkout::ORDER_DETAILS_HOOK, [Checkout::class, 'renderOrderDetails']);
        $this->app->view = $view;

        Checkout::register();
    }

    public function test_blocked_payment_throws_the_blocked_message_and_stores_the_result(): void
    {
        $this->request();
        $this->installPlugin(self::blockingSettings(), FakeScreening::withLevel(RiskLevel::Highest, 950));
        $this->expectUpsert([
            'orderId' => 42,
            'outcome' => 'blocked',
            'score' => 950,
            'level' => 'highest',
            'factors' => '["email:disposable","ip:datacenter"]',
            'reason' => null,
        ]);

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage(FakeScreening::BLOCKED_MESSAGE);

        Checkout::handleBeforeProcessPayment(new ProcessPaymentEvent(['order' => $this->order()]));
    }

    public function test_allowed_payment_continues(): void
    {
        $this->request();
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(self::blockingSettings(), $screening);
        $this->expectUpsert([
            'orderId' => 42,
            'outcome' => 'allowed',
            'score' => 300,
            'level' => 'low',
            'factors' => '["email:disposable","ip:datacenter"]',
            'reason' => null,
        ]);

        Checkout::handleBeforeProcessPayment(new ProcessPaymentEvent(['order' => $this->order()]));

        $this->assertSame('jane.doe@example.com', $screening->onlyPayload()['email']);
    }

    public function test_a_failed_result_save_does_not_stop_the_checkout(): void
    {
        $this->request();
        $this->installPlugin(self::blockingSettings(), FakeScreening::withLevel(RiskLevel::Low, 300));

        Checkout::handleBeforeProcessPayment(new ProcessPaymentEvent(['order' => $this->order()]));

        $warnings = $this->app->logged(Logger::LEVEL_WARNING);
        $this->assertCount(1, $warnings);
        $this->assertStringStartsWith('Fraud Protection: the result could not be saved on the order', $warnings[0]);
    }

    public function test_payments_on_completed_orders_are_not_screened(): void
    {
        $this->request();
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);
        $this->installPlugin(self::blockingSettings(), $screening);

        Checkout::handleBeforeProcessPayment(new ProcessPaymentEvent(['order' => $this->order(isCompleted: true)]));

        $this->assertSame([], $screening->calls);
    }

    public function test_payments_are_not_screened_when_the_setting_is_off(): void
    {
        $this->request();
        $settings = self::blockingSettings();
        $settings->screenCommerceCheckouts = false;
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);
        $this->installPlugin($settings, $screening);

        Checkout::handleBeforeProcessPayment(new ProcessPaymentEvent(['order' => $this->order()]));

        $this->assertSame([], $screening->calls);
    }

    public function test_checkout_without_payment_is_recorded_but_not_blocked(): void
    {
        $this->request(['commerce', 'cart', 'complete']);
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);
        $this->installPlugin(self::blockingSettings(), $screening);
        $this->expectUpsert([
            'orderId' => 42,
            'outcome' => 'flagged',
            'score' => 950,
            'level' => 'highest',
            'factors' => '["email:disposable","ip:datacenter"]',
            'reason' => null,
        ]);

        Checkout::handleBeforeCompleteOrder(new Event(['sender' => $this->order()]));

        $this->assertFalse($screening->calls[0]['blocking']);
    }

    public function test_unsaved_orders_are_screened_without_storing_a_result(): void
    {
        $this->request(['commerce', 'cart', 'complete']);
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);
        $this->installPlugin(self::blockingSettings(), $screening);

        Checkout::handleBeforeCompleteOrder(new Event(['sender' => $this->order(id: null)]));

        $this->assertCount(1, $screening->calls);
        $this->assertSame([], $this->app->logged(Logger::LEVEL_WARNING));
    }

    public function test_orders_completed_by_other_actions_are_not_screened(): void
    {
        $this->request(['commerce', 'orders', 'save']);
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);
        $this->installPlugin(self::blockingSettings(), $screening);

        Checkout::handleBeforeCompleteOrder(new Event(['sender' => $this->order()]));
        Checkout::handleBeforeCompleteOrder(new Event(['sender' => new \stdClass()]));

        $this->assertSame([], $screening->calls);
    }

    public function test_order_panel_shows_the_stored_result(): void
    {
        $this->storedRow([
            'outcome' => 'flagged',
            'score' => '880',
            'level' => 'high',
            'factors' => '["email:disposable"]',
            'reason' => null,
            'dateUpdated' => '2026-12-01 10:00:00',
        ]);
        $view = $this->createMock(View::class);
        $view->expects($this->once())->method('renderTemplate')
            ->with('opportify-fraud-protection/_commerce/order-details', $this->callback(
                static fn (array $variables): bool => $variables['result']['score'] === 880
                    && $variables['result']['factors'] === ['email:disposable']
                    && count($variables['factorDescriptions']) === 1,
            ))
            ->willReturn('<div>panel</div>');
        $this->app->view = $view;
        $context = ['order' => $this->order()];

        $this->assertSame('<div>panel</div>', Checkout::renderOrderDetails($context));
    }

    public function test_order_panel_is_empty_without_a_stored_result(): void
    {
        $this->storedRow(false);
        $context = ['order' => $this->order()];

        $this->assertSame('', Checkout::renderOrderDetails($context));
    }

    public function test_order_panel_is_empty_when_the_result_cannot_be_read(): void
    {
        $context = ['order' => $this->order()];

        $this->assertSame('', Checkout::renderOrderDetails($context));
    }

    public function test_order_panel_is_empty_for_unsaved_or_missing_orders(): void
    {
        $unsaved = ['order' => $this->order(id: null)];
        $missing = [];

        $this->assertSame('', Checkout::renderOrderDetails($unsaved));
        $this->assertSame('', Checkout::renderOrderDetails($missing));
    }

    /**
     * @param  array<string, mixed>  $phoneFields  Handle => value of the custom fields on the address layout.
     */
    private function address(array $phoneFields = [], bool $hasLayout = true, bool $phoneThrows = false): Address&MockObject
    {
        $address = $this->createMock(Address::class);
        $address->firstName = 'Jane';
        $address->lastName = 'Doe';
        $address->fullName = 'Jane Doe';
        $address->organization = 'Acme';
        $address->addressLine1 = '1 Main St';
        $address->addressLine2 = 'Suite 2';
        $address->locality = 'Springfield';
        $address->administrativeArea = 'IL';
        $address->countryCode = 'US';
        $address->postalCode = '62701';

        $layout = null;
        if ($hasLayout) {
            $layout = $this->createMock(FieldLayout::class);
            $layout->method('getFieldByHandle')->willReturnCallback(
                fn (string $handle): ?FieldInterface => array_key_exists($handle, $phoneFields) ? $this->createMock(FieldInterface::class) : null,
            );
        }
        $address->method('getFieldLayout')->willReturn($layout);

        if ($phoneThrows) {
            $address->method('getFieldValue')->willThrowException(new InvalidFieldException('phone'));
        } else {
            $address->method('getFieldValue')->willReturnCallback(static fn (string $handle): mixed => $phoneFields[$handle] ?? null);
        }

        return $address;
    }

    public function test_reads_the_billing_address_and_a_custom_phone_field(): void
    {
        $this->assertSame([
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'fullName' => 'Jane Doe',
            'companyName' => 'Acme',
            'phone' => '+14155551234',
            'address1' => '1 Main St',
            'address2' => 'Suite 2',
            'city' => 'Springfield',
            'region' => 'IL',
            'country' => 'US',
            'postalCode' => '62701',
        ], CheckoutMapper::fromAddress($this->address(['phoneNumber' => '+14155551234'])));
    }

    public function test_billing_address_without_a_phone_field(): void
    {
        $this->assertNull(CheckoutMapper::fromAddress($this->address())['phone']);
        $this->assertNull(CheckoutMapper::fromAddress($this->address(hasLayout: false))['phone']);
        $this->assertNull(CheckoutMapper::fromAddress($this->address(['phone' => 'x'], phoneThrows: true))['phone']);
    }

    public function test_no_billing_address(): void
    {
        $this->assertSame([], CheckoutMapper::fromAddress(null));
    }
}
