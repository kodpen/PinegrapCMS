---
name: sandbox-and-environment
description: Cloud sandbox (PHP 8.3, 8.6 by a script, no Composer), when and how to run tools/setup_sandbox.sh, how it serves theme files, the owner's dev machine dev.pinegrap.com and its checkout
---

## What does a cloud session have?
- PHP 8.6, CI's version: a SessionStart entry (#21203) runs `tools/install_ci_php.sh` over the image's 8.3, 11 to 15 s (two containers, 2026-12-25); by hand in a session without the entry (`cloud-php-version.md`). No Composer. Reading, editing and the checks under `tools/` need no setup; `bash tools/static_analysis.sh` fetches its pinned PHPStan and PHPCompatibility from GitHub on first use (`static-analysis.md`).

## When do I need a running instance?
- To reproduce a runtime error, and for a step that changes a screen. `bash tools/setup_sandbox.sh` installs and starts MariaDB, creates the database, writes `data/config.php`, runs the installer and serves on `127.0.0.1:8000` (no SQL dump; the schema comes from the migration runner).
- It marks `data/config.php` skip-worktree (never staged); `--cleanup` undoes that and restores `<?php ?>`. `check_pr.php` refuses a change to it anyway (`branch-guards.md`).
- If it fails, report why; do not work around it.
- Every step that changes a panel or Workspace screen opens it there before `ready` (owner 2026-11-29, `screen-step-opens-screen.md`), in the browser or with `tools/screenshots/shoot.js` (`ui/panel-screenshots.md`). A screen's look is a path no unit test reaches; the images are never committed.
- Say in the PR when no running instance was set up and what could not be verified.

## How does the sandbox serve theme files?
- PHP's built-in server runs `tools/sandbox_router.php` as its router, the part the root `.htaccess` plays in production: an existing file or folder is served as is, `data/` and `includes/` (and `.git`, `..`) answer 403, everything else (theme CSS, logos and other files from the `files` table, friendly URLs) runs `pinegrap/router.php` with `SCRIPT_NAME` set to it. Without it those files answered 404 and pages opened unstyled (PR #2222).

## What is dev.pinegrap.com?
- The owner's Windows PC: IIS 10 behind cloudflared, MySQL 8.0, no mail server, no AI key. Cloud sessions cannot reach it (or kodpen.com / pinegrap.com).
- Its PHP: `C:\PHP` = 8.5.11 x64 NTS, for the site and on PATH (from 2026-10-25); OpenSSL 3.5.8 with no `openssl.cnf`. The full unit suite passes there (#1669, #1678), so `git push` runs the pre-push hook as anywhere: a failure there is real, no `--no-verify`.
- Only one Remote Control session at a time works there; cloud threads never start one. They put dev checks in the PR's "Could not verify" section and questions to the architect in the agent channel, else under `## Decision question` in the PR body (`architect-asking.md`).
- `gh` is not installed there. A session linked to that machine calls the GitHub REST API with the token `git credential fill` returns for github.com (the credential git push uses) through a small PowerShell helper in its scratchpad; those requests do not pass the cloud proxy, so bodies edited that way carry no Claude Code footer.
- Testing on it, what may be written there and its shared checkout: `dev-machine-testing.md`. A throwaway install beside it: `sandbox-on-windows.md`. GitHub from there: `github-rest-without-gh.md`.

## How does a session linked to that machine update dev's checkout?
- Only as `dev-machine-testing.md` says: `git merge --ff-only origin/development`, on `development` and not ahead.
- Its shell (`device_bash`) is a Linux VM over the mounted folder: each call ends within 180 s and takes its background jobs with it, and deleting needs the owner's approval for the folder (`device_request_delete_permission`). A killed git leaves `.git/index.lock`: remove it only when no git runs.
- Files written from Windows have CRLF; compare contents with `tr -d '\r' < file | git hash-object --stdin`.
