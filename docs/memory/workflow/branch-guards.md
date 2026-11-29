---
name: branch-guards
description: tools/check_pr.php (#1878): fails a trailer, a non-Erdal Güral author or committer, a changelog.txt or config.php change; warns above 1,000 product lines; refuses an empty Screen check
---

## What does it check?
- On the commits of a branch that `origin/development` does not reach: no `Co-Authored-By:` or `Claude-Session:` line (any case, at the start of a line), author `Erdal Güral <erdaltyy@gmail.com>` (name and address exactly), committer the same or `GitHub <noreply@github.com>`.
- On the change since the merge base: no change of any kind to `pinegrap/data/config.php` (edit, deletion, mode, rename to or from it; the diff is `--no-renames`), whose tracked content stays `<?php ?>`; no edit to `pinegrap/changelog.txt` (`working-mode.md`); above 1,000 product lines (under `pinegrap/`, `.min.js` and `includes/local/` not counted) a warning annotation, never a failure (`working-mode.md`, PR size).
- No change to a memory list `memory_index.php` generates but inside a README's key rules, nor to a built bundle (`check_pr_bundles()`): the landing writes them.
- Why config.php (#2386, PR #2845): a sandbox's config.php (database login, `ENCRYPTION_KEY`) was committed in #2342; the sandbox's skip-worktree mark is local only.
- Why the rest: a merge commit with Claude's default author (2026-10-26); the rules were text only (#1878).

## Where does it run?
- CI: the `guards` job of `php-checks.yml`, on pull requests to `development` that are ready (a merge train as a draft too), with the full history (`fetch-depth: 0`). Failures are error annotations.
- Before a push: `tools/pre_push.sh` runs it on every push that has a base (`pre-push-checks.md`), the branch taken from the pushed ref.
- By hand: `php tools/check_pr.php origin/development HEAD --branch=<name>`.

## Who skips what?
- `merge-train/*`, `development` and `main` skip the author, changelog and size checks: they carry other branches' commits and the merging session writes the changelog. A pull request opened by `dependabot[bot]` (`--identity-exempt`, set by the job from the PR's user, never from the branch name) skips the same. The trailer and config.php checks apply everywhere: a train must not carry config.php either.

## Why is GitHub allowed as committer?
- GitHub commits as `GitHub <noreply@github.com>` what it makes for the signed-in account (web merge, "Update branch", web editor, contents API / MCP `push_files`); the author is still judged, so only the committer is let through.

## Why does it quote git's arguments itself on Windows?
- Windows `escapeshellarg()` turns `%`, `!` and `"` into spaces for cmd.exe, which git (started with `bypass_shell`) never sees: every push from Windows failed with `invalid --pretty format`. Since #2091 `check_pr_windows_arg()` quotes as git's C runtime splits a command line (`proc_open()`'s list form needs PHP 7.4).

## What is the screen check?
- `--screen-only` with the PR body in `PG_PR_BODY`, run by `screen-check.yml` alone (`screen-step-opens-screen.md`): a change under `pinegrap/` (language files, `.min.*`, `assets/lib/` not counted) needs a filled `## Screen check`; markup added (a tag or `class=` in PHP/JS, any stylesheet line) refuses a bare "none". Without the variable it is silent.
- Own workflow on `edited` too: an edited body is judged in seconds, and a skipped `php-checks.yml` job would turn its red result green. The body goes in by `env:` only, never printed.

## How is a failing branch fixed?
- A wrong author: `git config user.name/user.email`, then `git rebase --exec 'git commit --amend --no-edit --reset-author' origin/development` (a trailer: amend the message); pushed, `--force-with-lease`.
- A `changelog.txt` edit: revert it, name the line in the PR body.
- A `config.php` change: `git checkout origin/development -- pinegrap/data/config.php` and commit; after a sandbox, `bash tools/setup_sandbox.sh --cleanup` first.

Related: docs/memory/workflow/pre-push-checks.md, docs/memory/workflow/pr-footer-and-trailers.md, docs/memory/workflow/ci-workflows.md
