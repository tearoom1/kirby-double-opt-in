# 0008 Manage subscription page

Status: Accepted, 2026-11-06 (user decision, Mathis)

## Context

Infomaniak's unsubscribe link, mandatory in every campaign, ends all newsletters of the domain. Subscribers need a way to pick or drop single lists.

## Decision

- A snippet `double-opt-in/manage` on a page of the site. Newsletter footers link to it with `?email=<merge tag>`.
- The link mail is only sent through a POST: the script sends it on page load, without JavaScript one button does. Mail scanners, which fetch every campaign link, never trigger a mail.
- Same answer and same mail for known and unknown addresses; at most one mail per address within `resendMinutes`.
- The mail links back with a random token, stored hashed, valid for `manageExpiry` hours and usable many times.
- Saving sets the offered lists to the ticked ones and keeps every other group and the fields; ticking after an unsubscribe reactivates and writes `proof`. "Unsubscribe from all" sets the status only.
- Providers opt in through `ManagesSubscribers` (`find`, `manage`, `unsubscribe`); Infomaniak and the dry run first. Others show a setup problem.

## Consequences

- The Infomaniak lookup uses `POST /subscribers/filter` with `search`; it must be confirmed with a real account.
