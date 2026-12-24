---
name: pre-push-checks
description: git push runs tools/pre_push.sh first (installed when a cloud session starts in the clone): which CI checks it runs on the pushed commit, why, installing it elsewhere, its blind spots, skipping
---

## Why does a push run checks?
- A failed workflow run on a pull request branch sends a "Run failed" e-mail to the account that pushed, and cloud sessions push under the owner's account. On 2026-10-21/22, 16 runs failed on PR branches (7 memory index, 4 unit tests, 3 one parse error, 1 PHPCompatibility, 1 pecl.php.net outage); 12 would have failed in the session too.

## What does it run, and when?
- In a temporary worktree of the commit being pushed (about a second; edits, ignored files and a sparse checkout do not count). What runs follows from what the branch changes since it left `origin/development`, as CI checks the whole pull request:
  - every push: the memory files (`--files`; `--check` on `development` and trains) and, with a base, the branch's commits and changelog (`tools/check_pr.php`, `branch-guards.md`); a `merge-train/*` push runs only this row, CI runs the rest on the train PR;
  - any change outside `docs/`, `.github/`, `.claude/`, the root `*.md` files and `license.txt`: `php -l` of the changed PHP files, `check_lang`, `check_bindings`, `check_api_schema`, `check_audit_rules`, `check_copies`, `check_bs6 --strict`, `build_css` before the unit tests (`--check` on `development`);
  - a change under `pinegrap/assets/js/`, to a bundle list or `tools/build_js.php`: `node --check` of the three panel scripts CI checks and `tools/build_js.php` (`--check` likewise), which installs terser once a run with npm; skipped with a note when node, npx or the npm registry is missing.
- A docs-only push takes under two seconds, a code push as long as its unit tests (2026-12: 2 minutes on CI, about 11 on Windows). Without `origin/development` it runs everything, the whole-tree `tools/lint.php` too. Deletions and tags are not checked.
- CI alone runs PHPStan, PHPCompatibility, the tests on PHP 7.1 (`ci-changed-files.md`), the code editor bundle (`npm ci`), the install check and the Docker check. A fast step added to `php-checks.yml` goes in the script too.

## What can it not see?
- A failure that exists only in the merge with `development` (an index or a test broken by what development gained meanwhile), a test that fails only on CI's newer PHP patch release, and anything written to a branch without `git push`: the GitHub contents API, MCP `push_files`/`create_or_update_file`, the web editor, "Update branch".

## How is it installed?
- `.claude/settings.json` has a `SessionStart` hook that runs `tools/install_git_hooks.sh --session-start`. In a cloud session (`CLAUDE_CODE_REMOTE=true`) that starts inside this clone, on a branch that carries the script, it writes a shim to the clone's `pre-push` hook (shared by every worktree), which runs the `tools/pre_push.sh` of the worktree a push starts from, and it prints the line "git push runs tools/pre_push.sh first …" into the session's context. A checkout without the script (main, release branches) pushes unchecked.
- Sessions that start elsewhere and the owner's machine run `bash tools/install_git_hooks.sh` once. A `pre-push` hook that is not the shim, or `core.hooksPath`, is left alone; the installer prints a guarded line to put first in that hook that passes the refs on.
- By hand: `bash tools/pre_push.sh [<base>]` checks HEAD.

## Does it work on Windows?
- Yes, from Git Bash with a Windows PHP. A limit a test left could stop the unit tests (`unit-test-time-limit.md`).

## May a push skip it?
- Not to push a commit that fails: fix it and push again. `git push --no-verify` only when the script itself is broken (say so in the PR), and fix the script.
- A merge train's landing alone: `--land` names the commit CI has just passed in `PG_MERGE_TRAIN_LANDING` and that push to `development` is not checked (`merge-train-landing.md`). Never set it by hand.

Related: docs/memory/workflow/ci-workflows.md, docs/memory/workflow/memory-index-key-rules.md
