---
name: short-link-names
description: Short link names (2026.11.0): the name and address rules, a pasted old address as a name, how a request finds its link, IIS name recovery, how two names compare.
---

## What can a name be?
- `pg_short_link_name_problem()`: letters of any language, numbers, `. _ - / [ ] ~ ( ) + , ! = @ *`; at most 191 characters (100 before 11.0.12), at most 9 stars, not stars and slashes alone, no `.` or `..` part.
- `pg_short_link_name_from_address()`: a pasted full address keeps its path (decoded, base path cut, also after leading spaces or a tab: #7720), then `pg_short_link_path_name()`: spaces to `_`, runs of `/` to one, no `/` at the ends.
- Last a language prefix the site serves goes (`/en/old` -> `old`, `pg_short_link_without_language()`): the router cuts it before the lookup, so before the redirects hunt (2026-12-17) a name `en/old` was saved and never reached. Classic screens, the File Manager (`pg_short_link_name_read()`: the same error text), the API and the CSV import use both.

## How does a request find its link?
- `router.php` looks the decoded path up as it came, then, when it differs, in the stored form (`pg_short_link_path_name()`, the router loads the module with `router_short_link_module()`): `/blog/post/`, `/Old%20Page`, `//post` reach `blog/post`, `Old_Page`, `post`.
- Symptom before (#1006): the pasted old address itself answered 404 (a WordPress permalink ends in `/`; an address with a space or `//`), only the `_` spelling or the one without the slash worked, from every save path and the CSV import alike.
- Patterns at 404 (`pg_short_link_not_found()` -> `pg_short_link_match_in()`): each pattern in its turn, the path as it came first, then the stored form; `$n` takes what the matching form gave.
- The loop checks walk `pg_short_link_match_in()` too and compare the link's own name in both forms, so an address that reaches a link only through its stored form counts as reaching it.
- IIS hands a non-ASCII path re-encoded in the ANSI code page (`ui/ascii-names-in-urls-iis.md`); `router.php` cuts the request (base path, language prefix, query string) with byte functions, then `router_utf8_name()` reads the name back from Windows-1254 (ISO-8859-9 where mbstring lacks it) before any lookup.
- Symptom before (#4346): `mb_substr()` turned each such byte into `?`, taken for the query string, so `/pg-test-kısa-çay` looked up `pg-test-k` (404), `/çay-x` drew the home page with 200 and the 404 log merged different addresses into one cut row.

## How do two names compare?
- As the router's `WHERE name = '…'` does: `pg_short_link_key()` is the database's weight string of the name under the column's collation (`pg_short_link_name_collation()`, `SHOW FULL COLUMNS`), a hundred names per query (`pg_short_link_keys()`), kept for the request. PHP does not imitate the collation.
- Under `utf8mb4_unicode_ci`: `ı`/`i`, `ø`/`o`, `ł`/`l`, `æ`/`ae` are two names; `ę`/`e`, `ș`/`s`, `ő`/`o`, `ß`/`ss`, case are one.
- Symptom before (#1033): keys were `pg_transliterate_to_ascii()` + lower case, so `hakkimizda` -> `/hakkımızda` was refused as "its own address", the CSV import skipped or overwrote `kılıf` for `kilif`, and `święta` -> `/swieta` was saved as an endless self-redirect.
- Without a connection (the test runner) `pg_short_link_fold()`: NFKD without marks, lower case (intl), only lower case without intl.

## What may an address destination be?
- `pg_short_link_url_problem()`: http/https or a path on this site, no `//` start, no backslash or control character (`pg_web_address_problem()`, shared with the auto dialog URL: `core/web-address-rule.md`), within the column; on every save path (classic screens, File Manager wizard, API, CSV import).
- Symptom before: the File Manager wizard (`pg_short_link_read_request()`) saved `javascript:`, `data:` or `//host`, which the other paths refused (`tests/explorer_short_link_url_test.php`).

Tests: `tests/short_link_redirects_test.php`. PRs: #699, #1006, #1033.
