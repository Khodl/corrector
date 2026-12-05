# AGENTS.md

Guidance for AI coding agents working in this repository.

## Project purpose

Personal teaching support application. The author uses it to prepare and run
courses. It is a single-user, personal tool — not a multi-tenant product.

## Languages / Langues

- Teaching happens in **French and English**. Content, prompts, UI text and
  data may mix both languages, even within the same document.
- Never "fix" or translate content from one language to the other unless asked.
- Preserve accents and UTF-8 everywhere (database, files, exports).
- Code (class names, methods, variables) and commit messages stay in English.
- User-facing strings go through Symfony Translation (`translations/`), with
  both `fr` and `en` catalogues kept in sync.

## External AI tools — always store results locally

The app calls external AI services. Rules:

1. **Every result from an external AI call is persisted locally** (database
   and/or files under `var/`) before it is used or displayed.
2. Store enough context to reproduce or audit the call: provider, model,
   prompt/input, raw response, timestamp, and cost/usage when available.
3. Prefer reading a stored result over calling the service again.
4. Wrap each provider behind a service interface in `src/` so providers can be
   swapped; never call an HTTP API directly from a controller.
5. API keys live in environment variables (`.env.local`, Symfony secrets) —
   never committed.

## Stack

- PHP >= 8.2, Symfony 7.4 (webapp skeleton): Twig, Doctrine ORM + Migrations,
  AssetMapper, Stimulus/Turbo, Messenger, Security, PHPUnit.
- Long-running AI calls should go through Messenger (async) when they risk
  exceeding a request timeout.

## Conventions

- Follow Symfony best practices: attributes for routing/ORM/validation,
  constructor injection, autowiring.
- Database schema changes go through Doctrine migrations
  (`php bin/console make:migration`), never `doctrine:schema:update --force`.
- Keep controllers thin; business logic lives in services.
- **Fixtures are mandatory.** Every new entity gets fixtures in
  `src/DataFixtures/<Domain>/` (DoctrineFixturesBundle), and every new
  attribute or relation is filled in the existing fixtures in the same change.
  Generate data with Faker (`fr_FR` / English locales), always seeded so a
  load is reproducible. Fixtures mix French and English content with accents, and cover edge cases
  (nullable fields left empty, empty collections, many-to-many links). Share
  objects across fixture classes with references and `DependentFixtureInterface`.

## Useful commands

```bash
symfony serve -d                       # start local server
php bin/console cache:clear
php bin/console make:entity
php bin/console make:migration
php bin/console doctrine:migrations:migrate
php bin/phpunit                        # run tests
```
