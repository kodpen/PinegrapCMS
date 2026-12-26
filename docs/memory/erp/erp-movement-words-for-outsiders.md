---
name: erp-movement-words-for-outsiders
description: The words a customer or a supplier reads for a cancelled receipt or payment and a cheque's step come from the movement's document; the reason staff typed stays in the books
---

## What does a paper a customer or a supplier reads say of a cancelled movement?
- A paper a customer reads names a cancelled movement by its document; the reason staff typed stays in the books: "Cancellation of receipt PGFR2026000000012 dated …" ("#12" for one without a number), "Cancellation of payment … dated …", "Cheque A-1 bounced", "Cheque A-1 passed on".
- The words are made when the paper is, in its own language (`erp-document-language.md`), so an old movement reads the same way. Nothing is stored for it.
- A document that cannot be read any more: "Cancellation of a receipt", "Cancellation of a payment", "Cancellation of an earlier movement".
- A receipt's own description is written for its reader and stays, also one the bank statement or an order gave it.

## Which function makes the words?
- `includes/erp/movement_words.php`: `erp_outsider_statement_rows($rows)` for a whole statement; `erp_outsider_movement_facts()` reads the documents once and `erp_outsider_movement_text($row, $facts)` words one row. A new paper, page or mail to an outsider that lists movements calls it.
- A 'cancel' row's `doc_id` is a receipt's id for a receipt and an invoice's id for an invoice, a return or a gift card. The till's own reversal tells them apart: same account, opposite side, and the same stored text in both halves.

## Which papers use it?
- The reconciliation letter: preview, PDF, the mail's attachment, a template of the shop's own (`{{movements}}`), and the statement on My Invoices. All read `erp_reconciliation_data()`.
- The Statement printed with Ctrl+P on Edit Account (`erp-statement-on-paper.md`): the screen shows the stored description, the sheet these words (`erp_statement_print_words()`, classes `erp-paper-off` and `erp-paper-words`).
- The paper of a receipt or payment (`erp-receipt-paper.md`).

## Which places keep the stored description?
- The staff's: Edit Account on the screen, the account drawer, the receipt's, cheque's and till's screens, the Cash Book on paper, the API and webhooks, the accountant's files.
- A printed or mailed order names its payments by their method, an invoice, a reminder and a text message print no movement's description.

## What do the fields say?
- "Reason for the cancellation" (receipt, payment) and "Reason" (bounced cheque): the reason is for the books and is not shown to the customer or supplier. "Description" of Record a Receipt / Record a Payment: the customer or supplier reads it.

## Which reversals does the software write by itself?
- A return, a cancelled invoice, a gift card, a remainder, an exchange difference, a cash rounding and a taken-back automatic receipt carry the document's number and no typed text; they are left as they are.

Test: `tests/erp_movement_words_test.php`.

Related: docs/memory/erp/erp-reconciliation-letter.md, docs/memory/erp/erp-cheque-receipts.md
