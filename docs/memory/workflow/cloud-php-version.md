---
name: cloud-php-version
description: tools/install_ci_php.sh gives a cloud session the PHP version CI's unit tests run (8.6): why, how far it trusts the package source, when the image's PHP stays, raising the version
---

## Why does a session install a PHP?
- The image brings 8.3, CI runs the tests on 8.6. What 8.4 to 8.6 deprecate says nothing on 8.3: the whole suite passed before the push and the run on CI was red, with a "Run failed" e-mail to the owner.

## What does it do?
- Run by hand, once in a session: `bash tools/install_ci_php.sh`. No hook starts it; that waits for the owner's yes. It installs `php8.6-cli` with mbstring, mysql, gd, intl, xml, zip, curl and sqlite3 from `ppa:ondrej/php`, then `update-alternatives` makes it `php`. About 15 s the first time (2026-12-25), nothing (0.06 s) when `php` is that version already. Its one line always says which PHP the session has now.
- With `--session-start` (for a SessionStart hook) it does nothing unless `CLAUDE_CODE_REMOTE=true`.
- Never while a push runs its tests: they lose their PHP.

## How far is the package source trusted?
- The key is used when its fingerprint is the one in the script and it is the only key in the answer; it signs that source alone; only that source's list is read; the source and the key file are taken away after the installation.
- Another key, no network, another distribution than Ubuntu noble, no root: the image's PHP stays, one line says so, the exit code is 0. Limits: 10 s for the key, 20 s for the list, 35 s for the packages, all fetched before the first is installed.

## How is the version raised?
- In `php-checks.yml` (the first `php-version`) and in `WANTED` of the script together: `tests/cloud_php_version_test.php` compares them. PHP 7.1 stays CI's own job.

Related: docs/memory/workflow/ci-workflows.md, docs/memory/workflow/pre-push-checks.md
