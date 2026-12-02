<?php

namespace opportify\fraudprotection\integrations\commerce;

use Craft;
use craft\commerce\elements\Order;
use craft\commerce\errors\PaymentException;
use craft\commerce\events\ProcessPaymentEvent;
use craft\commerce\services\Payments;
use craft\web\Request;
use opportify\fraudprotection\helpers\FactorDescriber;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;
use Throwable;
use yii\base\Event;

/**
 * Screens Craft Commerce checkouts (https://craftcms.com/commerce).
 *
 * Payments: the check runs on the `beforeProcessPaymentEvent` event of
 * Commerce's payments service. Commerce triggers it from the customer's
 * `commerce/payments/pay` request after it has validated and recalculated
 * the cart and before the gateway is called, so a blocked checkout is never
 * charged and the order is not completed. Commerce shows the most specific
 * message as the payment error (a form-level error: email messages tell the
 * customer to check the order's email address).
 *
 * Checkout without payment (`commerce/cart/complete`, when the store allows
 * it): Commerce has no event that can stop this completion, so the order is
 * screened on the order's `beforeCompleteOrder` event and the result is only
 * recorded.
 *
 * The latest result of each order is stored by {@see OrderResults} and shown
 * on the order's control panel page. Orders created or paid in the control
 * panel or from the console, and payments made while an admin impersonates a
 * customer, are not screened.
 */
final class Checkout
{
    public const PLUGIN_HANDLE = 'commerce';

    public const SOURCE = 'commerce';

    /** Control panel template hook on the order edit page. */
    public const ORDER_DETAILS_HOOK = 'cp.commerce.order.edit.details';

    /**
     * @param  callable(string): bool  $isPluginEnabled
     */
    public static function isAvailable(callable $isPluginEnabled): bool
    {
        return $isPluginEnabled(self::PLUGIN_HANDLE) && class_exists(Payments::class);
    }

    public static function register(): void
    {
        Event::on(Payments::class, Payments::EVENT_BEFORE_PROCESS_PAYMENT, [self::class, 'handleBeforeProcessPayment']);
        Event::on(Order::class, Order::EVENT_BEFORE_COMPLETE_ORDER, [self::class, 'handleBeforeCompleteOrder']);

        $request = Craft::$app->getRequest();
        if ($request instanceof Request && ! $request->getIsConsoleRequest() && $request->getIsCpRequest()) {
            Craft::$app->getView()->hook(self::ORDER_DETAILS_HOOK, [self::class, 'renderOrderDetails']);
        }
    }

    /**
     * @throws PaymentException when the checkout is blocked. Commerce's
     *                          payment controller shows its message to the customer.
     */
    public static function handleBeforeProcessPayment(ProcessPaymentEvent $event): void
    {
        $order = $event->order;

        // A payment towards an order that is already complete is not a checkout.
        if ($order->isCompleted) {
            return;
        }

        $message = self::screenOrder($order, true);
        if ($message !== null) {
            throw new PaymentException($message);
        }
    }

    public static function handleBeforeCompleteOrder(Event $event): void
    {
        $order = $event->sender;
        $request = Craft::$app->getRequest();

        if (! $order instanceof Order || ! $request instanceof Request || $request->getIsConsoleRequest()
            || $request->getActionSegments() !== ['commerce', 'cart', 'complete']) {
            return;
        }

        // Completion cannot be stopped from this event: record the result only.
        self::screenOrder($order, false);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function renderOrderDetails(array &$context): string
    {
        $order = $context['order'] ?? null;
        if (! $order instanceof Order || $order->id === null) {
            return '';
        }

        try {
            $result = OrderResults::find($order->id);
        } catch (Throwable) {
            return '';
        }

        if ($result === null) {
            return '';
        }

        return Craft::$app->getView()->renderTemplate('opportify-fraud-protection/_commerce/order-details', [
            'result' => $result,
            'factorDescriptions' => FactorDescriber::describeAll($result['factors']),
        ]);
    }

    /**
     * Screens a checkout.
     *
     * @param  array<string, mixed>  $billing  Billing address as request properties, see {@see CheckoutMapper::fromAddress()}.
     * @param  bool  $canBlock  Whether the caller can stop the checkout.
     * @return Decision|null Null when checkouts are not screened (setting off, or not a visitor request).
     */
    public static function screen(Settings $settings, Screening $screening, ?string $email, array $billing, bool $canBlock): ?Decision
    {
        if (! $settings->screenCommerceCheckouts || ! $screening->isVisitorRequest()) {
            return null;
        }

        $request = $screening->createRequest(SubmissionType::Checkout);
        CheckoutMapper::apply($request, $email, $billing);

        return $screening->screen($request, self::SOURCE, $canBlock && $settings->blockCommerceCheckouts, $canBlock);
    }

    /**
     * @return string|null The message for a blocked checkout, or null when the checkout continues.
     */
    private static function screenOrder(Order $order, bool $canBlock): ?string
    {
        $plugin = Plugin::getInstance();
        $screening = $plugin->getScreening();

        $decision = self::screen(
            $plugin->getSettings(),
            $screening,
            $order->getEmail(),
            CheckoutMapper::fromAddress($order->getBillingAddress()),
            $canBlock,
        );

        if ($decision === null) {
            return null;
        }

        if ($order->id !== null) {
            try {
                OrderResults::save($order->id, $decision);
            } catch (Throwable $e) {
                // Storing the result must never stop a checkout.
                Craft::warning('Fraud Protection: the result could not be saved on the order ('.$e::class.').', Screening::LOG_CATEGORY);
            }
        }

        return $decision->isBlocked() ? $screening->getMessage($decision) : null;
    }
}
