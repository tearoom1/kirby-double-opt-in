# 0007 Built-in providers and two opt-in modes

Status: Accepted, 2026-11-05 (user decision, Mathis)

## Context

The plugin should be usable by anyone, with the provider and the opt-in they want, and nothing preset by us.

## Decision

- Built-in adapters: Infomaniak, Brevo, Mailchimp, MailerLite, CleverReach, rapidmail, plus a generic HTTP adapter (URL, method, headers, JSON or form body with placeholders) for other services and webhooks. Custom PHP providers stay possible.
- One provider per site. Several providers in one form are not supported.
- No default provider. A missing or contradictory setup makes signups fail, is logged, and is listed above the form in debug mode.
- `optIn: 'plugin'` (default): the plugin confirms and hands over a confirmed subscriber. `optIn: 'provider'`: the plugin is only the form and calls the provider's own double opt-in. Allowed only where one confirmation covers all chosen lists: Brevo, Mailchimp (one audience), MailerLite (account switch), HTTP with `doi: true`. Refused for Infomaniak (no DOI), CleverReach and rapidmail (DOI per group or list).
- Fields: only email is fixed; every other field is configured (label, required, type, provider key), none shown by default, optional ones marked.
- Lists: one list means no choice; no list means the provider's default, or a setup error for providers that need a list (CleverReach, rapidmail).

## Consequences

- Provider capabilities are optional interfaces (`ProviderOptIn`, `NeedsLists`), so custom providers keep working with only `subscribe()`.
- No adapter has been tried against a real account yet; the README says so per adapter.
