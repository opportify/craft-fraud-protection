# Agent Instructions: Opportify Fraud Protection for Craft CMS

> Single source of truth for every AI-assisted contribution in this repository. Tool-specific files (`.github/copilot-instructions.md`, `.cursor/rules/`, `.kiro/steering/`) are pointers only. Read this file in full before writing or suggesting any code.

## Mandatory Startup Procedure

1. Read this file in full.
2. Read `README.md` for setup, usage and verification.
3. Only then begin work.

**This is a public repository.** Everything committed here, including commit messages, PR titles, PR descriptions, review comments and branch names, is public. Never mention internal or private repositories, internal documents, decision records, customers, partners, people, infrastructure, or business strategy. Link only to public resources (opportify.ai, the public API docs at https://www.opportify.ai/docs, Craft CMS docs, public Opportify repositories).

## 1. Project Overview

This repository contains the **official Craft CMS plugin** for [Opportify Fraud Protection](https://www.opportify.ai). It is distributed through the Craft Plugin Store and Composer and installed by third-party Craft sites. Every line that ships is part of Opportify's public developer ecosystem.

**Tech stack:** PHP 8.2+ · Craft CMS 5 plugin API · Guzzle (shipped with Craft) · PHPUnit · PHPStan · Laravel Pint

**Key directories:**

```
src/           Plugin source (PSR-4 root)
src/templates/ Control panel templates
tests/         PHPUnit tests that run without a Craft installation
.github/       Workflows, PR template, pointer instructions
```

## 2. Core Priorities (in order)

### 2.1 Security and privacy

- Never hardcode API keys, tokens or credentials in source, tests, fixtures or docs. Use obvious placeholders such as `$OPPORTIFY_API_KEY`.
- The Opportify API key travels only in the `x-opportify-token` header. Never put keys or personal data in query parameters.
- Never log request bodies, personal data (emails, IPs, names, messages) or the API key. Log only scores, levels, factor codes, submission types, HTTP status codes and API error codes.
- Keep the API key out of project config: settings accept environment variable references (`$OPPORTIFY_API_KEY`) resolved with `craft\helpers\App::parseEnv()`.

### 2.2 Merchant control and safe defaults

- Results are **advisory risk signals**. The default mode only scores and logs; blocking is opt-in at a level the site owner chooses.
- If the API cannot be reached or returns an error, the submission is allowed (fail open). A fraud check must never take a site's forms down.
- Never write that the plugin or Opportify guarantees an outcome. Avoid "ensures", "always", "100%". This follows the [Opportify Terms and Conditions](https://www.opportify.ai/legal/terms-conditions).
- Use **"Fraud Protection"** for the product name in all user-facing text.

### 2.3 Compatibility

- Target Craft CMS 5 (`craftcms/cms` `^5.0.0`) and PHP 8.2+. A future Craft major version gets its own plugin major version.
- Third-party plugin integrations (Formie, Contact Form, Freeform, Wheel Form, Craft Commerce) must be optional: never reference their classes unless the plugin is installed.
- Do not move or rename the main plugin class after the first release: Craft stores its class name in project config.

### 2.4 Reliability and maintainability

- Keep pure logic (request building, decisions, error mapping) free of `Craft::$app` so it is unit-testable without a Craft installation.
- Map API errors to clear messages; do not swallow errors silently (log a warning without personal data).

## 3. Git Workflow: Worktree, Branch, PR

> No exceptions for any contributor, human or AI.

- `main` is protected. Every change goes through a pull request that is reviewed and approved before merge.
- Work in a dedicated worktree:

```bash
git fetch origin main
git worktree add ../craft-fraud-protection.worktrees/<short-name> -b <type>/<short-description> origin/main
```

- Branch prefixes: `feat/`, `fix/`, `chore/`, `docs/`, `refactor/`. Lowercase, hyphen-separated, one concern per branch.
- Conventional commits **without scope**: `feat:`, `fix:`, `chore:`, `docs:`, `refactor:`.
- Commits must be signed (organization rule). AI-created commits carry a `Co-Authored-By` trailer for the agent in use.
- PRs target `main` only, use `.github/PULL_REQUEST_TEMPLATE.md` in full, and are squash-merged.
- GitHub Actions may only use `opportify/*`, `actions/*` and `github/*` actions, with `actions/*` and `github/*` pinned to a full commit SHA. Never pass `secrets: inherit` to reusable workflows.

## 4. Build, Test and Verification

Always check `composer.json` before running a command. Do not invent commands.

| Purpose | Command |
|---|---|
| Install | `composer install` |
| Tests | `composer test` |
| Static analysis | `composer phpstan` |
| Code style check | `composer lint` |
| Code style fix | `composer fix` |
| Validate composer.json | `composer validate --strict` |

Before opening a PR: tests, PHPStan and the style check pass, and no secrets are staged:

```bash
git diff --cached | grep -iE "(api_key|secret|password|token)" && echo "STOP - check for secrets" || echo "OK"
```

## 5. Versioning and Releases

- Semantic Versioning: breaking change → major, new feature or setting → minor, fix → patch.
- `CHANGELOG.md` follows Craft's format (`## 1.2.3 - YYYY-MM-DD`, newest first); the Craft Plugin Store reads it for release notes. Entries go under Keep a Changelog sections: `### Added`, `### Changed`, `### Fixed`, `### Removed`, `### Security`.
- Every PR with a user-visible change adds its changelog entry in the same PR, under `## Unreleased`. Where that isn't possible, open a separate `chore:` changelog PR alongside the work, before the next release. CI-only, test-only and internal changes need no entry.
- On rebase or when resolving `CHANGELOG.md` conflicts, keep every PR's entries.
- Release: a `chore/` release PR only renames `## Unreleased` to `## X.Y.Z - YYYY-MM-DD`. Merge it, then publish the drafted GitHub Release whose tag is the version with a `v` prefix (for example `v1.0.0`). The Plugin Store picks up new tags; `.github/workflows/packagist.yml` notifies Packagist.
- The tag and the changelog heading must agree. Never publish a release whose notes are still under `## Unreleased` or missing.
- Do not add a `version` field to `composer.json`; the tag is the version.

## 6. What NOT to Do

- Do not commit or push directly to `main`.
- Do not commit `vendor/` or `composer.lock`.
- Do not bypass or ignore failing CI checks.
- Do not add runtime dependencies that Craft already provides (Guzzle, Yii).
