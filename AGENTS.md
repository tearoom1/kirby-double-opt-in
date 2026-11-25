# Kirby Double Opt-in

Kirby 5 and 6 plugin: newsletter signup with double opt-in, lists chosen by the visitor, provider adapters (Infomaniak first). Open source, GitHub `tearoom1/kirby-double-opt-in`.

## Rules

- Read `docs/adr/` before building. A change to a decision needs a new ADR.
- The signup logic lives in `src/OptIn.php`. Routes, snippets, the Uniform action and the CLI command only call it.
- A provider receives a `Subscriber`, never form input. Visitors send list keys, never provider groups.
- Nothing is preset: no default provider, no extra field shown by default. One provider per site, never several in one form (ADR 0007).
- `optIn: 'provider'` only for adapters whose own double opt-in covers all chosen lists with one mail (`ProviderOptIn`); everything else is refused as a setup problem.
- Adapter request shapes follow the official API docs; tests use `tests/FakeHttp.php`. Note in the README which adapters were checked against a real account.
- Pending signups and the secret stay outside `content/` and out of Git. Never log or commit email addresses from tests or demos.
- Interface strings live in `translations/*.php` with the `tearoom1.double-opt-in.` prefix and exist in every shipped language (a test checks it).
- No browser `title` tooltips. Form styles live only in `assets/double-opt-in.css`, switchable with the `styles` option and adjustable through `--doi-*` custom properties; colours follow the text colour so light and dark work. The fallback page keeps its own small inline style.
- The form and the confirmation work without JavaScript; `assets/double-opt-in.js` only enhances them, without dependencies.
- Rendering a page never confirms a token or sends a mail; only a POST does (ADR 0006, 0008).
- The manage page never reveals whether an address is subscribed: same answer and mail for every valid address.
- New packages, also dev packages, need Mathis' OK.
- Code, docs, commits and GitHub texts in English.

## Commands

- `composer test`: all tests. Inside kirby-lab without a plugin `vendor`, run `phpunit` from this folder; the bootstrap falls back to the site's autoloader.
- Real requests are never made in tests: providers get a fake `HttpClient` transport.

## Release workflow

- Do not create release tags or GitHub releases manually.
- Commit with Conventional Commit messages (`feat:`, `fix:`, `docs:`).
- Push to `main` only when Mathis asks. The `Releases` workflow bumps the version in `composer.json`, writes `CHANGELOG.md`, tags and publishes the GitHub release.
- Verify that the workflow completed and that the tag and release exist.
