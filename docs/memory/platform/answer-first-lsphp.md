---
name: answer-first-lsphp
description: pg_finish_request() sends the answer before the work after it on PHP-FPM and LiteSpeed; pg_command_line() tells lsphp in a crontab line from a web request (#24262)
module: ini_set
---

## How is the answer sent first?
- Close the session, then `pg_finish_request()` (`includes/fn/ini_set.php`): `fastcgi_finish_request()` under PHP-FPM, `litespeed_finish_request()` under LiteSpeed's LSAPI, which has no function of the first name. It answers false where the visitor waits (mod_php, CGI, IIS, the command line).
- `pg_finish_request_works()` asks without sending, where the work goes elsewhere if the server cannot (`ws_voice_carry_on()`, `ws_api_carry_on_where()`).
- Symptom before #24262: on LiteSpeed the visitor waited for account e-mails, the automatic invoice and receipt, the monitor's insert; voice transcripts and answers asked for over the API waited for the hourly job. Measured with 3 s of work: 3.01 s, now 0.03 s, and the work is done.
- `tests/ini_set_test.php` refuses a direct call or a `function_exists()` of either name anywhere else.

## Why not `PHP_SAPI === 'cli'` for the command line?
- `lsphp job.php` in a crontab says `PHP_SAPI` = `litespeed`, as a web request does. Symptom before: the general job ended with "An unexpected error occurred." and no scheduled job ran.
- `pg_command_line()` also takes a `litespeed` run that has the script as its first argument and no method, address or remote address. A web request never passes: arguments in its query do not count.
- Asked by `pg_cron_is_background_run()`, `job.php`, `seo_analyze_job.php`, `waf_unban.php`, the installer's two command lines and the monitor. Other `PHP_SAPI` checks choose a text or a wait and were left; a model call in an `lsphp` job has a web request's time (`ws_ai_call_timeout()`).
- The first answer holds for the whole run: the installer and a page drawn as a visitor write `REQUEST_METHOD` into `$_SERVER`.
- A new script for the command line loads `ini_set.php` and asks `pg_command_line()`.

Related: docs/memory/platform/disable-functions-rule.md, docs/memory/platform/site-on-litespeed-hunt.md
