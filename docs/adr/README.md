# Architecture decisions

One file per decision. Status with date; a change gets a new ADR that marks the old one.

| ADR | Decision | Status |
|---|---|---|
| [0001](0001-own-double-opt-in-with-provider-adapters.md) | The plugin runs the double opt-in itself and hands confirmed signups to provider adapters | Accepted |
| [0002](0002-standalone-with-optional-uniform-action.md) | Standalone routes and snippet, Uniform as an optional action | Accepted |
| [0003](0003-pending-signups-as-hashed-files.md) | Pending signups as JSON files named by the token hash, outside content | Accepted |
| [0004](0004-confirm-button-instead-of-link.md) | The link shows a confirm button; only the button confirms | Superseded by 0006 |
| [0005](0005-honeypot-and-signed-time-instead-of-captcha.md) | Honeypot and a signed minimum fill-in time, no captcha | Accepted, extended by 0009 |
| [0006](0006-confirm-on-the-form-page.md) | The link leads back to the form page, which confirms in the background; a button only without JavaScript | Accepted |
| [0007](0007-providers-and-opt-in-modes.md) | Built-in providers, generic HTTP adapter, opt-in mode `plugin` or `provider`, nothing preset | Accepted |
| [0008](0008-manage-subscription-page.md) | Manage page: link by mail through a POST, token, offered lists set, other groups kept | Accepted |
| [0009](0009-optional-captcha.md) | Optional captcha per site: `image` or `altcha` (plugin `akibeo/kirby-altcha`), off by default | Accepted |
