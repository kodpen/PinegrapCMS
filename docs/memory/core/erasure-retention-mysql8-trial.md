---
name: erasure-retention-mysql8-trial
description: Trial of erasure, data export, nightly retention, the contacts rule and marketing answers after a key reset on MySQL 8.0 and MariaDB 10.11: what stood, speeds, how to seed, what is left
module: privacy, privacy_retention
---

## What was run, and on what?
- 2026.11.0 of 2026-12-26 on MySQL 8.0.46 (strict mode as shipped) and MariaDB 10.11.14, PHP 8.6, site time America/Chicago on a UTC server. Two invented people, their rows made through the panel, forms, imports, API and jobs.
- Exceptions: Fediverse followers were written by the product's own statement (a sandbox reaches no actor) and the retention rows by SQL, one second around each limit. The database was compared row by row before and after each step.

## What stood in the erasure?
- Site log, product audit, import reports, webhook and flow queues, ERP audit log and bank lines, comments, Fediverse followers and reactions, the import files, kept forms, SMS: on the screen, the listed rows gone or changed; no row of the other person changed. 0.3 to 0.4 s.
- The counts of screen, result and audit line agree, but for the import previews (#21563).
- Request ended after 90 and 170 ms (MySQL) or 200 ms (MariaDB): everything is undone and the next erasure runs whole. Later cuts (230 to 335 ms, MySQL): Privacy centre offers the unfinished erasure and it can be ended.

## What stood in the export?
- JSON and PDF: every section it has held the person's rows where there were any, none of the other person. What it leaves out by decision is in `personal-data-export.md`.

## What stood in the retention?
- Visitors 90 days and their address 75, audit trail, consent history, API log, cancelled bookings and the six rules: one second before the limit goes, on the limit stays, in site time. A second run in a row takes nothing more, one a day later exactly the next rows.
- A page's own period (kept for good, five years) beats the general one. An order with an open refund stays.
- The contacts rule leaves whoever has a recent order (by link or address), sign-in, form answer or refusal, a booking ahead, a gift balance, an open request or a staff account. Dry run and audit line said the same numbers.
- It deletes a contact with an ERP account; the account and its papers stay whole, as the screen says. Refusals in the consent log stay.

## How fast is it?
- 100,000 rows each: audit trail and consent lines gone in one run of the job, visitors in one run too (99,908 in under 8 s).
- Contacts: 86 to 89 a run of 5 s, about 57 ms each, with those tables filled. That is some 6,000 a night at a run each five minutes; more takes several nights.

## What stood after Reset Encryption Key?
- Up to three resets through the panel. A refusal under an older key: found by the erasure, kept by the contacts rule also when only the mark ties it to the person, and held against a yes in an import for a deleted and for an erased contact.
- A campaign leaves them out when it is made, and one who refuses between making and sending when it is sent.

## Do the two servers differ?
- No: same erasure screen, same tables and row counts changed by erasure and retention.

## What misled the trial?
- `visitors` rows go by id up to the last id before the limit (`pg_visitor_last_id_before()`), so samples written out of time order stay behind. Seed the oldest first.
- Under a frozen clock no time budget ends; slices are seen only with a running one (`faketime '@…'`).

## What is not told here?
- Faults of personal data, if any: `workflow/access-findings-off-github.md`. "Stood" speaks of the sample rows named.

## What was not tried?
- Volunteer and marketplace order rules, an SMS campaign after a key reset, MyISAM or partitioned `visitors`, a cut in the retention run, 100,000 contacts, a real mail or SMS provider.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-retention-rules.md, docs/memory/core/privacy-log-retention.md, docs/memory/core/person-marks-outlive-key-reset.md, docs/memory/core/privacy-erasure-can-be-finished.md
