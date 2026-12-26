---
name: phpmailer-embedding
description: Which PHPMailer the product loads (6.12.0 from includes/phpmailer/src), that no other PHP file stands beside it, and why it is quiet on PHP 8.5 (#9470)
module: mail
---

## Which PHPMailer runs?
- 6.12.0 (`includes/phpmailer/VERSION`), namespaced, from `includes/phpmailer/src/`. Only `includes/fn/mail.php` loads it (`Exception.php`, `PHPMailer.php`, `SMTP.php`) and `use`s its classes (`functions-php-split-rules.md`).
- Its `composer.json` asks for PHP 5.5 or later, so the 7.1 base holds.

## What else is in includes/phpmailer/?
- `language/` (the 6.x messages) and the library's own text files. The PHPMailer 5.2.22 files `class.phpmailer.php` and `class.smtp.php` and the helper `get_oauth_token.php` left the package with 2026.11.0: a script nothing uses has no place in a package, whatever the web server's rules say (architect, 2026-12-26).
- An updated site still has them until Clean Up runs: they are on `pg_clean_up_file_list()`, so the Security Scan reports them as retired (`waf/security-scan-retired-files.md`). `waf_credential_params()` keeps masking `get_oauth_token.php` for that time.
- `tests/bundled_library_php85_test.php` fails when a PHP file stands there beside `src/` and `language/`; an update of the library brings its helper again.

## Is it clean on PHP 8.5?
- Yes, unpatched (checked 2026-11-14). 6.12.0 calls `openssl_pkey_free()` only in DKIM signing (`DKIM_Sign()`), both behind `\PHP_MAJOR_VERSION < 8`, and uses no non-canonical cast. The test above checks both.
- A newer release (7.x was out in November 2026) is not needed for PHP 8.5; moving to it is an update of its own, read for behaviour changes first.
