# 0001 Own double opt-in with provider adapters

Status: Accepted, 2026-11-05 (user decision, Mathis)

## Context

risha.ch needs one newsletter form where visitors choose among several newsletters. On Infomaniak these are separate groups. Infomaniak's embeddable web forms fix the groups per form, so visitors cannot choose. The subscriber API adds people as active at once and has no double opt-in option. No usable Kirby plugin exists: kirby3-newsletter variants are unfinished or archived, kirby-mailjet and DreamForm are paid, DreamForm has no opt-in. The PHP Infomaniak packages are deprecated or Laravel-only.

## Decision

Build an open-source plugin that runs the double opt-in itself: store the pending signup with a single-use token, send the confirmation mail through Kirby, and on confirmation hand the subscriber to a provider through a small `Provider` interface. Infomaniak is the first adapter; a dry-run `log` provider, a `CallbackProvider` and site-registered providers cover the rest.

## Consequences

- Providers stay small: one `subscribe(Subscriber)` method.
- The plugin, not the provider, is responsible for consent records; the confirmation time is known from the hook `double-opt-in.confirm:after`.
- Other providers (Brevo, Mailchimp, …) can be added without touching the core.
