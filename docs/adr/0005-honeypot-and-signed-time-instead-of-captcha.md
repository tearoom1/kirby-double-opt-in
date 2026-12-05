# 0005 Honeypot and signed fill-in time, no captcha

Status: Accepted, 2026-12-05 (user decision, Mathis); proposed 2026-11-05. Extended by [0009](0009-optional-captcha.md): a captcha can be switched on per site, honeypot and timer stay.

## Decision

Two checks: a honeypot field, and a minimum time between rendering and sending the form. The render time travels in a hidden field signed with HMAC-SHA256 (secret from the `secret` option or a random file in the storage folder), so the check needs no session and works on statically cached pages. Spam gets the same answer as a real signup.

## Consequences

- No CSRF token: a forged signup can only trigger a confirmation mail, and `resendMinutes` limits repeated mails to the same address.
- On a statically cached page the stamp is old, so the time check passes; the honeypot still applies.
