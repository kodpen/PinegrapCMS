---
name: bug-hunt-areas-privacy-export
description: Bug hunt of 2026-12-05 in the personal data export (privacy_export.php, privacy_download.php, includes/fn/privacy_export.php): three faults fixed, what read clean
module: privacy_export
---

## What was read?
- `privacy_export.php`, `privacy_download.php`, `includes/fn/privacy_export.php` and `tests/privacy_export_test.php`, against the erasure's table list in `includes/fn/privacy.php`. Start file: `core/personal-data-export.md`.

## What did the hunt fix?
- An export found by a Fediverse account alone wrote an audit line with no label and no person, and a PDF summary that named nobody. Now the account is the label when there is no address or id, `actors` is in the line's after side, and the summary has a "Fediverse account" line.
- The erasure deletes a person's WhatsApp messages, but the export had no section for them. Now `whatsapp` and `whatsapp_received`, without the sent payload (`core/personal-data-export-messages.md`).
- Text messages were found by the address book's and the shipments' numbers too, so a gift recipient's shipping texts went into the buyer's file. Now only the person's own numbers, as the erasure takes them.

## What read clean?
- Who the person is taken to be: one step of ties, the role rule over the accounts holding the person's addresses (`core/personal-data-export-role.md`).
- Masking: every `SELECT *` table's columns checked against `pg_audit_secret_key()`; passwords, two-step secrets, remember-me hashes, card numbers, claim and manage tokens, push keys and the signature's stamp token are masked or dropped; gift card codes keep their last four.
- The JSON and PDF downloads (headers, file name, the PDF falling back to a notice), the preview writing no audit line, the signed link of `privacy_download.php` (410 for every wrong case, audit line per download).

## Which issues were opened?
- None.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/personal-data-export.md
