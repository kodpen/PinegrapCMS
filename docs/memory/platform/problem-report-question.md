---
name: problem-report-question
description: The problem report's question under Update Channel (SR3b): switch and Send it as opening on Anonymous, the consent words, where else it is asked, the Privacy centre row
module: problem_report_send
---

## Where is the question asked?
- Site Settings › Updates and maintenance › Update Channel, under the licence line, as a group "Problem report" (`pg_problem_report_question_html()` in `includes/fn/problem_report_send.php`): the switch "Send a problem report to Kodpen", then "Send it as" Anonymous / With domain, then the consent words.
- Every site, stable or beta (owner 2026-12-04, `workflow/decisions-made-product-155.md`). Not drawn in hosted or demo mode, nor before `config_text` exists.
- A new site is asked the same group once more, on the installer's Summary step, ticked (`problem-report-at-install.md`). In the panel this is the only place of the choice: the Problem report card shows how it is sent and links here (`#settings/maintenance/pgset-channel`), so the two never disagree.

## What does it open on, and what does it save?
- `pg_problem_report_question_open($mode)`: the switch on for 1 and 2; Send it as opens on Anonymous unless the choice is With domain (owner 2026-12-04, "Anonim seçili gelsin").
- `pg_problem_report_question_mode($on, $identity)`: off while the switch is not ticked, 2 for With domain, 1 otherwise. It writes the same `config_text` `problem_report` SR3a reads (`problem-report-send.md`).
- The hidden `problem_report_question` tells `maintenance.save.php` the question was drawn: an unticked switch posts nothing, so without it a save could not tell Off from "not asked".

## What do the consent words say?
- "Kodpen keeps each report for 90 days and stores no IP address with it. Switching the report off stops the sending; reports already sent are not erased and are deleted when their 90 days end." Owner (2026-12-13, `workflow/decisions-made-product-221.md`).
- The switch's help: once a day, the last day's errors counted, no address, name, path or value. Send it as's help: Anonymous is a random installation id, no domain, no licence key; With domain adds the Hostname; a new id when it changes.

## How is it in the Privacy centre?
- While the report is on, Transfers to outside services lists "Pinegrap problem report" (`pg_problem_report_transfer()`, added by `pg_privacy_transfers_live()`): TR, "No personal data", and a note: sent to Kodpen once a day, anonymous or with the Hostname, kept 90 days, no IP address stored. The API's privacy inventory carries it as a transfer with `personal` false.
- Not a Connections registry row: Kodpen's API is already the `pinegrap` row, and a service is counted once (`api/connections-registry.md`).

## How is it tested?
- `tests/problem_report_send_test.php` (opens, saves, markup, the transfer), `tests/privacy_centre_test.php` (a listed row without personal data).

Related: docs/memory/platform/problem-report-send.md, docs/memory/platform/problem-report-summary.md, docs/memory/core/privacy-inventory.md, docs/memory/platform/problem-report.md
