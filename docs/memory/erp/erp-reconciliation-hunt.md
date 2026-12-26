---
name: erp-reconciliation-hunt
description: Bug hunt of the ERP reconciliation letter (2026-12-18): what was fixed (intro wording, signature lines, phone preview) and what read clean
---

## What was fixed?
- The letter and its covering e-mail asked to compare "the balance below" (Turkish "Aşağıdaki bakiyeyi"), but both print the balance above that sentence. Now both print `label.intro`, "Please compare this balance with your own records…" (`includes/erp/reconciliation.php`).
- The reply box's signature lines (Name, date / Stamp and signature) printed short (150px) with a second border under the caption: the template's `.reply .line` rule, meant for the "Our records show a balance of" blank, also reached `.sign .line` inside the box. The blank is now `<span class="blank">` with its own rule (`reconciliation_default.html`). A template saved on the ERP settings screen before this keeps its own copy.
- On a phone the preview iframe squeezed the A4 letter to 390px: the Credit and Balance columns and the reference block fell out of view. The iframe is now at least 182mm wide (A4 less the 14mm margins) in an `overflow-x-auto` card body, so it scrolls sideways as it prints (`erp_reconciliation.php`).
- Pinned by `tests/erp_reconciliation_letter_test.php`.

## What read clean?
- Balance vs statement: both read `erp_account_transactions` (`doc_date` is a DATE, `<= as_of` includes the balance date itself); ledger rows carry positive amounts with a direction, and a cancel is an opposite row, so no status filter is missing. Closing balance equals the as-of balance; the 400-row fold keeps it.
- Foreign currency: own-currency figure counts only rows in the account's currency, as `erp_account_refresh_balance()` does; the side wording held for an EUR supplier.
- Empty account: zero sentence, no side caption, "There were no movements in this period."
- Escaping: account name and address with `<b>`, `<script>`, `{{seller.email}}` print as text on the letter, the PDF and the breadcrumb.
- Reply deadline counts from today (fixed earlier); Turkish texts and the site's date and money format hold; the PDF matches the preview; read-only accountant sees no send card.
