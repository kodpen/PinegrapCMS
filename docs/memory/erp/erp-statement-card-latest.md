---
name: erp-statement-card-latest
description: An account's card (edit_erp_account.php) opens with its latest 200 movements and the balance carried forward; Show older, Show all, why the printed sheet stays whole, seconds before and after
---

## What does the card show of a long statement?
- An account of up to 200 movements (`ERP_STATEMENT_CARD_ROWS`) shows them all, the page as it was. One with more shows its latest 200 under the line "Balance carried forward" (#21492): 30,000 movements took 16 seconds to open.
- "Show older" shows five times as many (1,000, 5,000, …), "Show all (n)" the whole. Both are links to the card with `movements=`; `assets/js/erp_account_statement.js` reads that page and puts its statement in place, so what is typed in the form stays.
- Module: `includes/erp/statement_card.php`, loaded by the card, not by `bootstrap.php`.

## Is a row's balance the same as in the whole statement?
- To the cent. `erp_statement_card()` finds the day of the 200th latest movement and asks `erp_account_statement()` and `erp_held_deposit_statement()` from that day, which begin with the opening figure; only then are the day's surplus rows cut, so a day of many movements is not shown whole and the carried balance is the one before the first row.
- The closing balance is the whole account's. The Balance card (balance, credit limit, deposits, late fee, exchange difference) never read the statement.
- With deposits held, 200 counts the rows before "Total owed, without the deposits". The deposits of the period stand after it and the older ones are the line "Deposits held before this period".

## What stays whole?
- The printed sheet (Ctrl+P on the card): `beforeprint` reads the rest with a request the browser waits for (1.2 s for 30,000), as the sheet is made when the event returns. The PDF, the mails, the reconciliation letter and the API do not use this module.
- If that request fails, the sheet says "Balance carried forward" and the days it covers.

## What did it cost before and after?
- 30,000 movements, sandbox, 1440 px: 13.7 MB, now 0.32 MB; elements 196,670, now 2,978; usable after 16 s, now 0.8 s. The server's answer: MariaDB 10.11 0.96 s, now 0.35 to 0.49 s; MySQL 8.0 1.01 s, now 0.48 to 0.63 s. `idx_statement` serves the day's search; no index is missing.

Tests: `tests/erp_statement_card_test.php`; the balances in a database: `tests/erp_held_deposit_test.php`.

Related: docs/memory/erp/erp-statement-on-paper.md, docs/memory/erp/erp-account-overview.md
