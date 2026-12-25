---
name: ci-workflows
description: GitHub Actions workflows: what each runs and when, the PHP versions of the checks (8.6 and 7.1), action versions (major tags, node24) and how to bump them, the Node line
---

## Which workflows are there?
- `php-checks.yml` (every pull request marked ready, a draft only when it is a merge train, pushes to main and development): the checks under "When a task is done" in CLAUDE.md, `node --check` of three panel scripts and, on pull requests to development, the branch guards (`branch-guards.md`). A worker's pull request has its changed PHP files analysed (`ci-changed-files.md`).
- `tools/pre_push.sh` runs its fast steps before a push (`pre-push-checks.md`); a fast step added here is added there too.
- `screen-check.yml` (ready PRs, also `edited`): the body's "Screen check" (`branch-guards.md`).
- `install-check.yml` (same triggers): the installer and every upgrade step on six MySQL/MariaDB images (`release/database-server-compatibility.md`); filtered on pull requests (`install-check-filter.md`). Panel smoke on `mysql:8.4` (`panel-smoke-check.md`).
- A PR's newer push cancels these three's older runs (`ci-outdated-runs.md`); a landing skips what its train checked (`ci-landing-checked.md`).
- `docker-check.yml`: the compose stack end to end, on pull requests that touch `docker/` or the files the images depend on and on every push to development (docs/memory/platform/docker.md).
- `docker-publish.yml`: GHCR images when a release is published (docs/memory/platform/docker-image-publishing.md).
- `release-packages.yml`: a published release's packages (docs/memory/release/release-packages.md).

## Which PHP versions do the checks run on?
- `php-checks.yml` has two PHP jobs: `checks` on PHP 8.6 (every step; `lint.php --vendored` reads the bundled libraries too), `php71` (#1534) on 7.1: `lint.php --vendored` and the unit tests (`-d memory_limit=-1`); on a worker's PR the changed files' syntax alone. No job waits for another (`agent-channel-experiment.md`).
- Owner (2026-12-02): the two ends of the supported range catch what changes between them (what 8.x removes or deprecates shows on 8.6, what 7.1 lacks on 7.1). PHP 8.3 still runs on every push: the sandbox is 8.3 and `tools/pre_push.sh` runs the unit tests there.
- Why 7.1: the newer PHP and PHPCompatibility (product tree only) missed what a run by hand on 7.1 found: a bundled SDK that did not parse (#1353), and code that behaves differently there (#1354, #1355, #1356, #1371, #1443, #1446; tests #1357).
- Tests run on 7.1 too: no PHP 7.2+ syntax or function in `tests/` (PHPCompatibility does not read it); a check that needs a newer PHP skips itself. GD reads WebP from a string (`imagecreatefromstring()`) from 7.3 and writes lossless WebP (`IMG_WEBP_LOSSLESS`) from 8.1; quality 101 stops PHP 7.1.

## Which action versions, and how is one bumped?
- Major tags, all on node24 since PR #872: checkout v7, setup-node v7, shivammathur/setup-php v2 (its moving v2 tag is on node24; there is no v3), docker/setup-buildx-action v4, docker/login-action v4, docker/build-push-action v7, upload-artifact v7, download-artifact v8.
- Before a major bump, read the action's changelog; a bump that changes a step gets its own PR.
- checkout v4 to v7 changed nothing: v6 keeps the token in a file under `$RUNNER_TEMP` (no step runs authenticated git), v7 refuses fork code on `pull_request_target` and `workflow_run` (not used). setup-node v5-v7: the automatic npm cache needs a `packageManager` field in a root `package.json` (there is none); `always-auth` and `registry-url` are not used.

## Which Node runs the JavaScript checks?
- Node 24 since PR #889, an LTS line. The same Node runs `node --check`, terser through npx (`tools/build_js.php --check`) and `npm ci` + esbuild (`tools/build_code_editor.php --check`).
- The job name carries the versions ("PHP 8.6, Node 24"); change it with them; `ci-landing-checked.md` reads its beginning.

Related: docs/memory/workflow/ci-runners.md, docs/memory/workflow/static-analysis.md, docs/memory/workflow/git-branches-and-shared-files.md
