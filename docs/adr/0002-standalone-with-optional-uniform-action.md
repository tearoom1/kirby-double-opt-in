# 0002 Standalone with an optional Uniform action

Status: Accepted, 2026-11-05 (user decision, Mathis)

## Decision

The plugin brings its own routes, a form snippet, a confirmation page and language strings, and works without other plugins. For sites that already use Kirby Uniform, `Uniform\Actions\DoubleOptInAction` starts the same flow from a Uniform form. Extra form fields are passed through to the provider via a configurable mapping (`fields` option: form name → provider key).

## Consequences

- Uniform is a dev dependency and a `suggest`, never required.
- The Uniform action skips the plugin's own spam check; Uniform's guards protect those forms.
