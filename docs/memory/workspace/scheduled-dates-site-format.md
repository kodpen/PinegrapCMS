---
name: scheduled-dates-site-format
description: Scheduled actions' dates and times follow the site's format (rule text, next run, {{date}}, digest, summary, certificate check); a chain's kept line names the date (#17815)
---

## Which texts of `scheduled.php` follow the site's format?
- All of them, through `pg_short_time_text()` (`ui/short-dates-site-order.md`): the rule's sentence (`ws_scheduled_rule_text()`: "Every day at 4:05 PM, from 12/24/2026"), its hours (`ws_scheduled_clock_text()`), the next and last run (`ws_scheduled_moment()`), the task digest's Due and "Sent by", the summary's heading, subject and text, the certificate check.
- Symptom: a month-first, 12-hour site read "On 24.12.2026 at 16:05".
- No pattern stays fixed: no text of this file is told to a model, read back by code, or a pattern a person chose. The rule itself keeps `Y-m-d` and `H:i`.

## And `{{date}}` and `{{time}}` in a text?
- Filled in the site's format (`ws_scheduled_fill()`): they stand in messages, e-mails, SMS, notices, tasks, approvals and a webhook's `text`, all read by people. A program reads a webhook's `at` (ISO 8601).
- In a value box they stay `Y-m-d` and `H:i` (`ws_flow_derived_words()`): there they are worked with.

## May a kept line say Today or Tomorrow?
- No. "… starts at …" of a chain with a delay is stored in the run (`ws_scheduled_start_text()`): it names the date and the time. It was the only kept line of this file that used `ws_scheduled_moment()`, which is for a text drawn when it is read (next, last, history, preview). Runs written before keep their sentence.

Test: `tests/workspace_dates_site_format_test.php`.
