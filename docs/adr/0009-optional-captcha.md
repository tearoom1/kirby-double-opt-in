# 0009 Optional captcha: image or ALTCHA

Status: Accepted, 2026-12-05 (user decision, Mathis). Extends [0005](0005-honeypot-and-signed-time-instead-of-captcha.md).

## Context

Honeypot and fill-in time (ADR 0005) stop simple bots. They do not stop a bot that enters many third-party addresses: every entry sends a confirmation mail to a stranger, strangers report it as spam, and the sender address of the site loses its reputation. `resendMinutes` only limits mails to one address. Mathis' contact block plugin already offers an image captcha.

Options weighed:

- a) The image captcha only, as in the contact block. Downside: a visible task for every visitor and not accessible to blind people.
- b) ALTCHA only: the browser solves a proof of work, nobody types anything, no third-party service. Downside: needs JavaScript.
- c) Both, chosen per site, with ALTCHA from a separate plugin that the contact block can share.

## Decision

c). Option `captcha`: `false` (default), `'image'` or `'altcha'`.

- `'image'` draws a picture with `s1syphos/php-simple-captcha` (the library behind the contact block's captcha, without its Uniform dependency) on the route `{prefix}/captcha`, keeps the phrase in the session and accepts it once. The picture is loaded by the browser, so a statically cached form page stays valid. Works without JavaScript; with it, a "New picture" button appears.
- `'altcha'` prints the widget of `akibeo/kirby-altcha` (MIT, self-hosted, single-use solutions), whose challenges are signed and need no session. A plugin of our own (`tearoom1/kirby-altcha`) was built first and withdrawn the same day, because `akibeo/kirby-altcha` already covered the same ground (user decision, Mathis). Its required secret counts as part of the setup: missing or shorter than 32 characters is a setup problem. Without JavaScript nobody can sign up; that is the price of a task nobody has to solve by hand, and why the option is off by default.
- Both packages are suggestions, not requirements. A chosen captcha whose package is missing is a setup problem: the form shows it in debug mode and every signup fails, so a form is never silently unprotected.
- The captcha is checked last, after the fields, so a typo in another field does not use up the answer. A wrong answer returns `invalid` with the field `captcha`: unlike the honeypot, a human needs to know and try again.
- Uniform forms (`DoubleOptInAction`) keep relying on Uniform's guards, as in ADR 0002.

## Consequences

- The manage page keeps only the honeypot: its link request is sent by the script as soon as the page opens (ADR 0008), which a captcha would block. It sends at most one mail per address within `resendMinutes`.
- The rule "the form works without JavaScript" holds for `false` and `'image'`, not for `'altcha'`.
