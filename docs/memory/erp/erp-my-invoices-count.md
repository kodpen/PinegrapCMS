---
name: erp-my-invoices-count
description: My Invoices counts every document of the customer and says when it lists only the newest ones (#20757): token, flag, the note of a widget saved before, which sibling lists say it
---

## What does My Invoices say when there are more documents than it lists?
- "Showing the newest 50 of 180 documents.", above the list. Before, it read the newest 50 ("Documents to list", up to 500) and said nothing, and `__document_count` counted the rows it read: a firm's accountant took the list for complete.
- `__document_count` is the number of all the account's documents (issued sales invoices and returns, any currency), whatever is listed. A design that printed it as the number listed now prints the larger number.
- Token `__documents_note` (the sentence, empty while everything is listed), flag `has_more_documents`.
- Code: `erp_storefront_document_count()` in `includes/erp/storefront.php`, the same condition as the list (`erp_storefront_documents_sql()`). It is asked only when the list is full.

## How does it reach a widget saved before?
- A tree without `__documents_note` gets the sentence as small text right above its documents (`_pg_acct_invoices_more_note()`), placed by the helper the held money note uses (`_pg_acct_invoices_note_above()`).
- The counting, the sentence and the placing are shared with My Account's lists: `includes/fn/my_account_newest.php` (`commerce/my-account-lists-newest.md`).

## Is there paging or a filter by year?
- No. No My Account list pages, so this one does not either. The statement ("Download the statement") covers the current year whatever the list shows.

## Do the sibling lists say it too?
- My Account's order history, subscriptions and tickets do (`commerce/my-account-lists-newest.md`). Referrals stop at 50 rows and say nothing, but their counts and the credit cover every row.

Related: docs/memory/erp/erp-storefront-hunt.md, docs/memory/erp/erp-held-money-named.md
