---
name: request-memory-limit
description: What an ordinary request takes under the default memory_limit of 128 MB without OPcache, the one function that raises it, the words read from an index, the tests that warn early
module: memory_limit, lang_files
---

## Why did requests end with "Allowed memory size of 134217728 bytes exhausted"?
- Without OPcache every PHP file a request includes stays in its memory as compiled code: `functions.php` 73 MB on PHP 8.3 (453 modules), the Workspace's `bootstrap.php` 50 more, the Site API's files 20 more. A translated language was a map of 19.5 MB on top. Rows matter little: a year's data added 2 to 4 MB.
- Symptom: blank page or empty `api.php` answer with status 500; the PHP error log names `includes/fn/lang.php`, `functions.php` or `includes/workspace/bootstrap.php`. Dashboard, Workspace, folder list, Site API and general job failed, on PHP 7.1 in English too (PR #20025).

## What keeps a request small now?
- `init.php` calls `pg_memory_limit_raise()` before `functions.php`, on every request: to 256M when the limit is lower, never lower, "no limit" left alone. So do the scripts that come without `init.php`: `install/index.php`, `router.php` where it draws the database error page, `get_file.php`. The function is the only place that writes this limit for a request; it is only a ceiling: a request takes what it uses.
- On every request, not only the heavy ones: a PHP worker (PHP-FPM, mod_php) keeps a heavy request's memory for the next one, which then failed under 128M while using 73 MB (5 of 232 requests on PHP 8.3). Never move it back to the heavy places.
- `lang()` reads a word from the language's index: `core/lang-compiled-cache.md`.
- A screen outside the Workspace loads a part of it for one question: `workspace/workspace-parts.md`.
- The older `ini_set('memory_limit', …)` lines (reports, zip, backups) call it once their lines are touched.

## What does a request take?
- Sandbox, PHP 7.1.33, a process a request, no OPcache, Turkish, peak MB, before and after PR #20025:

| Request | Before | After |
|---|---|---|
| Dashboard | 161 | 92 |
| Folder list | 157 | 84 |
| A user's screen | 226 | 152 |
| Dashboard cards | 175 | 156 |
| Settings search | 181 | 162 |
| Workspace polling | 136 to 155 | 136 |
| A product, an offer | 167 to 171 | 150 to 152 |
| Orders, products, contacts | 103 to 109 | 86 to 90 |
| A visitor's page | 103 | 84 |

- PHP 8.3: a Site API or MCP call 172 → 154, most jobs 98 → 79, the general job with nothing due 153 → 107 (its own part). Over 128 it needs the raise, or OPcache.

## What does the host's owner read?
- System Status, "PHP Memory" (grey, not scored; yellow when the server refuses the raise), and the installer's server checks: one text, `pg_memory_limit_advice()`: OPcache on (recommended), or `memory_limit` 256M. A command-line run says nothing: it has another PHP's settings.
- Staff whose request runs out read one sentence (`pg_memory_limit_answer()`, JSON from `api.php`), called by `pg_error_shutdown()`, which first frees 512 KB kept for it. A PHP 7.1 build ran no shutdown function after a memory error: there the page stays blank.

## Which test warns early?
- `tests/request_memory_limit_test.php`: the bare load of a visitor's page and a panel screen (100 MB each, under 128M), the general job (100, `workspace/workspace-part-job.md`) and a Site API call (172), each in a process of its own. The last one may only not grow.
- `php tools/measure_load.php [functions|workspace|api]` prints one line a file with its megabytes.

## Where is a new file loaded?
- A new file that one screen, one driver or one job needs is loaded where it is needed, never by `functions.php` or `bootstrap.php`.

## What is left?
- Loading by entry point (what only the panel, the API, the job or a switched-off module needs leaves the visitor's load) is a plan of its own. A call graph cannot find it: through `db()` nearly every function reaches 120 of the 123 MB.

Related: docs/memory/platform/install-memory-limit.md, docs/memory/core/functions-php-split-rules.md, docs/memory/core/lang-compiled-cache.md
