---
name: erp-receipt-paper
description: "The paper of a receipt or payment (Print, E-mail, PDF on its screen): what it says and never says, the day its open amounts are told of, who may print and mail it, what is left"
---

## What is the paper of a receipt? (#21478)
- Architect (2026-12-25): every ERP receipt, not only an advance, gets a paper that can be printed and mailed: number, date, payer, amount, way of paying, what it was set against and what stays open. It is drawn by the machinery of the other ERP documents; the invoice PDF kept at issue stays as it is.
- "RECEIPT" for money received, "PAYMENT VOUCHER" for money given, a refund too. Drawn from the books at every opening and never kept: after a change of the allocations the next one shows the new state, and it says as of which day.

## What does it say?
- The company of the movement's own day (`erp_document_seller_kept()`), the account's name as the movement keeps it with its address of today, the amount with rate and home value in another currency, cash rounding.
- The documents it was set against (`erp_txn_settlements()`, the one reader) with "Left to pay on it" (`erp_invoice_open_amount()`) for each, never added up; a supplier's invoice also by the supplier's own number. Then "Not set against any document" (`erp_txn_unallocated()`).
- A cheque or note: number, bank and due date as the way of paying.
- No number (from before the numbers): its day stands for it, in the file name and the mail's subject too.
- A held deposit (`erp-held-deposit.md`): "Held as a deposit, to be given back" in place of "Not set against any document", and what went back. The movement that gives one back names it.
- Cancelled: keeps its number, "CANCELLED" and the day. A bounced cheque: "The cheque was returned unpaid on …". Neither says anything of documents or open amounts.

## What does it never say?
- The till, who wrote it, the cheque's drawer and notes, a reason staff typed: the description goes through `erp_outsider_statement_rows()` (`erp-movement-words-for-outsiders.md`).
- Of an erased person: the description and the cheque's details are left out with the name, tax number and address. The mail rows and the audit lines lose the address (`doc_type` `receipt`).

## Which movement has no paper?
- The row that sends a bounced cheque back: it pays nobody (`erp_receipt_paper_refusal()`). The paper of the movement it undoes says that the cheque came back.

## Who may print and mail it?
- Whoever opens the receipt's screen (`validate_erp_access($user, 'cash')`) prints it; mailing asks for the same without the accountant's read-only right, as for an invoice.
- It goes to the account's main address first (`erp-papers-recipient.md`), in the account's Document language (`erp-document-language.md`), an order's receipt too. A cancelled one is not mailed, like every other ERP document; a bounced cheque's is.
- Nothing is sent by itself. Rows in `erp_document_mails` with `doc_type` `receipt`, for payments too.

## How is it printed from right to left?
- The PDF is mirrored as the others are. "Print" opens the browser's print: `erp_document_mirrored_page()` turns the page and the sides its stylesheet names, for every ERP document printed so. Before, those came out from left to right.

## Where is the code, and what is left?
- `includes/erp/receipt_paper.php` (figures, HTML, mail), `receipt_paper_screen.php` (toolbar, card), `templates/receipt.html`, `get_erp_receipt_pdf.php`. Not in `bootstrap.php`: each caller requires it.
- Over the API and MCP: `erp-paper-receipt-api.md`. Left: there is no template of the shop's own for it.

Tests: `tests/erp_receipt_paper_test.php`.

Related: docs/memory/erp/erp-receipt-numbers.md, docs/memory/erp/erp-settlement-change-day.md, docs/memory/erp/erp-invoice-mail.md
