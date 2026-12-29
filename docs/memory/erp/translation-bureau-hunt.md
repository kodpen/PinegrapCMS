---
name: translation-bureau-hunt
description: Bug hunt of a translation bureau's two months, books in lira and quotes in euro, from the request form in three languages to the month's reports: walked, fixed, clean, left
---

## Which story does the hunt walk?
- A bureau in Türkiye (lira) with a site in three languages: a price request with two files, the contact, the task and the euro quote by word, page and hour; the acceptance by the mail's link, one language added afterwards, a part paid before the work; the invoice; two outside translators paid in other currencies, one with tax withheld; the finished files handed over; a firm billed once a month; a late payer who pays lira for a euro invoice; a job called off half done; the month's reports.
- The agency of 2026-12-25 kept its books in euro and sold in one language: docs/memory/erp/translation-agency-hunt.md.

## What was fixed (PR #22898)?
- A customer's statement read the movements the software words by itself in the bookkeeper's language ("PGF2026000000001 kur farkı" on a German PDF): `erp-movement-words-for-outsiders.md`.
- The Accounts (CSV) export showed the lira balance beside the account's Currency "EUR" under the heading "Balance": it is "Balance (base currency)" now, `erp-account-csv-import-export.md`.
- Tests: `tests/erp_movement_words_test.php`, `tests/erp_account_csv_roundtrip_test.php`.

## What read clean?
- The form in three languages with a Turkish long name and a large file; its confirmation in the page's language.
- The quote typed on its screen (12,437 x 0.085 less 5 %, pages, 3.25 hours, a minimum): the same sum on the preview, the record, the PDF, the guest page and the draft invoice made of it; the mail in German; signed at 390 px; changed and signed again after one language more.
- A deposit set against the invoice, the rest at another rate and the exchange difference; the bills in dollars and with tax withheld; a monthly invoice from a channel's hours; the reminder; half a job returned and paid back.
- Profit and loss, VAT report, Aging, the forecast, the late fee, My Invoices, the letters and the CSV files agree with the ledger.

## What was left?
- A receipt's own description is printed as typed, also the one an order writes by itself ("Order #1042"), in the site's language: `erp-movement-words-for-outsiders.md`.
- "Invoices (CSV)" leaves returns out and says how many: a rule, `erp-account-csv-import-export.md`.
- A lira payment for a euro invoice stays on the account and the invoice stays open: a rule, `erp-fx-square-home-account.md`.
- Read, not walked: the entry made a task by a flow. Not walked again: files handed over by a private folder or an approval link (docs/memory/platform/photographer-delivers-hunt.md).

Related: docs/memory/erp/translation-agency-hunt.md, docs/memory/erp/erp-quotes.md
