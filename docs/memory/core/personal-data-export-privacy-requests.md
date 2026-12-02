---
name: personal-data-export-privacy-requests
description: The personal data export's "Privacy requests" section (PR #PCNUM): how the person's own requests are found, the columns read, no unproven row, a person with only a request is found
module: privacy_export
---

## What does the section hold?
- Key `privacy_requests`, label "Privacy requests", the last of `pg_privacy_export_sections()` (the file's format, pinned by `tests/privacy_export_test.php`). Read when `privacy_requests.received_at` exists.
- Query: `pg_privacy_export_requests_sql()` (pure) in `includes/fn/privacy_export.php`, oldest `received_at` first.
- Columns: id, kind, source, status, result, name, email, contact_id, user_id, message (the person's text), answer, received_at, due_at, closed_at.
- Not read: staff's own columns, `assigned_user_id`, `created_by`, `verified_at`, `reminded`.

## Whose requests are they?
- Found as the erase entry finds them (`pg_privacy_erase_tables()` `privacy_requests`): the person's addresses, contact ids and user ids, OR.
- An unproven row (`status = 'unproven'` or `received_at` 0) is never read: its address was never confirmed, so it may come from someone else in the person's name (`privacy-requests.md`).

## What does it change?
- A person whose only record is a request is found: Personal data export lists the section instead of "The site keeps nothing for this person".
- An information request's gather (`pg_privacy_request_gather()`) counts the section like any other, so the prepared answer lists "Privacy requests: N" and no longer says no data is kept. The request being answered counts itself.
- The PDF summary has a table of the requests: kind, received on, status, result in words (`pg_privacy_request_labels()`); text and answer are in the JSON file.

## Why?
- Contacts › Privacy centre was run in a browser (2026-12-02): `privacy_requests` held a person's name, address and text while the export said it kept nothing; the erase list had the table, the export did not.

Related: [[personal-data-export]], [[privacy-requests]], [[personal-data-erasure]]
