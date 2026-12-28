---
name: erp-books-moved-in-january-hunt
description: "Bug hunt of a firm that moves its books to the ERP on 1 January from another program: opening balances, last year's open invoices, cheques, the first weeks' bank lines, letter, VAT, profit, aging"
---

## What does the hunt walk?
- Opening balances (home and foreign currency, credits), tills and bank accounts with money, open cheques and notes, stock on hand, last year's unpaid invoices, the accounts file read twice, then the first weeks of January, on a sandbox whose clock stood at 4 January.

## What did it fix (PR #22797)?
- The accounts file: two people of one name with different phones were one person. The second row was skipped as a repeat, or its phone and city went over the stored card ([[erp-account-csv-import-reading]]).
- Opening balances listed two accounts of one name alike; each row now carries the city or number of `erp_account_labels()`.
- An invoice, a receipt, a payment or a bank line dated on or before the account's opening balance was added to it without a word. The screens now warn, and "Record the N suggested lines" leaves such lines out ([[erp-start-mid-year-hunt]]).
- What is still owed of the opening balances was on neither the ERP Dashboard nor the API's dashboard and aging report, so an assistant asked "who owes me what" left it out; the aging note named the first day's amount after it was paid.
- A bank line "CINAR YAPI LTD STI" did not find "Çınar Yapı Ltd. Şti." ([[erp-bank-name-whole-words]]).

## What read clean?
- A Windows-1254 file with Turkish headings, TL and EUR; the same file a second time changes nothing; a wrong tax number is refused.
- Openings in TRY, EUR and a USD credit; tills with money, a EUR till, a credit card's debt; a cheque and a note taken, a cheque given.
- 4,200 EUR received against an opening booked at another rate closes it to 0; only the exchange difference is in January's profit. An opening balance is no income, no expense and in no VAT.
- The reconciliation letter as of 4 January adds up; December's VAT holds December's invoices only.

## What is left?
- An opening balance typed wrong can be corrected nowhere: it has no undo and cannot be entered again.
- Last year's unpaid sales invoice can be entered only under a new number of this program, so a receivable is aged from its true due date only that way; until then it stands in the opening, which has no due date. A purchase invoice keeps the supplier's number.
- The cash forecast counts no opening balance.

Tests: `tests/erp_books_moved_in_test.php`.
