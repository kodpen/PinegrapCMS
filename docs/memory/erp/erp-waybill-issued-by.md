---
name: erp-waybill-issued-by
description: Which company a delivery note (waybill) PDF names after the Organization details change: the one that issued it; the moment, the shared function with the invoice, what stays today's
---

## Which company does a delivery note print after the organization's details change?
- The one it was issued by: name, address, tax number, tax office and logo as they were when the note was saved (`erp_waybills.created_at`; a note is born issued and has no draft). Before (#18658) a cancelled note printed today's.
- It matters where the note is drawn again: a cancelled one, one with no kept PDF, `?html=1`. The kept PDF of a standing note is served as it is (`erp-document-archive.md`).
- A Date typed later or earlier than the day of saving does not move the moment: the kept PDF was drawn when the note was saved. An invoice differs, as Move to today makes it that day's document.

## Which function answers it?
- `erp_document_seller_kept($issued)` in `includes/erp/document.php`, for both documents: null when today's details hold. `erp_invoice_seller_kept()` only finds the invoice's moment and asks it. A new document printed with the company's details asks it too.
- The details come from `company_history` (`docs/memory/platform/company-renamed-hunt.md`): a change made before that existed is not known, so an older note prints today's.

## What stays today's?
- The web address and the e-mail address: they are contact details.
- The customer's name, tax details and address are the note's own copy, as is its delivery address (`erp-waybill-customer-kept.md`). Only a note from before that copy reads today's account.

Tests: `tests/erp_waybill_issued_by_test.php`. Related: docs/memory/erp/erp-internal-waybill.md, docs/memory/erp/erp-account-whole-address.md
