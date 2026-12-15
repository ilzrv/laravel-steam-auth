# Laravel Steam Auth

This Laravel package authenticates users via Steam OpenID and fetches profiles from the Steam Web API.

## Code

- Keep changes focused and follow existing conventions.
- Preserve the public API and configuration defaults unless a breaking change is requested.
- Use the existing PSR interfaces for HTTP requests.

## Tests

- Add or update tests when behavior changes.
- Mock Steam responses. Never use live requests or real API keys in tests.
- After PHP changes, run `vendor/bin/phpunit` and `vendor/bin/psalm`.

## Git

- Name branches `<type>/<short-kebab-case-description>`, e.g. `feat/steam-login`, `fix/redirect-port`, or `docs/setup`.
