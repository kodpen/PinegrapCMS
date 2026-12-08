---
name: bug-hunt-areas-volunteer-documents-events
description: Bug hunt of a volunteer's document upload and the volunteer events (2026-12-08): two faults fixed in volunteer_documents.php, what read clean in volunteer_events.php
module: volunteer_documents, volunteer_events
---

## What was read?
- `includes/fn/volunteer_documents.php` (kinds, size cap, first-bytes sniff, the typed input check with dates, the stored file name, the save, the "Upload a new one" form) and `includes/fn/volunteer_events.php` (event payloads, `pg_volunteer_shift_needed()`, the announcing helpers, the unfilled-shift announcement in `pg_volunteer_shift_call_send()`), with `tests/volunteer_documents_test.php` and `tests/volunteer_events_test.php`.

## What was fixed?
- A document kind set up with two spaces inside, or with a space left at the end by the Set-up's 60-character cut, was always refused with the unknown-kind answer: the posted kind was squeezed, the programme's kinds were not. Both are squeezed now and the programme's own kind (trimmed) is stored, which the fit rule matches. Broken UTF-8 no longer passes null to `trim()` (an error under the test runner on PHP 8.1+).
- The 20-document cap counted every document ever uploaded, and nothing removes one, so a volunteer renewing yearly was locked out for good. `pg_volunteer_doc_counted()` counts valid ones, those without a date and those expired less than a year ago (`core/volunteer-document-upload.md`).

## What read clean?
- The size cap against the server's limit, the extension and blocklist check, the sniff of PDF, JPEG, PNG and WebP, the date check (today on, at most 50 years ahead), the stored name, the clean-up when a write fails, the form's fields and limits.
- Every event payload (unix and DATETIME times, role names from the programme's roles, hours outside a shift with `shift_id` null), the read-back after the lock, and `needed` / `asked` of `shift.unfilled` on the first call only.

## What was left?
- No document can be removed by the volunteer or a coordinator; adding a Remove is a feature, not a hunt fix.
