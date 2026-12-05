---
name: bug-hunt-areas-site-problem-report
description: Bug hunt of the site problem report summary (SR1) and the panel JavaScript error collector (SR4), 2026-12-05: six folding faults fixed, what read clean
module: problem_report, js_errors
---

## Which area did the hunt read?
- The problem report summary (`includes/fn/problem_report.php`, the Problem report row under Site Settings › Updates and maintenance, Download JSON) and the panel JavaScript errors (`js_error_report.php`, `includes/fn/js_errors.php`, the listeners in `assets/js/backend.src.js`, the Panel JavaScript Errors card on Site Log). PR #13456.

## What did it fix?
- A query string with no scheme (`/shop/cart.php?email=…`, `view_log.php?search=…`) stayed in a folded message: both folds now turn it into `?<query>`, and `pg_problem_report_leaks()` reports `query`, so the scrub catches one any source leaves.
- A token of letters and digits (16 or more, both kinds), a JWT's parts and a licence key (`KKKK-KKKK-KKKK-KKKK`, or the 16 characters as saved) stayed: now `X` and `<key>`. The JavaScript fold also folds hexadecimal runs of 12 or more, as the PHP one did.
- A Unix path with a non-ASCII folder (`/home/kullanıcı/…`) was cut at the first such letter, leaving the rest: the path rule and the leak check now take bytes 0x80-0xFF.
- An e-mail address with Turkish letters (`ayşe.yılmaz@…`, `ali@çiçek.com`) stayed whole or in part: the PHP fold and leak check take bytes 0x80-0xFF.
- The failed upgrade step's `mysql_error` took any four-digit number, so a step file's line (`step.php:1234`) or a year read as a MySQL error: now only the number a `: ` follows.
- A static call of hexadecimal letters (`Feed::add()`) was folded as an IPv6 address: an IPv6 match must now hold a digit, in both folds.

## What read clean?
- The collector: POST only, 4 KB read limit, cross-site refused, staff session and the session's token required, ten a session counted server-side, bare statuses; the file capped at 200 signatures and 30 days under a lock.
- Site Log's card escapes message, script, function and screen; Clear is administrators only behind the form token.
- The card: JSON shown through `h()`, the download a `data:` link of the same JSON; the environment, screens, jobs, alerts and integrity sections pass only whitelisted shapes.

## What is left?
- A server path with a space in a folder name keeps the part after the space; no rule tells it from the words that follow.
