# 0003 Pending signups as files named by the token hash

Status: Accepted, 2026-12-05 (user decision, Mathis); proposed 2026-11-05

## Options

- a) Kirby's cache API with expiry. Downside: a cache flush drops all pending signups, and listing entries for cleanup or duplicate checks is not supported.
- b) One JSON file per pending signup in a plugin folder, named by the SHA-256 hash of the token. Downside: duplicate checks read every file, fine for newsletter volumes but not for thousands of pending entries.

## Decision

b). Default folder: `<storage root>/double-opt-in` if the site defines a `storage` root, else `<cache root>/double-opt-in`; the `storage` option overrides it. The folder gets `.htaccess` (deny) and `.gitignore`. Expired entries are removed on every signup and by `kirby double-opt-in:cleanup`.

## Consequences

- A leaked folder reveals addresses but no working confirmation links.
- Deploys must not sync this folder (it lies under the storage or cache root, which deploys exclude).
