---
name: erp-paper-receipt-api
description: "The paper of a receipt or payment over the Site API and MCP: erp.receipts.document and erp.receipts.email, who may call them, which movement answers 404 or 409, the dry run, what a send writes"
---

## Which calls give or send the paper?
- `GET /erp/receipts/{id}/document` (`erp.receipts.document`, scope `erp_cash:read`): the PDF, base64, as `ErpDocument`; the same paper Print and PDF give on the receipt's screen (`erp-receipt-paper.md`).
- `POST /erp/receipts/{id}/email` (`erp.receipts.email`, scope `erp_cash:write`): `to`, `subject`, `message`, each left out for the screen's own default; answers `receipt_id` and `to[]`. No till moves, so it carries no `moves_money`.
- Before, the API and MCP had the receipt's figures alone and no paper of it.

## Who may call them?
- The scopes are capped by the key's owner (`erp_owner_scopes()`): an owner without the ERP cash right holds neither, and both calls answer 403. A read-only accountant reads the paper and sends none, as on the screen. The send asks for the cash right once more.

## Which movement has no paper, and which is not sent?
- The row that sends a bounced cheque back: 404 with the screen's sentence, for both calls.
- A cancelled one: its paper is given and says so; the send answers 409 `receipt_not_sendable`.
- A bounced cheque's, a held deposit's and a payment's are given and sent.
- An address that is none, or an account without one: 422 at `to`.

## What does a dry run do?
- It makes every check, writes and sends nothing, and its `detail` names `receipt_id` and the addresses the paper would go to.

## What does a send write?
- The row in `erp_document_mails` (`doc_type` `receipt`), the log line of the screen and "ERP receipt … was e-mailed to … through the API.", which an erasure cleans (`erp-audit-erased-address-titles.md`). One Idempotency-Key sends once.
- Letters the PDF cannot draw are named in `warnings` of both answers, the dry run's too.

## Where is the code?
- `erp_api_receipt_paper()`, `erp_api_receipts_document()`, `erp_api_receipts_email()` in `includes/erp/api_resources.php`; they load `receipt_paper.php` themselves, no other call of the API does.

Tests: `tests/erp_api_receipt_paper_test.php`.

Related: docs/memory/erp/erp-api-seam.md, docs/memory/erp/erp-receipt-numbers.md
