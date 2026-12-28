---
name: deprecated-resource-free-calls
description: Handles are freed with unset(), not curl_close(); a test keeps own code free of what PHP 8.1-8.6 deprecates; db_connect() checks with SELECT 1; pg_office_object_key() replaces spl_object_hash()
---

## How is a cURL or finfo handle freed?
- `unset($ch)` / `unset($finfo)`. `curl_close()`, `finfo_close()` and `openssl_x509_free()` do nothing since PHP 8.0 (the handles are objects freed with their last reference) and are deprecated in 8.5 (`openssl_x509_free()` in 8.4). On PHP 7 `unset()` frees the resource too.
- A call kept on purpose sits behind `if (PHP_VERSION_ID < 80000)` with a `phpcs:ignore` naming the guard on the same line (`imagedestroy()` in `includes/image_engine.php`, `xml_parser_free()` in `includes/workspace/notes_enex.php`). New code just unsets.
- Embedded libraries (`includes/stripe`, `iyzipay-php`, `phpmailer`, `dompdf`, `boxpacker`, `qrcode`, root `mysqldump.php`, `pclzip.lib.php`, `excel_reader2.php`) keep their own calls; the test does not read them. dompdf and PHPMailer 6 guard theirs upstream (`dompdf-embedding.md`, `phpmailer-embedding.md`).

## What keeps a deprecated call out of own code?
- The one list and the scan by token: `tools/deprecated_calls.php`; the next name is one line there. `tools/lint.php --files` runs it on the changed files, first in `tools/pre_push.sh` and in CI's syntax step, on any PHP version, and says what to write; `tests/deprecated_calls_test.php` reads every own file.
- Functions (free calls, `utf8_encode()`, `strftime()`, `mysqli_ping()`…). In `tests/` the code inside strings is read too; SQLite's old PDO methods: `workflow/test-sqlite-connection.md`.
- Also the constants (`FILTER_SANITIZE_STRING`, `E_STRICT`, `PDO::MYSQL_ATTR_*`…), the casts `(integer)`/`(boolean)`/`(double)`/`(binary)`, the backtick operator, `->setAccessible()`, `get_class()` without an argument and `fputcsv()`/`fgetcsv()`/`str_getcsv()` without the escape argument. A line with `phpcs:ignore` is let through.
- PHP 8.6 (php-src UPGRADING section 4, `rfc/deprecations_php_8_6`, `rfc/eol-oniguruma`): `spl_object_hash()`, `is_double()`/`is_long()`/`is_integer()`, `doubleval()`, `strcoll()`, `metaphone()`, `spl_classes()`, `mysqli_get_charset()`, `mysqli_stmt_init()`, every `mb_ereg*`/`mb_regex_*`/`mb_split()`.
- Also `SORT_LOCALE_STRING`, `MB_ONIGURUMA_VERSION`, `->get_charset()`, `->stmt_init()`, `->setCsvControl()`/`->getCsvControl()`, `define()` with a third argument and `return` inside `finally`. 8.6 removes nothing own code calls.
- A string that is a deprecated function's whole name is a callback (`array_map('spl_object_hash', …)`); an array key, an array-literal item and the argument of `function_exists()`, `is_callable()`, `lang()`, `_sdT()` are text. Since PR #13049: the direct-call scan missed such a callback in `office_docx_table.php`.
- Not scanned (no token tells them): ArrayIterator's deprecated methods (ArrayObject shares the names), objects passed to `http_build_query()`/`array_walk()`, `is_a()` with a string. PHPCompatibility 10.0.0-alpha3 sniffs some of these (`workflow/static-analysis.md`).
- Why: `bash tools/static_analysis.sh` checks only `pinegrap/` (`tools/ws_client.php` kept two `curl_close()` calls until PR #9468).

## How is an object keyed in a set?
- `pg_office_object_key()` (`includes/fn/office_edit.php`): `spl_object_id()` on PHP 7.2+, `spl_object_hash()` (deprecated in 8.6) only on 7.1, which lacks the other. The DOCX save counts its changed paragraphs with it, and the table save its distinct deleted rows (`array_map('pg_office_object_key', …)` in `office_docx_table.php`).

## How does db_connect() tell a reused connection is alive?
- It runs `SELECT 1` on `db::$con` inside `try`/`catch (Throwable)` and frees the result. `mysqli_ping()` is deprecated in 8.4; a throw or failure falls through to a new connection.

## What else went with it?
- `cloudflare.php` and `download_assistant.php` pass `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401` to `htmlspecialchars()` (PHP 8.1's default; PHP 7 now escapes quotes too).
