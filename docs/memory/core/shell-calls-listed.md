---
name: shell-calls-listed
description: Every place where the product starts another program is a row of tests/shell_calls_listed_test.php with what it is handed; a new exec(), proc_open() or five-argument mail() needs its row
---

## Where does the product start another program?
- `tests/shell_calls_listed_test.php` lists every `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `pcntl_exec`, backtick and `mail()` with a fifth argument under `pinegrap/`, by file, with their number and what they are handed. A call without its row, or a row without its call, fails the test.
- The product's own: the PDF view of a page (wkhtmltopdf), ffmpeg (an argument list, no shell), the aspell check, pdftotext in the search index. None is handed a visitor's words; the one file path goes through `escapeshellarg()`.
- Libraries stand in a list of their own (PHPMailer: sendmail and `mail()` with the sender).

## How is a new call added?
- With an argument list and no shell where PHP allows it (`pg_ffmpeg_run()`), otherwise with `escapeshellarg()` on every value; then its row, saying what it is handed.

## What does the test not see?
- A function called by a name in a variable or as a callback, and code a site's owner adds to their site.

Related: docs/memory/platform/ffmpeg-host.md, docs/memory/platform/disable-functions-rule.md
