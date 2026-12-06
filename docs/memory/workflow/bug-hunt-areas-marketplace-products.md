---
name: bug-hunt-areas-marketplace-products
description: Bug hunt of the Marketplace products screen (marketplace_products.php and its script, PR #14051): what was read, fixed and left
---

## What was looked at?
- `marketplace_products.php` whole: the POST steps (read, accept, accept_many / accept_sure, unmatch, dismiss / restore, similar / search, the `shop_*` and `list_*` steps), the four views (Catalogue, Products in this shop, Listings, Repricing), filters, search, paging and the past-the-end clamp.
- `assets/js/marketplace_products.js` whole, and the helpers the screen calls: `remote_products.php` (filters, counts, accept, unmatch), `product_matches.php`, `listing_articles.php` (set category, save answers, list now).

## What was fixed? (PR #14051, tests in `tests/marketplace_products_dialogs_test.php`)
- Product picker: a refused pick was told in the page's message area behind the open dialog, so the click seemed to do nothing; the refusal also redrew the row and the picker kept the detached one, so the next pick was stored but its row never changed. The reason now shows in the picker's caption and the picker takes the fresh row.
- Category dialog: a refused choice (category gone after Fetch categories, expired session) left the dialog open with no word; now told in its status line.
- Attributes dialog: a refused Save is told above the form (`role="alert"`).
- One article filed under a category that asks for something: the attributes dialog opened while the category dialog was still closing (page inert); it now opens in `pgUI.dialog.hide(...).then()` (`ui/dialog-result-after-close.md`).
- Listings view: its meter had no `id`, so a step moved the four figures but never the ready bar; `setCounts()` now draws the ready share where the answer has no matched count.

## What was read clean or left?
- The PHP steps and views read clean: CSRF compare, account scoping of every row step, binary code comparison, filter and count SQL, paging clamp.
- Left (minor, not faults worth a PR): the Catalogue's "N% matched. Read …" line is not updated by row steps until a reload; a failed read replaces the Read button's icon with the text "Continue reading".
