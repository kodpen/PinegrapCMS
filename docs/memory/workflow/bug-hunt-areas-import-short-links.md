---
name: bug-hunt-areas-import-short-links
description: The bug hunt of Import Short Links (2026-12-06, #14143): the CSV import screen and pg_short_link_import(), the three faults fixed, what was read clean and left open
---

## Which area was hunted?
- Import Short Links (`import_short_links.php`) and `pg_short_link_import()` in `includes/fn/short_link_redirects.php` with the CSV reader and the checks it calls; the list's CSV export as the file read back. Earlier: `bug-hunt-areas-short-links.md` (#12919). Line rules: `platform/short-link-csv.md`.

## What did it fix?
- A quote left open (or a quoted cell closing on a backslash) took the lines after it into its cell: they were neither saved nor reported, and line numbers after a cell spanning two lines were off. Each line of the file is now read on its own.
- Two lines with one name (`/urun.php?id=1`, `/urun.php?id=2`) saved the second over the first with Replace; without it the second was counted as skipped. Now a line error naming the earlier line (`pg_short_link_import_line()`).
- With Replace, a link given the address and code it had was written again (new Last Modified) and counted as changed, so an exported list imported back reported every link as changed. It is skipped.
- Tests: `tests/short_link_import_test.php`.

## What was read clean?
- Rights (manager, as Create and Edit Short Link), the CSRF token before any work, the size and line limits.
- Each line asks the screen's checks: name rule, `check_name_availability()` (pages, files, folders, router-reserved names, language directories, binned links), `pg_short_link_url_problem()` (javascript: and other schemes, `//host`, backslash, spaces, length), codes 301/302/0, loop and self checks against the links and the earlier lines; a page, product or file link is never replaced.
- BOM, UTF-16, Windows-1254, CRLF and CR line ends, quoted commas and doubled quotes, `;` and tab separators, the heading line, the formula guard round trip; result lines are escaped with `h()`. A failed query stops the page (`output_error()`), never counted.

## What was left open?
- A name a binned short link holds reads "already in use" on a line, where Create says to restore it in the File Manager.
- A first line whose second cell holds no `/` (a relative `yeni-sayfa`) is taken as a heading and skipped without a word; the rule is the documented one.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/short-link-csv.md
