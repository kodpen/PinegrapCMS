---
name: erp-quote-panel-sign-lock
description: Edit Sales Quote's Sign is kept and accepted under the quote's row lock, as the guest link's Sign and accept; a refused move rolls the signature back
---

## How is a signature drawn on Edit Sales Quote written?
- The sign action (`edit_erp_quote.php`, action `sign`) checks the pad and the shown hash, then calls `erp_quote_panel_sign()` (`includes/erp/quote_links.php`).
- It opens a transaction, locks the quote row (`SELECT … FOR UPDATE`), reads the quote again, and refuses a state other than open, expired or accepted, or a shown hash that no longer matches.
- Under the lock it stores the signature (`erp_signature_store()`) and, unless the quote is already accepted, moves it with `erp_quote_set_status(…, 'accepted', user)`. Its answer is checked.
- A refused step or a failed commit calls `erp_quote_signature_undo()`: rollback, then the signature row, its `files` row and the drawing deleted again by hand for a MyISAM table. The screen shows the refusal on the Signature card.
- `erp.quote.signed` and the Site Log line come only after the commit, from the page.

## What was wrong before?
- The signature was stored with no lock and the move's answer was ignored. A Cancel or Turn into an invoice landing in between left the signature on a cancelled or invoiced quote while the screen said "The quote was signed and is accepted."

## What does the guest link share with it?
- `erp_quote_link_accept()` uses the same `erp_quote_signature_undo()` for its rollback; it also undoes its link claim (erp-quote-link-accept-lock.md).

Tests: tests/erp_quote_panel_sign_test.php (`test_erp_quote_panel_sign_under_the_quote_lock`). Related: erp-quote-link-accept-lock.md, erp-quotes.md
