# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**Tijd voor de test** is a PHP/Symfony 8.1 application for managing quizzes in the style of **Wie is de Mol?** (WIDM) —
a Dutch TV show where contestants try to identify a saboteur ("de Mol") among them. At the end of each episode,
participants take a quiz about the Mol's identity and actions; the candidate with the least correct answers is
eliminated. This app replicates that quiz format with:

- Test creation with variable question counts
- Season management with active test controls
- Candidate answer tracking with automatic timing
- Elimination tracking with joker adjustments
- Molshoop, the admin backoffice, for quiz administration and statistics

Tech Stack:

- **Framework**: Symfony 8.1
- **PHP**: 8.5+
- **Database**: PostgreSQL 16
- **ORM**: Doctrine
- **Server**: FrankenPHP with Caddy
- **Container**: Docker Compose
- **Frontend**: Twig templates with SASS and TypeScript (via asset mapper)
- **Testing**: PHPUnit 13 with DAMA Doctrine test bundle

## Build & Development Commands

All commands assume Docker is running. The project uses a [Justfile](https://just.systems) as the primary interface.

### Essential Commands

```bash
just up           # Start Docker services (PHP, PostgreSQL)
just stop         # Stop services
just down         # Stop and remove containers/orphans
just shell        # Interactive shell inside the PHP container
just shell-run    # Shell in a fresh one-off container
```

### Database

```bash
just migrate                  # Run Doctrine migrations (starts services first)
just fixtures                 # Load dev fixtures (truncates first)
just reload-tests             # Drop/recreate test DB + one per ParaTest worker, migrate, load test fixtures
```

### Testing

```bash
just test                                  # Run full suite in parallel (ParaTest, one worker per core)
just test-serial                           # Same suite in a single PHPUnit process
just test tests/Path/To/TestFile.php       # Run a specific test file
XDEBUG_MODE=coverage just up && just test --coverage-html var/coverage   # HTML coverage report (Xdebug is off by default)
```

### Code Quality & Linting

```bash
just fix-cs                        # Auto-fix PHP-CS-Fixer + Twig-CS-Fixer
just phpstan                       # PHPStan static analysis (level 9)
just phpstan --no-progress         # Without progress output
just rector                        # Apply Rector modernizations
just rector --dry-run              # Preview Rector changes
```

### Other

```bash
just translations   # Extract/update nl translation strings
just clean          # Nuke containers (volumes) + all generated files (prompts for confirmation)
just trust-cert     # Trust the local Caddy TLS certificate (macOS)
just exec <cmd>     # Run any command inside the PHP container
```

All code quality checks run in CI/CD (.github/workflows/ci.yml) and should pass before merging. See `docs/ci.md` for how PR, main and tag runs differ (with a diagram).

## Project Structure

```
src/
  Controller/             # HTTP request handlers (attribute-routed)
    Molshoop/             # Admin panel controllers
  Entity/                 # Doctrine ORM entities
  Repository/             # Database queries
  Service/                # Business logic
  Command/                # CLI commands
  Form/                   # Symfony form types
  Dto/                    # Data transfer objects
  Enum/                   # Enumerations (FlashType, etc.)
  Exception/              # Custom exceptions
  Factory/                # Object factories
  Helpers/                # Utility functions
  Security/               # Auth and voter classes
    Voter/                # Authorization voters
  DataFixtures/           # Test data loaders

config/
  packages/               # Symfony bundle configurations
  routes/                 # Route definitions
  services.yaml           # Service container configuration
  routes.yaml             # Main route entry point

templates/
  molshoop/               # Admin UI templates
  quiz/                   # Public quiz UI templates
  base.html.twig          # Main layout

tests/
  Command/                # Command tests
  Controller/             # Controller/integration tests
  Repository/             # Repository tests
  Security/               # Auth tests
  Helpers/                # Utility tests
  bootstrap.php           # PHPUnit bootstrap with test container setup
```

## Core Domain Entities

- **Season**: Groups quizzes and candidates for a specific period, with a linked `SeasonSettings`.
- **Quiz**: A test within a season containing multiple `Question`s, each with multiple `Answer`s.
- **Candidate**: A participant in the season.
- **QuizCandidate**: Represents a candidate's attempt at a specific quiz (tracks start/end time).
- **GivenAnswer**: The specific answer a candidate selected during a quiz.
- **Elimination**: Records red/green screens and forced results with joker adjustments.
- **User**: Administrative accounts for managing the system.

## Domain Context: "De Test" (Wie is de Mol)

**Wie is de Mol?** (WIDM) is a Dutch reality competition: a group of contestants ("kandidaten") travels together while
one of them, "de Mol", secretly sabotages assignments. Each episode ends with the fixed line: *"Tijd voor de test.
Twintig vragen over de identiteit en het doen en laten van de Mol. Degene die het minst weet, ligt uit het spel. Behalve
de Mol. Die hoeft nooit naar huis."* ("Time for the test. Twenty questions about the identity and the actions of the
Mol. Whoever knows the least is out of the game. Except the Mol — they never have to go home.") The contestant with the
worst score is eliminated ("afvallen"); the Mol is immune regardless of score, since they already know the answers. This
app is a generic engine for running that quiz format for private/fan seasons, not just modeling the TV show
incidentally — the entity model below exists specifically to reproduce WIDM's test mechanics.

### What a test's 20 questions actually are

Per the intro line, questions fall into two factual categories — never opinion ("who would you vote off") — plus a
third recurring format used on the show:

1. **Identity of the Mol**: guessing which contestant is the Mol.
2. **The Mol's actions**: what the Mol did or where the Mol was during a specific assignment/moment.
3. **Candidate self-answered questions**: earlier, every contestant privately answered a question about themselves
   (an interview-style question); the test then asks other contestants to guess what a *specific* candidate answered
   about themselves. This tests how well contestants know each other, not just Mol-tracking.

### Why answers can be bound to candidates

All three categories above can have contestants themselves as the answer options rather than free text: "who is the
Mol" and "who did X" both need contestant names as options, and "what did candidate Y answer" needs Y's own submitted
answer among the options. In the domain model this is `Answer::$candidates` (a `ManyToMany` to `Candidate`, on both
sides): an answer option can *be* another contestant, not just text.

Because the relationship is many-to-many on the answer side too, a single answer option can cover **more than one
candidate at once** — e.g. "Anna en Bram" as one option for "who missed the assignment together", or an option
representing everyone who gave a particular self-answer in category 3 above. So a candidate-bound answer isn't always
one candidate, it can be a group; treat `Answer::$candidates` as "the set of contestants this option represents", not
as a single foreign key.

Combined with `GivenAnswer::$candidate` (who answered), every given answer on a candidate-bound question is a directed
relationship from the answering candidate to *every* candidate covered by the chosen option — a one-to-many edge when
the option is a group, not just candidate A pointed at candidate B. This is the mechanic behind any "who's suspected of
what" or sociogram-style statistic — it only applies to candidate-bound questions, plain trivia questions have no such
relationship. `Quiz::getQuestionErrors()` already relies on this distinction to validate that every active candidate is
covered exactly once per candidate-bound question (a candidate appearing across multiple group-options on the same
question counts as covered more than once).

### Elimination mechanics

- **Red/green screens**: at the end of a test, contestants are shown red or green screens one at a time to build tension
  before the elimination is revealed. `Elimination::$data` stores the colour shown per candidate (
  `SCREEN_RED/SCREEN_GREEN` via `getScreenColour()`), independent of the actual quiz score.
- **Jokers / corrections**: contestants can hold a "joker" (an advantage, e.g. an extra correct answer) that adjusts
  their effective score without changing what they actually answered. This is `QuizCandidate::$corrections` — a float
  added to the raw score, kept separate from `GivenAnswer` so the audit trail of what was actually answered stays
  untouched.
- **Dropouts**: `Quiz::$dropouts` controls how many contestants can be eliminated in a single test (normally 1, but some
  episodes eliminate more).
- **Finalization/locking**: `Quiz::$isFinalized` and `$isLocked` gate when a quiz's questions/answers can still be
  edited — a quiz becomes immutable once a candidate has started it or an admin explicitly finalizes it. Treat this as
  the natural point where computed results (scores, statistics) can be cached indefinitely, since nothing that feeds
  them can change afterward.

### Who uses the molshoop

Molshoop users are the **hosts** of the game, not the candidates playing it. Hosts know the answers and who the Mol is, so
spoilers are not a concern in the backoffice: never add spoiler warnings or hide data until the elimination is revealed.
Candidates only ever see the public quiz UI.

### Terminology map (Dutch UI ↔ domain code)

| UI/domain term (Dutch)       | Code                          |
|------------------------------|-------------------------------|
| Test                         | `Quiz`                        |
| Vraag                        | `Question`                    |
| Antwoord                     | `Answer`                      |
| Kandidaat                    | `Candidate`                   |
| Ingevuld antwoord            | `GivenAnswer`                 |
| Afvallen / rood-groen scherm | `Elimination`                 |
| Joker / correctie            | `QuizCandidate::$corrections` |

## Architecture Notes

### `config/reference.php` (generated)

Symfony generates `config/reference.php` (array shapes for the PHP config format, read by IDEs and PHPStan) from the
installed bundles, and the Symfony blog says to commit it. FrameworkBundle rewrites it whenever the container is
compiled in debug mode, so it changes after `composer install`/`update` (their `cache:clear` script) but also after any
dev cache rebuild or bundle change. Commit the new version with the change that caused it, never leave it as a stray
modification, and never hand-edit, format or lint it on its own. PHP-CS-Fixer, PHPStan and Rector already skip it
(`.php-cs-fixer.dist.php`, `phpstan.dist.neon`, `rector.php`), keep it that way.

### Routing

- Routes are **attribute-based** (PHP 8 attributes in controller methods)
- Configured in `config/routes/attributes.yaml` for automatic discovery
- Main entry point: `config/routes.yaml`

### Service Container & Dependency Injection

- Services in `src/` are automatically registered via PSR-4 namespace `Tvdt\`
- Exclusions: Entity, DependencyInjection, Kernel classes
- Autowiring and autoconfiguration enabled by default
- Service definitions in `config/services.yaml`

### Database & Migrations

- PostgreSQL-based with Doctrine ORM
- Migrations in `migrations/` at project root, namespace `DoctrineMigrations` (intentionally not autoloaded); generate
  with `bin/console make:migration`
- Test fixtures in `src/DataFixtures/` (loaded with `--group=test`)
- Test database configured separately via `.env.test`

### Avoiding N+1 queries

All associations in this codebase default to Doctrine's `LAZY` fetch mode (no entity declares `fetch: 'EAGER'`).
Whenever a repository method returns a **list** of entities that a controller/template then iterates to read an
association (a collection's `|length`, a `ManyToOne` field, `->map()` over owners, etc.), that association gets
lazy-loaded **once per row** unless the repository explicitly eager-loads it — this is the classic N+1 pattern, and
it's the single most common perf bug to introduce in this codebase.

- **Be suspicious of `findAll()`/`findBy()`/`findOneBy()` feeding a list view.** They're the easiest way to introduce
  N+1: they return fully-lazy entities with no eager-loaded associations, so any association access afterwards
  (in a controller, a repository post-processing step, or a Twig template) triggers one query per row. If a list
  view needs an association, add a dedicated repository method that eager-loads it instead of reaching for these
  directly. They're still fine for single-entity lookups or callers that never touch an association on the result.
- **Never join two collections in the same query.** Joining two `OneToMany`/`ManyToMany` collections on the same
  root entity at once produces a cartesian product (row count = product of both collection sizes), corrupting
  counts and wasting bandwidth even worse than N+1 would. Instead, run one main query, then one follow-up query
  *per collection* using `select('partial root.{id}', 'assoc')` + `leftJoin` to populate each collection into the
  identity map without duplicating rows. A `ManyToOne`/`OneToOne` (to-one) association has no such risk and can be
  joined into the main query directly. See `BankQuestionRepository::findBySeason()` for the canonical multi-collection
  version of this pattern, and `UserRepository::findAllForAdminOverview()` /
  `SeasonRepository::findAllForAdminOverview()` for a simpler one-collection-plus-one-to-one version.
- **Test it**: assert the query count doesn't grow when the row count does, using the profiler's `db` collector
  rather than a fixed magic number tied to current fixture size — enable it with `$this->client->enableProfiler()`
  before the request, then read `$this->client->getProfile()->getCollector('db')->getQueryCount()`. Insert extra
  rows directly via the entity manager, make one more request, and assert the count stays flat (an equality
  assertion between two `getQueryCount()` calls that straddle unrelated setup/insert work is unreliable — the `db`
  collector accumulates everything logged on the connection since it was last read, so bracket the assertion
  tightly around just the request being measured). See `AdminControllerTest`'s `*QueryCountDoesNotGrowWith*` tests.

### Testing Infrastructure

- **PHPUnit 13** with DAMA Doctrine Test Bundle for transaction rollback
- Bootstrap: `tests/bootstrap.php` loads env vars and autoloader; `tests/symfony-container.php` boots the test
  kernel/container (used by Rector)
- Symfony test utilities (BrowserKit, CSS selectors) available
- Coverage excluded from: `src/DataFixtures/`
- Test environment: `APP_ENV=test` (set in phpunit.dist.xml)
- **Parallel runs**: `just test` uses ParaTest, which sets `TEST_TOKEN` per worker. `doctrine.yaml` turns that into a
  `_test<N>` database suffix and `framework.yaml` into a per-worker cache dir (rate limiter state), so tests must not
  share state across workers. `bin/reload-test-dbs` (used by `just reload-tests` and CI) builds all of them.

### Testing Conventions (TDD)

- **Write the failing test first.** When fixing any PHP-reachable bug, write a PHPUnit test that reproduces the failure
  before touching the production code. Fix the code until the test passes.
- For bugs in `assets/*.ts` logic, write a `deno test` first instead — same TDD rule, different runner. Only skip a
  test if the bug is in markup/DOM wiring that isn't worth a test per the rule below.
- Don't write tests for trivial presentational markup (e.g. asserting a tooltip/popover attribute or a CSS class exists
  in a template). Tests cover behavior: routing, forms, persistence, authorization.
- Follow the pattern in `tests/Controller/Molshoop/` for controller/integration tests: log in, GET for CSRF token,
  POST form data, assert redirect, clear entity manager, assert DB state.
- **Prefer `TestCase` over `WebTestCase`/`KernelTestCase`.** Reach for the full kernel/DB boot only when the test
  genuinely needs routing, persistence, or the container — pure logic (services, listeners, helpers) should be tested
  with plain PHPUnit `TestCase` and mocked dependencies; it's faster and more isolated.
- **Boy Scout Rule**: when you're already touching a file for an unrelated change, fix small nearby issues in the same
  commit (e.g. a test that unnecessarily extends `WebTestCase`, a stale comment) rather than leaving them for later —
  but don't let this balloon into an unrelated refactor.
- **Scope creep as a service**: when a review (yours or `/code-review`'s) turns up a real bug or gap outside the
  original task's scope — even in already-merged code untouched by the current diff — fix it in the same MR rather
  than just reporting it and moving on. Write a regression test first per the TDD rule above. Only leave something
  unaddressed if fixing it would require a design decision only a human can make (e.g. reverting an intentional
  security/access-control choice) — in that case, say so explicitly instead of silently skipping it.

### Code Style & Standards

- **PHP-CS-Fixer**: Symfony ruleset + risky rules enabled
    - Strict types declaration required
    - Trailing commas in multiline structures
    - No else-only blocks
    - `@Symfony` already enforces alphabetical import ordering (`ordered_imports`), single-quoted strings
      (`single_quote`), and stripping redundant/empty PHPDoc (`no_superfluous_phpdoc_tags`, `no_empty_phpdoc`) — no
      project-specific overrides needed for these
- **Docblocks**: only write one when it adds information beyond the method signature (e.g. `@throws`, a non-obvious
  edge case or constraint) — don't restate parameter/return types already expressed by PHP type declarations.
  `no_superfluous_phpdoc_tags`/`no_empty_phpdoc` above strip redundant tags/blocks mechanically; whether to write a
  docblock at all is this convention
- **Rector**: Aggressive modernization with all attribute sets + prepared sets (dead code, code quality, Doctrine,
  Symfony, PHPUnit)
- **PHPStan**: Level 8 with extensions for Doctrine and Symfony
- **Twig-CS-Fixer**: Explicit ruleset in `.twig-cs-fixer.php` (default `TwigCsFixer` standard for
  formatting/whitespace/quotes, plus the `Symfony` standard for template/directory naming conventions) — pinned
  explicitly rather than relying on the package's implicit defaults
- **Safe functions**: Use `thecodingmachine/safe` wrappers for standard PHP functions that return `false` on failure —
  they throw exceptions instead
- **TypeScript (`assets/`)**: Compiled via `sensiolabs/typescript-bundle` (standalone SWC binary, no Node/npm).
  Formatting, linting, type-checking, and tests use **Deno** (`deno fmt` / `deno lint` / `deno check` / `deno test`) —
  a single standalone binary, kept dev-only (installed in the `frankenphp_dev` Docker stage, not prod), consistent
  with the project's no-Node-anywhere approach. See `deno.json` for config; run via `just fix-ts` / `just check-ts` /
  `just test-ts`. Tests live alongside their source as `*_test.ts` files

### Environment Configuration

- `.env` - Local development defaults (uncommitted in .env.local)
- `.env.dev` - Development overrides
- `.env.test` - Test environment configuration
- Production uses `composer dump-env prod` for compiled configuration
- Key variables:
    - `APP_ENV` - Environment (dev/test/prod)
    - `DATABASE_URL` - PostgreSQL connection string
    - `MAILER_SENDER` - From address for emails

### Frontend Build

- Asset mapper (no Node.js/Webpack) for JS/CSS bundling; JS modules declared in `importmap.php`
- **Stimulus** controllers in `assets/controllers/`, **Turbo** for SPA-like navigation
- Sass sources in `assets/styles/`, compiled via `bin/console sass:build`
- Production: Assets precompiled during Docker build
- Development: Watch mode enabled in FrankenPHP container
- **Modals containing a form**: always wire up the `bo--modal` Stimulus controller's dirty-tracking, even when the
  modal is opened via plain `data-bs-toggle="modal"` rather than `bo--modal#open`'s turbo-frame loading. Add
  `data-controller="bo--modal" data-bo--modal-target="modal"` and `data-action="hidden.bs.modal->bo--modal#resetDirty"`
  on the modal element, and `data-action="input->bo--modal#markDirty change->bo--modal#markDirty"` on each form
  field. This blocks backdrop-click/Escape dismissal once the user has typed something, so in-progress edits aren't
  silently discarded. See `templates/molshoop/partials/rename_control.html.twig` for a reusable example.

## CI/CD Pipeline

GitHub Actions workflow (`.github/workflows/ci.yml`):

1. **Linting**: Dockerfile (hadolint), Twig templates
2. **Code Quality**:
    - PHP-CS-Fixer style check
    - Twig-CS-Fixer style check
    - PHPStan static analysis
    - Rector dry-run
    - Translation extraction check (fails if `translation:extract` produces uncommitted changes)
3. **Integration Tests**:
    - Docker image build and start services
    - Database creation and migration
    - Fixture loading
    - Full PHPUnit test suite with JUnit XML output
    - Doctrine schema validation
4. **Build & Release** (`build-release` job, on pushes to main and on tags; it publishes artifacts, it does not deploy
   to a cluster):
    - Docker image push to GitHub Container Registry
    - Helm chart publish to GHCR (OCI)
    - Sentry release creation
    - Main pushes and tags both run it, and it needs `quality`, `tests` and `helm`. Main builds and pushes
      `:<sha>`. Tags do not rebuild, they retag that image as `:<tag>` (see Tags below). The job has no GitHub `environment:` on purpose, because it publishes
      artifacts and GitHub would show it as a deployment. The Sentry release still gets `acceptance` (main) or
      `production` (tags) as its environment name

Runs on all pushes to main and pull requests.

- **Concurrency**: a new push to a PR cancels that PR's older run. Main runs are never cancelled mid-run, because
  `build-release` publishes artifacts. GitHub keeps one queued run per group, so a burst of merges runs the first
  and the latest commit.
- **Path filtering**: the `changes` job lets a PR skip the heavy jobs (`build`, `quality`, `tests`) when every changed
  file is on its skip list (docs, `.idea`, `dependabot.yml`, workflows other than `ci.yml`), and skip `helm` unless
  `helm/` or `ci.yml` changed. It fails closed: pushes to main, any detection error, and any file not on the list run
  everything. Skipping is done with job-level `if:` and never with workflow-level `paths:`, because the ruleset
  requires the `Tests` and `Code Quality` checks, which must still report (a skipped job counts as passing). Do not
  rename those two jobs without updating the ruleset.
- **Tags**: tag runs only run `build-release`, which retags the `:<sha>` image from main as `:<tag>` instead of
  rebuilding. It polls for up to 20 minutes for that image, which only exists once main's `build-release` passed, so
  push to main and wait for CI before tagging. `GIT_TAG` is not baked into the image, the Helm chart sets it at runtime
  when the image tag is a version.

## Important Files & Conventions

- **Kernel**: `src/Kernel.php` - Symfony kernel class
- **AbstractController**: Base class for all controllers — defines route parameter regexes (`SEASON_CODE_REGEX`,
  `CANDIDATE_HASH_REGEX`) and flash helpers
- **Flash Messages**: Use `FlashType` enum instead of string literals
- **QuizSpreadsheetService**: Handles importing quizzes from XLSX files
- **Rector container**: `tests/symfony-container.php` — boots a test kernel so Rector can resolve Symfony service types
- **.gitignore**: Excludes var/, vendor/, .env.local, .phpunit.cache
- **Dockerfile**: Multi-stage build with dev/prod separation, FrankenPHP-based
- **Docker Compose**: PHP service with Caddy, PostgreSQL database, persistent volumes

## Security & Authorization

- Doctrine extensions enabled (timestamps, slugs, etc.)
- Voter-based authorization in `src/Security/Voter/`
- User entity with security encoding configured
- CSRF protection enabled
- Email verification available via SymfonyCasts bundle

## Composer Scripts

Auto-executed scripts on install/update:

- `cache:clear` - Symfony cache clear
- `assets:install` - Copy public assets
- `importmap:install` - JS import map setup

## Writing Style (Help Content & UI Text)

When writing Dutch help content in `templates/molshoop/help/nl/`:

- **No em-dashes** (—): use a comma or restructure the sentence instead.
- **No semicolons** (;): use a comma. Semicolons are technically correct but read as AI-generated text.
- **Natural Dutch**: write the way a person would explain it to a colleague, not in formal documentation style.
- **Colons after bold labels** (e.g. `<strong>Label:</strong> description`) are fine and intentional.

## Notes for Future Work

- The molshoop (backoffice) elimination logic is in `Controller/Molshoop/PrepareEliminationController.php`
- Quiz timing logic starts on candidate start click and stops on final answer selection
- Background music feature noted but not yet implemented (requirements only)
- Statistics module (GitHub issue #199) lives in `QuizStatisticsCalculator` (pure logic), `QuizStatisticsCache` (the
  `cache.stats` DB-backed pool, entries never expire) and `QuizStatisticsInvalidator` (Doctrine listener that clears a
  quiz's entries after any `Quiz`/`GivenAnswer`/`QuizCandidate` write). Bulk DQL writes bypass that listener, so call
  `QuizStatisticsCache::invalidate()` yourself afterwards (see `QuizController::clearQuiz()`).
- `KrtekFixtures` is shared with the `test` group, so tests depend on its exact state. Demo data for local browsing (like
  the Quiz 1 answer-to-candidate mappings and the played-out Quiz 1) goes in `DevFixtures` instead.
