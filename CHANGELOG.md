# Release Notes for Opportify Fraud Protection

All notable changes to this plugin are documented in this file. Version headings follow the [format the Craft Plugin Store reads](https://craftcms.com/docs/5.x/extend/changelogs-and-updates.html) (`## X.Y.Z - YYYY-MM-DD`, newest first), and the project uses [Semantic Versioning](https://semver.org/).

## Unreleased

## 1.0.2 - 2026-12-02

### Changed

- Plainer wording in the control panel: settings, the Commerce order panel and the Formie integration now say “check … for fraud” and “risk score”. Settings labels now read “What to check for fraud”, “New sign-ups”, “Contact Form messages”, “Orders at checkout”, “What happens next” and “Block risky orders”. Config keys such as `screenRegistrations`, the `Screening` service and the `beforeScreen` / `afterScreen` events are unchanged, so existing code and config keep working.

## 1.0.1 - 2026-12-02

### Changed

- The security policy now lists GitHub private vulnerability reporting next to security@opportify.ai, links the Vulnerability Disclosure Policy and states the supported versions.
- The support contact is now support@opportify.ai.
- Added package keywords so Packagist and the Plugin Store searches for security and fraud tools find the plugin.

## 1.0.0 - 2026-12-01

### Added

- Settings page with environment variable support for the API key (`$OPPORTIFY_API_KEY`), risk level, monitor or block mode, blocked message, timeout and logging. Every setting can also be set in `config/opportify-fraud-protection.php`.
- Screening of front-end user registrations before the user is saved (`submissionType` `registration`).
- Formie captcha integration that screens form submissions on the server (`submissionType` `contactForm`).
- Screening of Contact Form submissions (`submissionType` `contactForm`).
- `Screening` service, `SubmissionType` enum and `beforeScreen` / `afterScreen` events for screening custom forms.
- Dedicated log file with outcome, risk level, score and factor codes; personal data and the API key are never logged.
- Fail-open handling: submissions continue when the API key is missing, the API cannot be reached or it returns an error.
- Request Context: front-end submissions send the visitor's user agent, accept language, referrer (without query string or fragment) and Client Hints in `formData`. Control panel, console and impersonated requests send no visitor context.
- `formData` support for custom forms through `ScreeningRequest::$formData`, kept within the API's 20-key limit with the Request Context keys first.
- Browser signals setting (off by default): loads the pinned Opportify browser script on front-end pages with submit interception disabled, and forwards its `opportifyToken` and `opportifyFormUUID` fields with the page hostname as `origin` (from the browser's `Origin` header, else the site URL) when all three are present.
- `phone2` for a second Formie Phone field, and the `username` handle for Formie text fields.
- Craft Commerce 5 integration: checkouts are screened when the customer submits payment, before the gateway is called (`submissionType` `checkout`), with the order email, billing address, visitor IP, Request Context and browser signals. Monitor mode by default; the separate “Block risky Commerce checkouts” setting stops the payment and shows the blocked message. The latest result (outcome, risk level, score, top factors) is stored per order and shown on the order's control panel page. Checkout without payment is screened in monitor mode only.
- Freeform 5 integration: submissions are screened after Freeform validates the last page and before they are saved (`submissionType` `contactForm`); a blocked submission gets a form error.
- Wheel Form 4 integration: submissions are screened after Wheel Form validates them and before they are saved or emailed (`submissionType` `contactForm`); a blocked submission gets a form error.
- Settings to turn each new integration on or off: `screenFreeform`, `screenWheelForm`, `screenCommerceCheckouts` and `blockCommerceCheckouts`.
- Text fields with name and address handles (such as `firstName`, `name`, `address1`, `city`, `state`, `zip`, `country`) and Freeform Website fields are sent for Formie, Freeform and Wheel Form.
- `Screening::screen()` takes an optional `blockingEnabled` argument, and `Screening::isVisitorRequest()` tells whether the current request was made by a front-end visitor.
- The Commerce order page lists the top factors as plain-language sentences (for example "Email uses a disposable address provider") instead of raw codes such as `email:disposable-domain`.

### Fixed

- Saving the settings no longer fails when the API key or public key refers to an environment variable that is not set. An unset key means the plugin is not configured: screening is skipped and the browser script is not loaded.
