---
name: problem-report-summary-hunt
description: Bug hunt of the problem report's summary, its folding, the last scrub, js_errors and the Problem report card (2026-12-19): what was fixed, what read clean, what was left
module: problem_report
---

## What was hunted?
- `includes/fn/problem_report.php`: sources, PHP and JavaScript signatures, the fold, host names, the leak check and scrub, slow screens, upgrade, alerts, integrity, environment, the card's rows and Download JSON; the card's place in `includes/settings/maintenance.php` and its fold line. The send part was hunted before (`problem-report-send-hunt.md`).

## What was fixed (PR #16941)?
- A token joined to a prefix by `_` (`ghp_…`, `sk_live_…`) and a hex run after `_` went into the report whole: the token rules began at a word boundary, which `_` is not. They now end at any character that is no letter or digit.
- A number after `_` (`upload_1712345678.tmp`, `cache_17234`) was kept, so one fault gave a signature for every temporary file. Now `N`.
- A path whose folder name held a space (`C:\Users\Ada Lovelace\…`, `/Users/Ada Lovelace/…`, `C:\Program Files\…`) was cut at the space, leaving the person's surname and the rest of the path in the report. Words after a space now belong to the path when another separator follows them.
- Slow panel screens kept 20 and the card said "20 screens" however many were slow. The section now has `more`, the card counts both, and the query has no LIMIT.

## What read clean?
- The period (UTC, 24 hours); PHP log stamps are written and read in the site's time zone (`init.php`), so the cut is right but for one hour at a DST change.
- PHP signature id (no line), `lines` and kinds, cap 50 and `more`; JavaScript cap, `more`, `reports`, re-folding of script, function and screen.
- Own host names, the host pattern, e-mail, IPv4/IPv6, query strings, quoted values, licence keys; the scrub over every string; environment fields; upgrade's MySQL number; alerts by catalogue code; integrity; the card's escaping and `data:` download (no endpoint, so no role or token to check).

## What was left?
- Nothing became an issue. A port after an address reads `<ip><ip>` (`[2001:db8::1]:443`): ugly, but it names nothing and still folds to one signature.

Related: docs/memory/platform/problem-report-summary.md, docs/memory/platform/problem-report-host-names.md, docs/memory/platform/problem-report-js-errors.md
