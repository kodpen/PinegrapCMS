---
name: site-keeper-tell
description: What a run of the Site keeper tells at once (site_keeper_tell.php): the closing answer's yes and its lines of codes, what the site adds itself, the wait for the second check, the mail of a failed run
---

## When does a run send the mail at once?
- Where its duty's permission says "By e-mail at once" (`report` `at_once`), and its closing answer says `tell` true. The tool `answer` has the fields `tell` and `saw` for such a duty alone (`ws_keeper_tell_tools()`); elsewhere what stands there is ignored. Architect (2026-12-28): fixed fields, never a sentence of the run.
- Read in `ws_ai_finish_answer()`, as the request handed to `ws_ai_deliver()` carries the state before the last call and so not the answer's fields.

## What may a line say?
- A code of `ws_keeper_report_codes()['saw']` with a record's kind, number and count. The keeper's own stops and failures (`ws_keeper_report_own()`) are the site's to say.
- A line about an order, a product, a form submission or a comment names one of that kind, or a number of them a tool gave; with neither it is taken out (`ws_keeper_line_bare()`). A line of a record the run did not open is taken out too (`ws_keeper_matter_read()`). A `site_alert` counts only where the site sent that alert within 7 days.
- "What it did" and "What waits for you" are read from the run's changes (`ws_keeper_tell_changes()`), never from its answer. What it applied by itself is left out: the site tells it (`site-keeper-changed-told.md`).

## How does the mail say what the site's watchers found?
- `pages_missing`, `backup_none`, `backup_old`, `sign_ins_refused`, `firewall_blocked` (`site_keeper_watched.php`): "Sign-ins that were refused, last 7 days: 120". Figure and period are kept from what `read_watch` gave this run (`keeper_told`'s `watched`), never the run's own; a watcher it did not read, or that found nothing, is not said. The last reading stands.
- What the firewall only would have blocked (its monitor mode) is no line. Symptom before: no code named these, so the mail said "More is in the panel".

## What if a yes has no line the site knows?
- The mail still goes, with the duty's name and "More is in the panel", once a day a duty. The words stand with the run's record, after sign-in.

## Why does a mail come later than the answer?
- While the second check reads the run's changes the lines wait in the job's config (`keeper_tells`) and go out when it ended (`ws_keeper_checked_told()`). Sent at once, the mail counted as waiting what was written a moment later.

## What of a failed run?
- `ws_keeper_failure_told()` from `ws_keeper_run_ended()`: once a day a duty and a kind of failure, in the sentences of `ws_assist_told_kind_said()`. The third in a row goes as the mail of the pause alone. A run the day's share, a pause or a faulty version cut is no failure and is not told here.

## What is left out?
- An application agent's run does not send `tell`: its answer comes through the queue's route.

## What was tried?
- Sandbox, stand-in provider, a Turkish and an English reader (confirmed 1, 2026-12-28): yes with lines, the same again, no, yes without a line, a duty of the summary, three failed runs, a change held by the check, the trial week.

Tests: `tests/site_keeper_tell_test.php`, `tests/site_keeper_watched_test.php`, `tests/site_keeper_report_test.php`, `tests/site_keeper_allowance_test.php`.
Related: docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-second.md
