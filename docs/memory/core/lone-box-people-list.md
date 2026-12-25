---
name: lone-box-people-list
description: Ticked, never subscribed (ticked_consents.php): the people who ticked a lone e-mail consent box on a designed form before it was read; who is listed, what a press writes, how long it stays
module: lone_box_people, lone_box_people_screen
---

## Why is there a list?
- Until 2026-12-25 a check box alone in its field on a designed form was taken for a group (`designer/custom-form-lone-box.md`): the tick stayed in the submission, the contact was never subscribed.
- Owner (2026-12-25): staff choose from a list; nobody is subscribed by itself. Nothing is written at the upgrade.

## Who is on it?
- `pg_lone_box_decide()`: one line an address, the newest tick; any later answer wins. A no with no known day (`contacts.opt_in` 0 without the unasked mark or a log line) wins too; a refusal logged before the tick does not.
- Left out and counted under the list: refused or unsubscribed, erased or refused at İYS since; answered later; on the bounce list; contact gone or with another address than the form gave; typed in by staff or filled in for somebody else.
- Not counted: subscribed people, those staff dealt with, and a submission that is gone (nothing is left to count).
- Fields: check box, bound to `opt_in`, `multiple` 1 (a classic lone box was never lost), at most one option. Several stored values in one submission are a group's.
- E-mail only: the "SMS Opt-In" binding of a form field was never stored (`sms-consent-custom-form.md`), so there is no SMS tick to list.

## Who sees it?
- `pg_submitted_form_list_access()` for the form and the contact's groups for the person. What a viewer may not open is neither listed nor counted.
- Submitted Forms draws the entry while somebody is on the list (`pg_lone_box_waiting()`): one read of the form fields on a site without such a box, else short steps of 5,000 answers a visit, kept in the session for ten minutes.

## What does a press write?
- Subscribe: `consent_log` granted, source `form:<number>`, `created_at` the day of the tick, the submission's IP; then every contact of the address. `pg_consent_log_submission()` reads the number.
- A form with its own double opt-in and a group: that form's link (`pg_fs_hold_submission()`, `$by_staff`: the pending line names no IP or browser, they would be the staff member's). No site-wide confirmation exists. The forms table keeps no language: the mail goes in the person's (`pg_outside_mail_language()`).
- "Not these" subscribes nobody; the view "Set aside by staff" puts them back.
- Each press: one `audit_log` line a person, type `ticked_consent`, `entity_id` the submission: `subscribe`, `ask_by_mail`, `set_aside`, `put_back`. Who and today are the line's own; it holds no address.

## How long does the trail's line stay?
- Architect (2026-12-25): it is half of the proof. `pg_audit_retention_delete_query()` keeps it, however old, while its submission or its consent line stands. The person's erasure deletes it (`pg_lone_box_forget()`); the consent line is anonymised as any other.
- The person's data export says both days ("Ticked on …, recorded on …"), not who recorded it.

## What does İYS get?
- The daily push takes the line with its true day; İYS turns down consents older than three business days. The screen says so before the press where İYS is on, and the Site Log names each submission turned down. The person is subscribed here all the same.

## What was left?
- With the list empty Submitted Forms has no entry, so "Set aside by staff" is reached by the screen's address alone.

Tests: `tests/lone_box_people_test.php`; the SQL was run on a sandbox (MariaDB).

Related: docs/memory/designer/custom-form-lone-box.md, docs/memory/core/form-double-opt-in.md, docs/memory/core/privacy-log-retention.md, docs/memory/api/api-customer-consents.md
