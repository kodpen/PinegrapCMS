---
name: security-scan-php-settings
description: Security Scan PHP rules: allow_url_include, display_errors and PHP2Shell fixes; how ini values are read and why a command-line run judges the web server's kept PHP
module: security_scan_accounts
---

## Which rules, places and severities?
- In `includes/fn/security_scan_accounts.php` beside the account rules (`security-scan-accounts-settings.md`); tests `tests/security_scan_accounts_test.php`.
- `php_allow_url_include` (high), `php_display_errors` (low), places `setting:<name>`. Read as PHP reads them (#16991): a boolean is on for On/yes/true or any number but 0 (`pg_security_ini_on()`); display_errors is on for On/yes/true/`stdout` or a number but 0 and 2, off for `stderr` (`pg_security_display_errors_on()`).
- The PHP rules judge the web server's PHP (#16991): a web run (Scan now, the job opened by hand) keeps its settings, version and PHP2Shell state in `config_text` row `security_scan_web_php`; a command-line run (crontab `php job.php`) judges that copy, whose PHP may be another, and before any web run checks no PHP rule (`pg_security_php_env_choose()`). The copy is as fresh as the last web run.
- `php_security_fixes` (place `setting:php_version`): `pg_php2shell_status()` as System Status reads it; missing critical, unknown medium, likely_fixed passes (`platform/system-status-php-security-fixes.md`).

## Why not read the PHP of the run itself?
- The scheduled task runs `php job.php` on the command line; shared hosts often give the command line another PHP version and php.ini than the web server. Before #16991 the scheduled run judged that PHP, and a web Scan now and the next scheduled run turned the same findings open and gone in turn.
