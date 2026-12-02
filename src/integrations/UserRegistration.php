<?php

namespace opportify\fraudprotection\integrations;

use Craft;
use craft\elements\User;
use craft\web\Request;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\SubmissionType;
use WeakMap;
use yii\base\Event;
use yii\base\ModelEvent;

/**
 * Screens public user registrations (the `users/save-user` action submitted
 * by a guest on the front end).
 *
 * Craft validates the new user before saving it, so the check runs on the
 * user's `beforeValidate` event. A blocked registration gets a validation
 * error on the email field with the most specific message (Craft has no
 * form-level error for registrations, so network and generic messages go
 * there too) and the user is not saved.
 */
final class UserRegistration
{
    /** @var WeakMap<User, Decision>|null Decisions per user, so a re-validation does not call the API twice. */
    private static ?WeakMap $decisions = null;

    public static function register(): void
    {
        Event::on(User::class, User::EVENT_BEFORE_VALIDATE, [self::class, 'handleBeforeValidate']);
    }

    public static function handleBeforeValidate(ModelEvent $event): void
    {
        $user = $event->sender;
        if (! $user instanceof User || ! self::isPublicRegistration($user)) {
            return;
        }

        $plugin = Plugin::getInstance();
        if (! $plugin->getSettings()->screenRegistrations) {
            return;
        }

        self::$decisions ??= new WeakMap();
        if (! isset(self::$decisions[$user])) {
            $screening = $plugin->getScreening();
            $request = $screening->createRequest(SubmissionType::Registration);
            $request->email = $user->email ?: $user->unverifiedEmail;
            $request->firstName = $user->firstName;
            $request->lastName = $user->lastName;
            $request->fullName = $user->fullName;
            if ($user->username !== null && $user->username !== $request->email) {
                $request->username = $user->username;
            }

            self::$decisions[$user] = $screening->screen($request, 'registration');
        }

        if (self::$decisions[$user]->isBlocked()) {
            $user->addError('email', $plugin->getScreening()->getMessage(self::$decisions[$user]));
            $event->isValid = false;
        }
    }

    /**
     * A new user submitted to `users/save-user` by a guest on a site
     * (not control panel, not console) request.
     */
    private static function isPublicRegistration(User $user): bool
    {
        if ($user->id !== null) {
            return false;
        }

        $request = Craft::$app->getRequest();
        if (! $request instanceof Request || $request->getIsConsoleRequest() || ! $request->getIsSiteRequest()) {
            return false;
        }

        if ($request->getActionSegments() !== ['users', 'save-user']) {
            return false;
        }

        return Craft::$app->getUser()->getIsGuest();
    }
}
