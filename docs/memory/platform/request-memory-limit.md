---
name: request-memory-limit
description: What an ordinary request takes under the default memory_limit of 128 MB without OPcache, the one function that raises it, the words read from an index, the tests that warn early
module: memory_limit, lang_files
---

## Why did requests end with "Allowed memory size of 134217728 bytes exhausted"?
- Without OPcache every PHP file a request includes stays in its memory as compiled code: `functions.php` 73 MB on PHP 8.3 (453 modules), the Workspace's `bootstrap.php` 45 more, the Site API's 4 more and the called route's files. A translated language was a map of 19.5 MB on top.
- Symptom: blank page or empty `api.php` answer with status 500; the PHP error log names `lang.php`, `functions.php` or `bootstrap.php` (PR #20025).

## What keeps a request small now?
- `init.php` calls `pg_memory_limit_raise()` before `functions.php`, on every request: to 256M when the limit is lower, never lower, "no limit" left alone. So do `install/index.php`, `router.php` (its database error page) and `get_file.php`, which come without it.
- On every request, not only the heavy ones: a PHP worker keeps a heavy request's memory for the next one, which then failed under 128M (5 of 232 requests on PHP 8.3). Never move it back to the heavy places.
- `lang()` reads a word from the language's index: `core/lang-compiled-cache.md`.
- A screen outside the Workspace loads a part of it for one question: `workspace/workspace-parts.md`.
- Older `ini_set()` lines of it call it when touched.

## What does a request take?
- PHP 7.1.33, no OPcache, Turkish, peak MB, before and after PR #20025:

| Request | Before | After |
|---|---|---|
| Dashboard | 161 | 92 |
| Folder list | 157 | 84 |
| A user's screen | 226 | 152 |
| Dashboard cards, settings search | 175 to 181 | 156 to 162 |
| Workspace polling | 136 to 155 | 136 |
| A product, an offer | 167 to 171 | 150 to 152 |
| Orders, products, contacts | 103 to 109 | 86 to 90 |
| A visitor's page | 103 | 84 |

- PHP 8.3: a Site API or MCP call 172 → 154, now 130, most jobs 98 → 79, the idle general job 153 → 107.

## What does the host's owner read?
- System Status, "PHP Memory" (grey; yellow when the raise is refused), and the installer's server checks: `pg_memory_limit_advice()`: OPcache on (recommended), or `memory_limit` 256M. A command-line run says nothing (other settings).
- Staff whose request runs out read one sentence (`pg_memory_limit_answer()`, JSON from `api.php`), called by `pg_error_shutdown()`, which first frees 512 KB kept for it. A PHP 7.1 build ran no shutdown function after a memory error: there the page stays blank.

## Which test warns early?
- `tests/request_memory_limit_test.php`: the bare load of a visitor's page (76 MB), the same with every widget file (86) and a panel screen (81), under 128M, the general job with nothing due (82, `workspace/workspace-part-job.md`; a tick with work loads the Workspace, under the raise) and a Site API call (136; `workspace/workspace-files-apart.md`).
- It judges by `memory_get_peak_usage(false)`, the same in every run; `(true)`, printed beside it, moves by 2 MB for a few lines. A ceiling is the higher of PHP 7.1's and the newest PHP's figure plus 2 (`tools/load_peaks.php`; `measure_load.php` ends with the same figures).
- Measure under `/home/runner/work/PinegrapCMS/PinegrapCMS`, CI's path (a shorter one reads 1 to 2 less), with a writable `data/temp` (no word index: 20 more).
- A file one screen, driver or job needs is loaded there, never by `functions.php` or `bootstrap.php`; `test_request_memory_limit_files_loaded_where_used` lists such files (`form_account_mails.php`, #20628).
- `php tools/measure_load.php [functions|workspace|api]` prints one line a file with its megabytes.

## What is left?
- Modules a visitor's page never asks for leave `functions.php` one by one: `core/functions-manifest-load.md`. A call graph cannot find them: through `db()` nearly every function reaches 120 of the 123 MB.

Related: docs/memory/platform/install-memory-limit.md, docs/memory/core/functions-php-split-rules.md, docs/memory/core/lang-compiled-cache.md
