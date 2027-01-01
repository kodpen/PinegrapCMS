---
name: disable-functions-rule
description: Hosts remove functions via disable_functions, on PHP 8 a call throws: pg_ini_set(), pg_time_limit(), pg_ignore_user_abort(), others behind function_exists(); jobs lost when time runs out
module: ini_set, library_functions
---

## Why must disable-able functions be asked before calling?
- Shared hosts remove functions with `disable_functions`; the list is not ours.
- **In PHP 8 a disabled function is an undefined function:** `function_exists()` returns false, calling it throws `Error`, `@` does not silence it.

## Which functions were seen disabled in the field?
- `disk_free_space`, `disk_total_space`, `ini_set`, `ini_get_all`, `set_time_limit`, `ignore_user_abort`, `getmypid`, `php_uname`, `sys_getloadavg`, `getrusage`, `error_log`, `mail`, `fsockopen`, `symlink`, `chmod`/`chown`, the whole `exec`/`shell_exec`/`proc_*`/`posix_*` family.

## What is the rule?
```php
pg_time_limit(0);              // never set_time_limit(): includes/fn/ini_set.php
pg_ini_set('memory_limit', '512M'); // never ini_set()
pg_ignore_user_abort(true);    // server-config-litespeed.md
$pid = function_exists('getmypid') ? getmypid() : uniqid();
$request['uname'] = function_exists('php_uname') ? php_uname() : PHP_OS;
```
- What these functions give is always optional: if missing the answer is "unknown", the flow does not stop.
- No exceptions in the install/upgrade path (`install/index.php`, `includes/migrations/*`): it is the path that runs first on a new server.
- In `runner.php`, `install_log()` wraps `error_log`; the preflight card is wrapped in `catch (Throwable)` so whatever breaks inside it, the upgrade is still offered.

## How is the answer sent before the work after it?
- `pg_finish_request()` in the same file, `pg_finish_request_works()` to ask first: `platform/answer-first-lsphp.md`.

## How is a PHP setting or a longer time asked for?
- `pg_ini_set($name, $value)`, `pg_time_limit($seconds)`, `pg_ignore_user_abort()` (`includes/fn/ini_set.php`; loaded by `memory_limit.php` and `functions.php`, so by every request). A screen calls them after `include('init.php')`: before it they do not exist.
- Where `ini_set()` is missing, `pg_ini_set()` uses `error_reporting()` and `set_time_limit()`, and keeps `session.*` for `pg_ini_session_options()`, which every `session_start()` is given: without that the cookie lost Secure, HttpOnly and SameSite. `pg_time_limit()` falls back to `max_execution_time`. Else the host's setting stays.
- Symptom before #20173 and #20218: "Call to undefined function ini_set()" on the installer, then on every import screen, `find_and_replace.php`, `view_log.php`, the order and visitor reports, `auto_backup.php`.

## What do the bundled libraries do there? (never edited)
- `includes/fn/library_functions.php` gives PHPMailer an `ini_set()` in its own namespace (`sendmail_from` around `mail()`) and, on PHP 8, a `php_uname()` for the Stripe library and pclzip.
- PHPMailer's `set_time_limit()` reads `disable_functions` first; `mail()` is asked for by `email()`; `popen()` is only its sendmail mode, which nothing uses. dompdf asks for `ini_set()` itself.

## Which test keeps it so?
- `tests/ini_set_test.php` reads all own PHP files: a direct call of the three fails, and so does a call of `getmypid`, `php_uname`, `chmod`, `disk_*_space`, `exec` and its family, `gethostby*`, `dns_get_record`, `opcache_*`, `putenv`, `mail` with no `function_exists()` in the 45 lines above.

## What is still called without asking?
- `error_log()` (on failure paths), `readfile()` (downloads), `ini_get()`, `curl_exec()`, `fsockopen()`.

## Which jobs are lost when the host's time ends them?
- Resumable: the update's backup and replace steps, the installer's restore, the search index, Content Import (`import.php`).
- Not: `auto_backup.php` (no half archive is left, the next run begins again) and the one-request imports of contacts, users, products, submitted forms and key codes: rows written stay, no result screen says how far it came. The host's limit (often 30 s) applies where both functions are disabled.
