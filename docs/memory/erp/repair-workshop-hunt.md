---
name: repair-workshop-hunt
description: Bug hunt (2026-12-23, PR #19116) of a repair workshop, from the request to the repair under guarantee; two search faults fixed (Accounts, Invoices), what read clean, what was left
---

## Which way was walked?
- A form with photos, a support request or a task, an ERP quote, its invoice, a part payment, parts out of stock, the hand-over, the same machine back four months later free of charge, the month's profit.
- Played on a sandbox: the quote with a serial number in its note, its invoice, the receipt, the stock moves, a guarantee invoice of 0, Profit and loss. Read in the code only: the form's request, the guest link, the e-mail list's search, the stock history.

## What was fixed?
- ERP > Accounts did not find an account by its phone number or e-mail address (`erp-paged-account-list.md`).
- ERP > Invoices searched the 500 printed rows in the browser: an older repair, or a serial number in a note or a line, was never found. The search asks the database now (`erp-invoice-register-cap.md`).
- ERP > Quotes and the Workspace's `#` list found a quote by its number and the account's name only (#19216), and `#` found no account or cart quote by phone (#19124); fixed in #19770 (`erp-quote-search.md`).

## What read clean?
- A quote's note goes to its invoice with the quote's number under it; the machine's serial number is on both.
- A guarantee invoice of 0 takes the part out of stock at its cost, so the month's profit carries it; it is in no overdue, aging or receivable figure, as those ask for money still owed.
- Incoming e-mail's search reads each mail's text, so a request is found by a serial number or phone number written in the form.
- Submitted Forms searches every answer and offers the older dates when the month is empty; the stock history searches its notes.

## What was left?
- A guarantee invoice of 0 stays "Issued" and the API's `open` filter lists it: nothing is owed, only the word is odd.
- A part taken off by hand on the product screen, with no invoice, is no cost in Profit and loss; a free invoice is the way that counts it.

Tests: `tests/erp_account_list_test.php`, `tests/erp_invoice_search_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-quotes-hunt.md, docs/memory/workspace/support-forms-hunt.md, docs/memory/erp/lead-to-sale-hunt.md
