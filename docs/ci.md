# CI/CD

Everything lives in `.github/workflows/ci.yml` (Renovate and other workflows aside). One workflow, three kinds of
runs, chosen by the trigger.

| Trigger                 | Jobs that run                                                                 | Publishes                         |
|-------------------------|-------------------------------------------------------------------------------|-----------------------------------|
| Pull request            | `changes`, `build`, `helm`, `quality`, `tests` (heavy ones can be skipped)     | Nothing                           |
| Push to `main`          | Same as a PR, with no skipping, then `build-release`                          | `:<sha>` image, Helm chart, Sentry release (`acceptance`) |
| Tag (`v1.2.3`)          | Only `build-release`                                                          | `:<tag>` and `:latest` image (retag), Helm chart, Sentry release (`production`) |

`workflow_dispatch` runs behave like a branch run on the chosen ref.

```mermaid
flowchart TD
    subgraph PR["Pull request / push to main"]
        changes[changes<br/>path filter] --> build[build<br/>dev image]
        changes --> helm[helm<br/>lint]
        build --> quality[quality<br/>CS, PHPStan, Rector, ...]
        build --> tests[tests<br/>PHPUnit, Deno, schema]
    end

    quality --> release
    tests --> release
    helm --> release

    subgraph REL["build-release (main and tags)"]
        release{ref?}
        release -- main --> bake[build and push :sha<br/>write registry cache]
        release -- tag --> poll[poll for :sha image]
        poll --> retag[retag :sha as :tag and :latest]
        bake --> chart[publish Helm chart]
        retag --> chart
        chart --> sentry[Sentry release]
    end
```

The `tests` job runs PHPUnit through ParaTest with one process per core (ParaTest and `bin/reload-test-dbs` both default to the core count), each on its own database
created by `bin/reload-test-dbs`. The JUnit report is merged by ParaTest. There is no coverage upload, since it needs GitHub Code Quality (paid).

On a tag run `changes`, `build`, `helm`, `quality` and `tests` are skipped (their `if:` excludes tags). `build-release`
still starts because its condition uses `always() && !failure()`, and a skipped dependency is not a failure. The `needs`
list therefore only gates `main`.

## Pull requests

- `changes` lists the PR's files. If **every** file is on the skip list (docs, `.idea`, `renovate.json5`, workflows
  other than `ci.yml`), `build`, `quality` and `tests` are skipped. `helm` is skipped unless `helm/` or `ci.yml`
  changed. It fails closed: any detection error, or any file not on the list, runs everything.
- Skipping uses job-level `if:`, never workflow-level `paths:`. The ruleset requires the `Tests` and `Code Quality`
  checks, which must still report (a skipped job counts as passing). **Do not rename those two jobs** without updating
  the ruleset.
- A new push cancels the PR's older run.
- PR jobs only read caches, they never write to the registry (fork and Renovate tokens cannot push to GHCR).

## Push to main

- Runs everything, no skipping.
- `build-release` builds the production image and pushes it as `ghcr.io/<repo>:<short-sha>`, publishes the chart as
  `0.0.0-main.<run_number>` with that sha as app version, and creates the Sentry release `acceptance`.
- Runs are never cancelled mid-run, because `build-release` publishes. GitHub keeps one queued run per group, so a
  burst of merges runs the first and the latest commit.

The published chart carries the image digest in its `tvdt/image-digest` annotation, so installing it runs exactly
that image even if the tag is moved. Setting `image.tag` drops the pin, `image.digest` sets one explicitly (needed
when installing the chart from git).

## Tags (releases)

A release is the commit main already built, so nothing is rebuilt:

1. Push the commit to main and wait for CI to pass. Tags must look like `v1.2.3` or `v1.2.3-rc.1`, anything else
   fails the run.
2. Tag it. `build-release` polls (up to 20 minutes) for the `:<sha>` image. It only exists once main's
   `build-release` passed, so this doubles as the "CI passed on this commit" gate.
3. `docker buildx imagetools create` retags `:<sha>` as `:<tag>` and `:latest`. Then the chart is published with the tag as version
   and the Sentry release `production` is created.

If the tag run fails with "not found after 20 minutes", the commit never finished on main. Fix that, then re-run.

### Why `GIT_TAG` is not in the image

Production versus acceptance is decided by `GIT_TAG` (`BuildEnvironmentExtension`): set means production, unset with a
`GIT_SHA` means acceptance. Since one image serves both, the Helm chart sets `GIT_TAG` at runtime, only when the image
tag looks like a version (`x.y.z`, optional `v`). `GIT_SHA`, `GIT_COMMIT_TIME` and `BUILD_TIME` are still baked in at
build time (same commit, so identical for both tags).

## Caching

- The Dockerfile's `frankenphp_base` stage (PHP extensions) is shared by the dev and prod targets.
- `build-release` on main writes a registry cache to `ghcr.io/tijdvoordetest/tijdvoordetest:buildcache`
  (`mode=max`, so it includes the base stage). Every build reads it. Keep the package public, or PR jobs cannot pull it.
- `build`, `quality` and `tests` also share a per-ref GitHub Actions cache (`<ref>-devbuild`) so the dev image is built
  once per run.

## Dependencies

Renovate (`renovate.json5`) covers Composer, Docker and GitHub Actions (pinned by digest). The FrankenPHP base image tag
carries two versions, `<frankenphp>-php<php minor>`, e.g. `1.14.2-php8.5`. The `regex` versioning in `renovate.json5` treats
the PHP minor as a compatibility suffix: Renovate bumps the FrankenPHP version and the digest (which brings PHP patch
releases), but never the PHP minor. That is a manual change, together with `composer.json`. Dev dependencies auto-merge
once CI is green.

The browser gets its packages from `importmap.php`, which Renovate updates with a custom manager. `deno.json` only serves
type checks and tests. Dependencies of those packages (such as `web-vitals`) are not updated on their own: if a Sentry
update needs newer ones, run `bin/console importmap:update` on its branch.

Renovate is self-hosted in `.github/workflows/renovate.yml`, every three hours or started by hand. The hosted Mend app
cannot run Composer plugins, and Symfony Flex is what holds the `symfony/*` packages (constraint `*`) on the minor in
`extra.symfony.require`.

It needs a GitHub App installed on this repository, with the client ID in the variable `RENOVATE_CLIENT_ID` and a private
key in the secret `RENOVATE_PRIVATE_KEY`. Repository permissions: Administration and Dependabot alerts (read), Checks,
Commit statuses, Contents, Issues, Pull requests and Workflows (read and write). Organization permissions: Members (read).
