# Craft Plugin Store Listing

Copy for the plugin's listing in [Craft Console](https://console.craftcms.com). Each section below maps to a field of the listing form. Keep it in line with `README.md` when features change.

## Plugin name

Opportify Fraud Protection

## Short description

Check sign-ups, forms and Commerce orders for fraud with Opportify. Each one gets a risk score, and you decide what happens next.

## Long description

Paste everything between the two rules below.

---

**Opportify Fraud Protection** connects your Craft CMS site to the [Opportify Fraud Protection](https://www.opportify.ai) service. Opportify analyzes 100+ signals, including email, IP, content, session and velocity, to check each sign-up, form and order for fraud. Each one gets a risk score from 200 (low risk) to 1000 (high risk), a risk level and the main reasons behind it.

**New in 1.1:** when a sign-up, form or order is stopped, visitors see a clear message about what to fix, such as "Did you mean jane.doe@gmail.com?", and optional in-flight email validation checks email addresses as visitors type.

The risk score is advice, and you decide what happens next. Out of the box the plugin only checks and logs submissions. You choose whether, and from which risk level, submissions are blocked.

This plugin is free and open source (MIT). To use it, you need an Opportify account and API key (a paid service). [Start a 14-day free trial, no credit card required](https://www.opportify.ai).

### What it checks for fraud

- **User registrations**: new sign-ups are checked before the account is created.
- **Formie**: a captcha integration that checks submissions on your server, with nothing shown to visitors.
- **Freeform**: submissions are checked after validation and before they are saved.
- **Contact Form**: submissions are checked before the email is sent.
- **Wheel Form**: submissions are checked before they are saved or emailed.
- **Craft Commerce**: orders are checked when the customer pays, before the payment gateway is called. The result, with its top factors in plain language, appears in a Fraud Protection panel on the order page.
- **Your own forms**: a PHP API and `beforeScreen` / `afterScreen` events let you check any custom form.

### Features

- **Monitor or block**: start in monitor mode, review the log, then turn on blocking at the risk level that suits your site. Commerce checkouts have their own blocking setting, off by default.
- **A clear message for each situation**: a stopped visitor sees the most specific message, such as a suggested correction for a mistyped email or a note that disposable addresses are not accepted. Every message is editable and translatable, and messages never show the risk score.
- **Help visitors fix email problems** (optional): ask visitors to fix a mistyped, invalid, disposable, no-reply or undeliverable address, even when the overall risk is low.
- **Fails open**: if the API cannot be reached, times out or returns an error, the submission continues as normal.
- **Environment variables**: the API key and public key accept references such as `$OPPORTIFY_API_KEY`, so keys stay out of project config. Every setting can also be set in `config/opportify-fraud-protection.php`.
- **Request Context**: front-end submissions include the visitor's user agent, accept language, referrer (scheme, host and path only) and Client Hints, which help tell scripts apart from browsers.
- **Privacy-minded logging**: log lines hold the outcome, risk level, score and factor codes only. Emails, names, IP addresses, messages and the API key are never logged.

### Optional Browser Signals

Browser Signals are off by default. When you turn them on, the plugin loads the Opportify browser script on front-end pages, with submit interception disabled, and forwards its token with each check so the score can include how visitors interact with your forms. The script checks how form fields are filled in, along with timing and automation tools, and reads device and browser signals, to detect bots and fraud. Update your privacy notice and follow your consent requirements before you turn it on.

With Browser Signals on, you can also turn on **in-flight email validation**. The script checks email fields as visitors type and shows a hint before they submit, such as a "Did you mean …?" suggestion they can tap. A valid address shows nothing. Each check uses Email Insights credits, and the typed email address is sent to Opportify before the form is submitted, so mention it in your privacy notice.

### Data sent to Opportify

Each check sends one HTTPS request to the Opportify API, with the API key in a request header and nothing in the URL. The body holds only the fields the submission has: email, visitor IP, name, username, phone, company, address, website, subject and message, plus the Request Context and, when enabled, the Browser Signals token. Control panel, console and impersonated requests send no visitor data. See the [Opportify Privacy Policy](https://www.opportify.ai/legal/privacy-policy) and tell your visitors that submissions are checked by a third party.

### Requirements

- Craft CMS 5.0 or later and PHP 8.2 or later
- An Opportify account and API key ([14-day free trial, no credit card required](https://www.opportify.ai))
- Optional: Formie 3 or 4, Freeform 5, Contact Form 3, Wheel Form 4, Craft Commerce 5

No fraud check catches everything. Fraud Protection adds a risk signal to your existing measures; it does not replace them.

---

## Categories

Suggested, in order:

1. Security
2. Forms
3. Commerce (E-commerce)

## Keywords

fraud, fraud protection, spam, risk score, registration, forms, formie, freeform, contact form, wheel form, commerce, checkout, bot detection, opportify, security, cybersecurity, fraud prevention, fraud detection, risk scoring, wheelform

## License and price

- License: MIT
- Price: Free

Note: the Plugin Store does not let a plugin submitted as free become commercial later. A commercial edition can be added later only if the free edition keeps its core functionality.

## URLs

| Field | URL |
|---|---|
| Repository | https://github.com/opportify/craft-fraud-protection |
| Documentation | https://github.com/opportify/craft-fraud-protection/blob/main/README.md |
| Changelog | https://raw.githubusercontent.com/opportify/craft-fraud-protection/main/CHANGELOG.md |
| Issues | https://github.com/opportify/craft-fraud-protection/issues |
| Support email | support@opportify.ai |
| Developer website | https://www.opportify.ai |

## Screenshots

Upload in this order, from `docs/plugin-store/screenshots/`:

| File | Caption |
|---|---|
| `01-settings.png` | Choose what to check for fraud: new sign-ups, Contact Form messages, Freeform and Wheel Form submissions, and orders at checkout. |
| `02-message-settings.png` | Edit the message for each situation, and choose whether to help visitors fix email problems even when the risk is low. |
| `03-specific-messages.png` | A specific message for each email problem, shown on the email field where the visitor can fix it. |
| `04-in-flight-suggestion.png` | Optional in-flight email validation suggests a correction while the visitor types. |
| `05-in-flight-states.png` | In-flight hints for a mistyped, invalid, undeliverable, disposable or high-risk address. A valid address shows nothing. |
| `06-commerce-order.png` | Every order gets a risk score, with the top factors in plain language, in a Fraud Protection panel on the order page. |
| `07-browser-signals.png` | Optional Browser Signals and in-flight email validation, both off by default. Each email check uses Email Insights credits. |
