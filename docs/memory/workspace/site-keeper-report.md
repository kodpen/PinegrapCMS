---
name: site-keeper-report
description: The Site keeper's report by e-mail (site_keeper_report.php): the mail at once and what it may say, once a day a matter, who gets it, in which language, quiet hours, the trial week
module: ops_alerts
---

## What is there?
- `ws_keeper_tell_now()` sends the mail at once: what it saw, what it did, what waits for a person. Its caller loads the Workspace's `bootstrap.php`, `site_keeper.php`, `site_keeper_plan.php` and this file: the keeper's own stops (`ws_keeper_stop_tell()`) and a run (`site-keeper-tell.md`). The summary and the mail of the trial week's last day are the step's second part (SK9b).
- It answers `sent` and `why`, a code: no_keeper, no_address, not_allowed, empty (no line the site knows), told, failed.

## What may a mail say?
- None of the assistant's words, with one exception, the public title of what the keeper published by itself (`site-keeper-report-made.md`): they could carry a customer's name or an order hidden in a text from outside, and no check finds a name reliably. They stand behind the link, after sign-in.
- A line is a code of `ws_keeper_report_codes()` (`payment_failed`, `order_late`, `stock_low`…) with a record's kind, number and a count; an order by its order number. An unknown code is left out and counted under "More is in the panel". `site_alert` names an operations alert by its label. A new thing to say is a new code there, fine enough to be worth a mail.
- The duty's name stands in it: an administrator wrote it.
- The foot says that a reply is no order. One link of its own, to the keeper's screen (`ws_keeper_report_url()`, `site_keeper.php`); a part may bring more (`link`, `links`); nothing acts from the mail.
- What it published: `site-keeper-report-made.md`.

## Who gets it?
- Only an address that stands in the keeper's row (`report.to`) and in the permission a person allowed (`permission.allowed.report_to`); `ws_keeper_report_to()` is the one reader, and leaves out who may not get it now (`site-keeper-readers.md`). No fall-back to the site's address, none added by itself. With none, `ws_keeper_report_problem()` has the sentence.
- The panel has one language for all its people (`core/reader-language.md`): a team member's address gets that one, any other the site's source language. One mail a language.
- `ws_keeper_report_save()` writes every, day and hour alone; the addresses and `channel_id` are the permission's to write.

## How is a matter told once a day?
- By the operations alerts' own rule: `pg_ops_alert_claim()`, cut out of `pg_ops_alert()`, in the alerts' state file under `site_keeper` and a mark of code and record. Each line of "What it saw" is claimed by itself, so a second order goes out without the first.
- Refused by the mail server: `pg_ops_alert_claim_back()` makes it due an hour later. So the mail asks `keep_refused` false, else each try would leave a copy in the queue. Taken for one language and refused for the other: told, and the refused one is kept with Retry.
- Where `data/temp` cannot be written a matter is told each time: told twice is better than never.

## What are the quiet hours?
- One row of `config_text`, `ws_site_keeper_quiet`, by the site's clock: 22:00 to 08:00 while nobody set them, `{"none":1}` where an administrator wants none.
- `ws_keeper_held_until($act, $now)`: until when `customer_mail` and `publish` wait, 0 for now. A report is never held.
- The range is `pg_quiet_hours_left()`'s, a person's quiet hours' rule: right over midnight and over a clock change.

## What of the trial week?
- The caller passes its end. While it runs the mail says that a change waits for a person; never "would have", as a person may have accepted it.

Tests: `tests/site_keeper_report_test.php`.
Related: docs/memory/workspace/site-keeper-row.md, docs/memory/platform/ops-alerts.md, docs/memory/core/mail-refused-kept.md
