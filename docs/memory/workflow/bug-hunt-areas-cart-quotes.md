---
name: bug-hunt-areas-cart-quotes
description: The bug hunt of cart quotes (2026-12-02, #12837): four faults fixed on the link and the list, what was read clean, what was not run
module: cart_quotes
---

## Which area was hunted?
- `cart-quotes` (`bug-hunt-areas-15.md`): `includes/fn/cart_quotes.php`, `cart_quote.php`, `add_cart_quote.php`, `view_cart_quotes.php`, `includes/api/resources/cart_quotes.php`, the `cart_quote.*` events, the Workspace tag, card, history and record box.

## What did the hunt fix?
- A quote line of more than 100 units of a gift card was planned as is; `add_order_item()` refused it and the cart opened without it while the link page listed it. `pg_cart_quote_plan()` cuts it to `pg_order_gift_card_count()`.
- A cart that took none of the lines was still remembered as the quote's `order_id`: the visitor landed on an empty cart without a word and the next press read "same cart again". `pg_cart_quote_apply()` now refuses with the reason before remembering.
- The list's Items cell counted units as products ("100 product(s)" for one product); it counts lines now.
- The list's product names sat in a block in a one-line list table cell and were cut off mid-word under State; they run inline so the cell's ellipsis ends them.

## What was read clean?
- The token: SHA-256 and a 6-character hint only, base64url shape checked before the lookup, masked in the firewall log (`waf.php`, `t`), on the sensitive allowance; GET changes nothing, POST needs the form token.
- Open twice or after its end: `pg_cart_quote_state()` on every read and write; the same cart is not filled twice (file sessions serialise one browser's presses); cancel and new link write only `WHERE status = 'open'`.
- Prices: no price kept; lines go through `add_order_item()` (market price), then prices and offers; a product moved to the Recycle Bin is switched off, so the plan leaves it out.
- Deleted product or contact: "Deleted product" / "Deleted contact" on the list, null names in the API, `missing` in the plan.
- Rights: screens and searches ask the ecommerce right (`USER_MANAGE_ECOMMERCE` is the same test), the API the orders scopes, the tag and the customer card the same right; the export never carries the token.
- Escaping on the link page, list, form and the boxes' JSON; the API's `valid_until` (bare day in the site's zone, null for no end).

## What was not run?
- No real checkout: the gift card cut and the refusal are unit-tested; the list was looked at on a sandbox at 1440 and 390 px.
- Left alone: the shared list table draws "Select all" and an empty Action row on the phone card for a list without bulk actions or with a quote that has none.

Related: docs/memory/commerce/cart-quotes.md, docs/memory/commerce/cart-quotes-screens.md, docs/memory/workflow/bug-hunt.md
