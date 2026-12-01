---
name: second-dev-machine
description: The owner's second Windows PC: no site, tools under C:\dev\tools (PHP 8.5, MySQL 8.0, gh, Playwright), the clone kept LF, the test memory limit, sandboxes there
---

## What is this machine?
- The owner's second Windows 11 PC, set up 2026-12-01. It runs no site: no IIS, no MySQL service, no `data/config.php`. dev.pinegrap.com stays on the first PC (`sandbox-and-environment.md`); nothing here reaches its database.
- Sessions there write code, run the checks and tests, push, and open screens on a throwaway sandbox.

## Where are the clone and the tools?
- Clone: `C:\dev\pinegrapcms` on `development`, outside OneDrive (sync broke files in the old copy). The first PC's clone moved to `C:\dev` too.
- `C:\dev\tools\php`: PHP 8.5 NTS x64 from windows.php.net, on the user PATH. `php.ini` turns on mysqli, mbstring, intl, gd, zip, curl, openssl, sodium, pdo_mysql, fileinfo, exif; `curl.cainfo` and `openssl.cafile` point to `extras\ssl\cacert.pem`; `memory_limit = -1`.
- `C:\dev\tools\mysql\bin`: MySQL 8.0 binaries only, no service, on the PATH; for sandboxes.
- `C:\dev\tools\gh\bin`: GitHub CLI, signed in as erdaltyy (repo scope, push). Unlike the first PC, `gh api` works here.
- Node 24 with Playwright installed globally (`NODE_PATH` = `%APPDATA%\npm\node_modules`) and its Chromium, so `tools/screenshots/*.js` run as in a cloud container.
- Git for Windows with Git Bash; the pre-push hook is installed.

## Why must the clone keep LF?
- Git for Windows checks out with `core.autocrlf=true`. Tests that read sources and look for `\n` then fail: 134 failures and 7 errors in a first full run (`bell_row_test`, `code_editor_test`, `barcode_label_print_escape_test` and others).
- The clone has `core.autocrlf=input` and `core.eol=lf` and was checked out again, so its files match CI and the cloud. A new Windows clone does the same before it runs the tests.

## How does the full suite run here?
- `php tools/test.php` with the `memory_limit` above, as CI does (`unit-test-runner.md`). At 512M it stops with "Allowed memory size exhausted" in `tools/test.php`, on Linux too.

## How is a sandbox made here?
- As `sandbox-on-windows.md`, with this machine's `C:\dev\tools\mysql\bin` for the MySQL binaries. Name the database `pinegrap_sandbox`: `tools/screenshots/seed.php` refuses any other.
- Each sandbox takes its own ports and opens as `http://<name>.localhost:<port>/`; stop `mysqld` and `php -S` when done.

## What blocked PHP at first?
- Windows Smart App Control refused the unsigned `php.exe` ("blocked by your organization's Device Guard policy"); signed MySQL ran. Owner turned Smart App Control off on 2026-12-01.
