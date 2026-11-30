# Release Notes for Opportify Fraud Protection

All notable changes to this plugin are documented in this file. Version headings follow the [format the Craft Plugin Store reads](https://craftcms.com/docs/5.x/extend/changelogs-and-updates.html) (`## X.Y.Z - YYYY-MM-DD`, newest first), and the project uses [Semantic Versioning](https://semver.org/).

## Unreleased

### Added

- Settings page with environment variable support for the API key (`$OPPORTIFY_API_KEY`), risk level, monitor or block mode, blocked message, timeout and logging. Every setting can also be set in `config/opportify-fraud-protection.php`.
- Screening of front-end user registrations before the user is saved (`submissionType` `registration`).
- Formie captcha integration that screens form submissions on the server (`submissionType` `contactForm`).
- Screening of Contact Form submissions (`submissionType` `contactForm`).
- `Screening` service, `SubmissionType` enum and `beforeScreen` / `afterScreen` events for screening custom forms.
- Dedicated log file with outcome, risk level, score and factor codes; personal data and the API key are never logged.
- Fail-open handling: submissions continue when the API key is missing, the API cannot be reached or it returns an error.
