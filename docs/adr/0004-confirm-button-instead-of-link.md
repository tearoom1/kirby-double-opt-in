# 0004 Confirm button instead of a confirming link

Status: Superseded by [0006](0006-confirm-on-the-form-page.md), 2026-11-05

## Options

- a) Opening the link confirms. Downside: mail security scanners (for example Microsoft Defender Safe Links) open links automatically and would confirm on the visitor's behalf.
- b) The link shows a page with a confirm button; the POST confirms. Downside: one click more.

## Decision

b) by default, a) as `confirmStep: 'direct'`. After the POST the plugin redirects to `/double-opt-in/status/{state}`, so reloading the result never posts again.
