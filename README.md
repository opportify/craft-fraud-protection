[![CI](https://img.shields.io/github/actions/workflow/status/opportify/integrations-craft/ci.yml?label=ci&style=for-the-badge&labelColor=115e5c)](https://github.com/opportify/integrations-craft/actions/workflows/ci.yml)
[![Packagist Version](https://img.shields.io/packagist/v/opportify/craft-fraud-protection?style=for-the-badge&labelColor=115e5c)](https://packagist.org/packages/opportify/craft-fraud-protection)
[![Craft CMS](https://img.shields.io/badge/craft%20cms-5-e5422b?style=for-the-badge&labelColor=115e5c)](https://craftcms.com)
[![License](https://img.shields.io/github/license/opportify/integrations-craft?color=9cf&style=for-the-badge&labelColor=115e5c)](https://github.com/opportify/integrations-craft/blob/main/LICENSE)

# Opportify Fraud Protection for Craft CMS

## Table of Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Getting Started](#getting-started)
    - [Installation](#installation)
    - [Configuration](#configuration)
- [What Gets Screened](#what-gets-screened)
    - [User Registrations](#user-registrations)
    - [Formie](#formie)
    - [Contact Form](#contact-form)
    - [Your Own Forms](#your-own-forms)
- [Monitor and Block Modes](#monitor-and-block-modes)
- [Data Sent to Opportify](#data-sent-to-opportify)
- [Handling Errors](#handling-errors)
- [Logs](#logs)
- [Events](#events)
- [Development](#development)
- [Support](#support)
- [License](#license)

## Overview

This plugin connects [Craft CMS](https://craftcms.com) to [Opportify Fraud Protection](https://www.opportify.ai). Each screened submission gets a risk **score** (200–1000), a risk **level** (`lowest`, `low`, `medium`, `high`, `highest`) and the **factors** that contributed to it, based on email, IP, content, session and velocity signals.

Results are advisory risk signals. Out of the box the plugin only scores and logs submissions; you decide whether, and from which risk level, submissions are blocked.

| Source | What happens when a submission is blocked |
|---|---|
| Front-end user registration | The user is not created; the email field shows your message |
| [Formie](https://plugins.craftcms.com/formie) forms | Formie handles the submission as spam |
| [Contact Form](https://plugins.craftcms.com/contact-form) | The email is not sent (Contact Form's spam handling) |
| Your own forms | You decide, using the plugin's PHP API |

[Sign up for Opportify](https://www.opportify.ai) to get an API key.

## Requirements

- Craft CMS 5.0 or later ([Craft 5 requires PHP 8.2+](https://craftcms.com/docs/5.x/requirements.html))
- PHP 8.2 or later
- An Opportify API key
- Optional: [Formie](https://plugins.craftcms.com/formie) 3 or 4 (tested with Formie 4.2), [Contact Form](https://plugins.craftcms.com/contact-form) 3

Craft CMS 6 is in beta and will be supported by a later major version of this plugin.

## Getting Started

### Installation

From the Craft control panel: go to **Plugin Store**, search for “Opportify Fraud Protection” and choose **Install**.

Or with Composer, from your project directory:

```shell
composer require opportify/craft-fraud-protection
php craft plugin/install opportify-fraud-protection
```

### Configuration

1. Add your API key to the project's `.env` file:

    ```shell
    OPPORTIFY_API_KEY="your-api-key"
    ```

2. In the control panel, go to **Settings → Plugins → Opportify Fraud Protection** and enter `$OPPORTIFY_API_KEY` in the **API Key** field. Using an [environment variable](https://craftcms.com/docs/5.x/configure.html#control-panel-settings) keeps the key out of project config and out of version control.
3. Choose what to screen, the **Risk level** and whether to **Block risky submissions**.

Every setting can also be set in `config/opportify-fraud-protection.php`, which overrides the control panel and can differ per environment:

```php
<?php

use craft\helpers\App;

return [
    'apiKey' => App::env('OPPORTIFY_API_KEY'),
    'screenRegistrations' => true,
    'screenContactForm' => true,
    'blockingEnabled' => App::env('CRAFT_ENVIRONMENT') === 'production',
    'riskThreshold' => 'highest', // lowest, low, medium, high or highest
    'blockedMessage' => 'We could not process your request. Please contact us if you think this is a mistake.',
    'timeout' => 3.0,            // seconds, 1–10
    'logResults' => true,
];
```

| Setting | Default | Description |
|---|---|---|
| `apiKey` | – | Your Opportify API key, or an environment variable reference such as `$OPPORTIFY_API_KEY`. |
| `screenRegistrations` | `true` | Screen new front-end user registrations. |
| `screenContactForm` | `true` | Screen Contact Form submissions. |
| `blockingEnabled` | `false` | Block submissions at or above `riskThreshold`. When off, they are only flagged in the log. |
| `riskThreshold` | `highest` | Lowest risk level that is flagged or blocked. |
| `blockedMessage` | see above | Error shown on the email field of a blocked registration. Translatable in the `site` category. |
| `timeout` | `3.0` | Seconds to wait for the API before letting the submission through. |
| `logResults` | `true` | Write one line per screening to the plugin's log file. |

## What Gets Screened

### User Registrations

New accounts created by guests through Craft's front-end registration form (the [`users/save-user` action](https://craftcms.com/docs/5.x/reference/controller-actions.html)) are screened before the user is saved, with `submissionType` `registration`. The plugin sends the email address, first and last name, username (when it differs from the email) and the visitor's IP address.

Users created in the control panel, from the console or by other plugins are not screened.

### Formie

The plugin adds an **Opportify Fraud Protection** [captcha integration](https://verbb.io/craft-plugins/formie/docs/developers/custom-integration/captcha-integration) to Formie. It does not show anything to visitors; it reads the submitted fields on the server.

1. Go to **Formie → Settings → Captchas** and enable **Opportify Fraud Protection**.
2. Edit a form, open its **Settings → Spam** tab and turn it on for that form.

Fields are matched by type: the first **Email**, **Name**, **Phone**, **Address** and **Multi-line Text** fields, plus **Single-line Text** fields with the handle `subject`, `company`, `companyName`, `organization`, `website` or `url`. Submissions are sent with `submissionType` `contactForm`. A blocked submission is handled like any other Formie spam submission, following your Formie spam settings.

### Contact Form

When the [Contact Form](https://github.com/craftcms/contact-form) plugin is installed, its submissions are screened with `submissionType` `contactForm` (sender email, name, subject and message). A blocked submission is marked as spam on Contact Form's `beforeSend` event: the email is not sent and the visitor sees the normal success message.

### Your Own Forms

Screen any other form from a module or plugin:

```php
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\SubmissionType;

$screening = Plugin::getInstance()->getScreening();

// Fills in the visitor's IP address from the current request.
$request = $screening->createRequest(SubmissionType::LeadCapture);
$request->email = $email;
$request->fullName = $name;
$request->message = $message;

$decision = $screening->screen($request, 'my-form');

if ($decision->isBlocked()) {
    // Reject the submission, for example with $screening->getBlockedMessage().
}

// $decision->outcome: allowed, flagged, blocked, skipped or error
// $decision->result?->score, $decision->result?->level, $decision->result?->factors
```

`SubmissionType` has the documented values `registration`, `trial`, `contactForm`, `checkout`, `leadCapture`, `subscription` and `support`.

## Monitor and Block Modes

| Mode | Result below the risk level | Result at or above the risk level |
|---|---|---|
| Monitor (default) | Allowed | Allowed and logged as `flagged` |
| Block | Allowed | Blocked and logged as `blocked` |

Start in monitor mode, review the log for a while, then turn on blocking at the level that suits your site.

## Data Sent to Opportify

Each screening sends one HTTPS request to `https://api.opportify.ai/intel/v1/fraud/analyze` with your API key in the `x-opportify-token` header. The JSON body contains only the fields available for that submission:

| Field | Registration | Formie | Contact Form |
|---|---|---|---|
| `email` | ✓ | ✓ | ✓ |
| `userIp` (visitor IP, as resolved by Craft) | ✓ | ✓ | ✓ |
| `firstName`, `lastName` | ✓ | ✓ | |
| `fullName` | | ✓ | ✓ |
| `username` | ✓ | | |
| `phone1`, `companyName`, `website`, address fields | | ✓ | |
| `subject`, `message` | | ✓ | ✓ |
| `submissionType` | ✓ | ✓ | ✓ |

Empty values are not sent, long values are shortened, and nothing is sent in the URL. If a form posts an `opportifyToken` field (written by the [Opportify browser script](https://www.opportify.ai/docs/fraud-protection/js-script/installation)), it is forwarded with the site's hostname as `origin`.

The visitor IP comes from Craft's request handling; if your site is behind a proxy or CDN, configure Craft's [`ipHeaders`](https://craftcms.com/docs/5.x/reference/config/general.html#ipheaders) setting so the real visitor IP is used.

You are responsible for telling visitors that their submissions are screened by a third party, for example in your privacy policy. See the [Opportify Privacy Policy](https://www.opportify.ai/legal/privacy-policy) and [API documentation](https://www.opportify.ai/docs) for how the data is processed.

## Handling Errors

The plugin fails open: if the API key is missing, the API cannot be reached within the timeout, or it returns an error, the submission continues as if the plugin were not installed. API errors are logged as warnings with the HTTP status and the API's `errorCode`, for example:

```
Fraud Protection API error: the rate limit was exceeded (HTTP 429, errorCode TOO_MANY_REQUESTS). The submission was allowed.
```

| Status | Meaning |
|---|---|
| 400 | The request was rejected as invalid |
| 402 | The plan quota is exhausted |
| 403 | The API key was rejected |
| 429 | The rate limit was exceeded |
| 5xx | The service is temporarily unavailable |

## Logs

With **Log results** on, each screening writes one line to `storage/logs/opportify-fraud-protection-YYYY-MM-DD.log`:

```
Fraud Protection: submissionType=registration outcome=flagged level=highest score=930 factors=email:disposable,ip:datacenter source=registration
```

Log lines contain the outcome, risk level, score and factor codes only. Email addresses, names, IP addresses, messages and the API key are never logged.

## Events

Both events are triggered on `opportify\fraudprotection\services\Screening` with an `opportify\fraudprotection\events\ScreeningEvent`:

- `Screening::EVENT_BEFORE_SCREEN`: change `$event->request` before it is sent (for example to remove a field), or set `$event->isValid = false` to skip screening.
- `Screening::EVENT_AFTER_SCREEN`: read `$event->decision`, for example to store the score on your own records, or replace it with your own decision.

`$event->source` is `registration`, `formie`, `contact-form` or the source you passed to `screen()`.

```php
use opportify\fraudprotection\events\ScreeningEvent;
use opportify\fraudprotection\services\Screening;
use yii\base\Event;

Event::on(Screening::class, Screening::EVENT_AFTER_SCREEN, function (ScreeningEvent $event) {
    if ($event->decision?->result !== null) {
        // $event->decision->result->score, ->level, ->factors
    }
});
```

## Development

```shell
composer install
composer test       # PHPUnit, no Craft installation needed
composer phpstan    # PHPStan with Craft's stubs
composer lint       # Code style (Laravel Pint, PSR-12)
```

## Support

- Documentation: [opportify.ai/docs](https://www.opportify.ai/docs)
- Issues and feature requests: [GitHub Issues](https://github.com/opportify/integrations-craft/issues)
- Email: [web@opportify.ai](mailto:web@opportify.ai)
- Security issues: see [SECURITY.md](SECURITY.md)

## License

[MIT](LICENSE)
