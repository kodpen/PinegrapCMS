---
name: php86-audit
description: The PHP 8.6 runtime audit (2026-12-02): the 8.6.0 build, lint and tests, bundled libraries, install, upgrade, panel and checkout pass, the faults and their fixes; CI on 8.6 since #13052
---

## Which PHP 8.6 was used?
- No Ubuntu 24.04 package; php-src tag `php-8.6.0` built into `/opt/php86` (cli, cgi, fpm) with mysqli, pdo_mysql, mbstring, gd (bundled, WebP, FreeType, JPEG), intl (ICU 74.2), xml, zip, curl 8.5.0, OpenSSL 3.0.13, opcache. The 8.3 the tools use stayed on PATH.
- A source build's default MySQL socket is `/tmp/mysql.sock`: set `mysqli.default_socket` to `/var/run/mysqld/mysqld.sock`, or the installer answers "The database of this site cannot be reached".

## What passed on 8.6?
- `php tools/lint.php --vendored`: 3,641 files parse.
- iyzipay 2.0.59 (a payment and an installment query to a closed local port, through `Curl.php`'s failure answer), BoxPacker (three items over two boxes), PHPMailer 6.12.0 (MIME with DKIM, SMTP to a closed port) and dompdf 3.1.6 (a PDF with Turkish text, SVG and PNG): no error under E_ALL. Their 8.5 notes hold unchanged.
- A clean install (`tools/setup_sandbox.sh` with 8.6 first in PATH, 469 tables), 2026.4.10 installed from its tag (302 tables), then `install/index.php automated_upgrade`: `ok: 2026.4.10 -> 2026.11.0`, schema equal to the fresh install's line for line.
- On both sites, with php.ini at E_ALL (`SET_ERROR_REPORTING` false, Debug on): panel home, products list, a product screen, catalog, add to cart, cart, shipping, shipping method, billing, preview and a placed card order, and all 19 Settings dialog panes; no `php_errors.log` line, no script error.

## What failed on 8.6?
- #13034: `spl_object_hash()` is deprecated; docx saves in `office_edit.php` and `office_docx_table.php` called it (19 unit test errors). Fixed: `pg_office_object_key()` in both (PR #13039; the table save's string callback in PR #13049, issue #13040). dompdf's bundled html5-php calls it on every PDF, caught silently by dompdf's own handler.
- #13035: bundled GD reads an animated WebP's first frame; `image_webp_read_test.php` failed twice. Fixed: an animated WebP is refused before GD on every version (PR #13045).
- #13036: `file_put_contents()` answers false when the stream's flush fails; the lang cache test's wrapper had no `stream_flush()`. Test only; fixed in PR #13042.
- #13037: classic Stripe's `Stripe_Charge::create()` logged `get_class()` without arguments and a dynamic `$_apiKey` (also on 8.3). Fixed in PR #13043.
- #13038: a card expiry without a slash logged `Undefined array key 1` in `submit_order.php` (every PHP from 8.0). Fixed in PR #13044.

## Where does PHP 8.6 run now?
- Pinegrap supports PHP 7.1–8.6. The trial job (#13030) ran every unit test green on 8.6; since #13052 CI's main `checks` job runs every step on 8.6 for every pull request, beside `php71` (`workflow/ci-workflows.md`).

## What was not covered?
- No network: no real iyzico, Stripe or SMTP answer. No Apache or FPM: PHP's built-in server only. The deprecated-call scan and PHPCompatibility are the other part of the audit.

Related: docs/memory/platform/gd-webp-read.md, docs/memory/core/stripe-classic-embedding.md, docs/memory/core/phpmailer-embedding.md
