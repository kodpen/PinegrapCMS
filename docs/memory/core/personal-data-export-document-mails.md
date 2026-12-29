---
name: personal-data-export-document-mails
description: The personal data export's "E-mails sent with accounting documents" section (document_mails, #17733): found by the erasure's own finder, the columns read, whose addresses a row shows
module: privacy_export
---

## Which e-mails does the section hold?
- The rows of `erp_document_mails` the erasure counts under the same name: every e-mail of an invoice, a quote or a receipt's paper of the person's own account (`privacy-person-accounts.md`), and any other document's sent to one of their addresses.
- `pg_privacy_export_collect()` takes them from `pg_privacy_erase_scope()` and `_pg_privacy_erase_document_mail_rows()`; it has no rule of its own. A row the erasure would not change (erased already) is not listed.
- Before #17733 no section named them, while the erasure's dry run counted them.

## What does a row carry?
- Document type and id, how it was sent, status, address, subject, covering text, attachment names, both times. Not read: the staff member who sent it (`created_by`) and the mail server's error.
- On the person's own document every address; on another account's only the person's, by `pg_privacy_export_document_mail()` (pure): the other recipients are somebody else.

## Where does it stand?
- Key `document_mails`, after `erp_documents`; the PDF summary only counts it. The answer to an information request (`privacy-requests.md`) builds the same file.

## Why do the two screens' tables carry `pg-card-table-fit`?
- It takes off the 40rem a card table keeps under 768 px: two short columns fit a phone. Without it the Records column of Personal data erasure and export stood outside the card (#17732; `personal-data-screens.md`).

Related: docs/memory/core/personal-data-export.md, docs/memory/core/privacy-engine-hunt.md, docs/memory/api/ad-conversions-privacy.md
