---
name: disable-functions-rule
description: Shared hosts remove functions via disable_functions; in PHP 8 they throw Error, so guard with function_exists() and treat their output as optional. ini_set() goes through pg_ini_set().
module: ini_set
---

## Why must disable-able functions be asked before calling?
- Shared hosts remove functions with `disable_functions`; the list is not ours.
- **In PHP 8 a disabled function is an undefined function:** `function_exists()` returns false, calling it throws `Error`, `@` does not silence it.
- First field crash (2026-09-01): `@disk_free_space()` in the preflight card turned the upgrade screen into a white page on a customer server.

## Which functions were seen disabled in the field?
- `disk_free_space`, `disk_total_space`, `ini_set`, `ini_get_all`, `set_time_limit`, `ignore_user_abort`, `getmypid`, `php_uname`, `sys_getloadavg`, `getrusage`, `error_log`, `mail`, `fsockopen`, `symlink`, `chmod`/`chown`, the whole `exec`/`shell_exec`/`proc_*`/`posix_*` family.

## What is the rule?
```php
pg_time_limit(0);              // never set_time_limit(): includes/fn/ini_set.php
pg_ini_set('memory_limit', '512M'); // never ini_set()
$pid = function_exists('getmypid') ? getmypid() : uniqid();
$request['uname'] = function_exists('php_uname') ? php_uname() : PHP_OS;
```
- What these functions give is always optional: if missing the answer is "unknown", the flow does not stop.
- No exceptions in the install/upgrade path (`install/index.php`, `includes/migrations/*`): it is the path that runs first on a new server.
- In `runner.php`, `install_log()` wraps `error_log`; the preflight card is wrapped in `catch (Throwable)` so whatever breaks inside it, the upgrade is still offered.

## How is a PHP setting changed on the installer's, the update's and the panel's way?
- Through `pg_ini_set($name, $value)` (`includes/fn/ini_set.php`), never `ini_set()`: on PHP 8 a host that disables it stopped the installer and every page with "Call to undefined function ini_set()".
- Where `ini_set()` is missing it uses `error_reporting()` and `set_time_limit()`, and keeps `session.*` for `pg_ini_session_options()`, which every `session_start()` is given: without that the cookie lost Secure, HttpOnly and SameSite. Other settings stay the host's.
- The installer goes on and says it among its server checks ("PHP settings: Fixed by the host"). A whole installation, the sign-in and the dashboard ran with `disable_functions=ini_set` on PHP 7.1 and 8.3.
- `tests/ini_set_test.php` refuses a direct call in the installer, `router.php`, `init.php`, `get_file.php`, the updater and backup calls, the API's fault guard and the migrations.
- Left with direct calls, each fatal there on PHP 8 when its screen is opened: the import screens, `edit_files.php`, `find_and_replace.php`, `view_log.php`, the order and visitor reports, `auto_backup.php`, the File Manager's zip and backup calls, `image_engine.php`, PHPMailer's `sendmail_from`. Change the line when the file is touched.
