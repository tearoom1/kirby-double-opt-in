# 0006 Confirm on the form page, in the background

Status: Accepted, 2026-11-05 (user decision, Mathis). Replaces [0004](0004-confirm-button-instead-of-link.md).

## Context

The link in the mail necessarily opens a page. A separate plugin page with a button (0004) breaks the site's layout and costs a second click. Mail scanners fetch links, but run no JavaScript and submit no forms.

## Decision

The link leads back to the page the signup came from: `<return URL>?doi_confirm=<token>#<form ID>`. The form snippet there only looks at the token (pending, already confirmed, expired) and never confirms while rendering. With JavaScript, the bundled script confirms through a background POST as soon as the page loads and shows the result in the site's layout. Without JavaScript, a single confirm button inside `<noscript>` posts the same request, which redirects back with `?doi=<state>`. A marker without personal data lets a second click say "already confirmed". The standalone page stays only as a fallback when there is no return URL.

`doi_confirm` is its own parameter, because `doi` already carries the state.

## Consequences

- Pages that show the form must not be served from a static cache when a query string is present (Kirby's page cache skips such requests).
- Uniform forms need `returnUrl` and `snippet('double-opt-in/confirm')` on that page to get the same flow.
