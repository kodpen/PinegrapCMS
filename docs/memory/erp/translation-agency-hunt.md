---
name: translation-agency-hunt
description: Bug hunt of a translation agency with freelancers (2026-12-25, #20461), from the quote for 8,430 words to the freelancers' bills and the month's figures: fixed, read clean, left
---

## Which story was walked?
- Three people in Lisbon (EUR, 23 % VAT) with freelance translators in Portugal, France, Türkiye and the United States sell words and hours: the request form with three files, contact and account, a quote by the word signed on its link, a part invoice, six jobs paid with one dollar transfer, a project with hours, the freelancers' bills in EUR, USD and TRY, the reports.

## What was fixed?
- A price of 0.085 a word was read as 85.00, on a line, as an account's own price and as an hourly rate: `erp-price-more-than-two-decimals.md`.
- A quote whose draft lost two of three lines read "This quote became invoice …" and nothing more, though it makes no second invoice: Edit Sales Quote now names how much more the quote comes to than its invoice (`erp_quote_left_unbilled()`), for a draft too.
- The Duration box of a task showed "1s 30d, 90, 1:30" in every language; s and d are the Turkish hour and minute. It is "1h 30m" outside Turkish, in the refusal too.
- Tests: `tests/erp_unit_price_decimals_test.php`, `tests/erp_quote_left_unbilled_test.php`.

## What read clean?
- The form: several targets, the date, the ticked box, the order number, a .docx, a .zip and a .pdf with accents and spaces in its name (stored as `Contrato_n_12_versao_final_copia_.pdf`); the contact it makes, and the account opened from it.
- The same sum on the quote, its page at 390 px, its PDF, the draft and the invoice; 8.43 x 79.30 and 2.75 hours; a quote without VAT; one in dollars with its euro total.
- A quote that ran out: Open again gives it a new date.
- One receipt of $3,925.35 closes six invoices, the amounts filled in oldest first.
- Bills of a supplier without a tax number, in dollars and in lira; payments; balances at zero; Profit and loss, VAT report, Aging and the ERP dashboard agree to the cent.

## How are the parts without a screen of their own kept?
- The client's order number stands in the quote's notes, goes to the invoice and its PDF, and to a copy of the quote as well: change it there.
- Tax withheld from a freelancer: two payments on the bill, one to the freelancer, one to the tax office; tried, the bill is Paid and the account at 0 (`december-walks-left-untried-hunt.md`).
- What a freelancer was paid in a year: the movements in the reconciliation letter from 1 January.

## What was left?
- The rest of a quote is a typed invoice; a quote makes one.
- Bills are paid one at a time. No profit by job: Profit and loss counts freelancers' bills as costs of the month, not of a client.
- Not walked: a guest's room, files handed to the client by a link, approvals. A repeat keeps its own price when the account's agreed price changes (`december-walks-left-untried-hunt.md`).

Related: docs/memory/erp/erp-quotes.md, docs/memory/workspace/hourly-consultant-hunt.md
