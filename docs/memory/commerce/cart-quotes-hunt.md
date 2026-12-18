---
name: cart-quotes-hunt
description: Bug hunts of cart quotes (PR #15070, #15313, 2026-12-18): the link page says a refused press once, the form names its columns, a user-role maker reaches only their contact groups; what read clean
module: cart_quotes
---

## What did the hunt fix?
- Link page (`cart_quote.php`): a press refused because the quote was cancelled, ordered or expired after the page opened, or the link was no longer valid, showed the same sentence twice (a warning above the title, then the card). `pg_cart_quote_error_shown()` (pure) lets the warning through only while the card lists products to add, e.g. a cart that took no line.
- New cart quote (`add_cart_quote.php`): the quantity boxes had only an aria-label; on a phone ten bare "1" boxes stood each under a product box. A caption row "Product" / "Quantity" (aria-hidden, the boxes keep their own names) heads the rows, and each quantity stays beside its product (`col-8 md:col-6` / `col-4 md:col-3`).

## Which contacts may a maker name? (#15313)
- Roles 0-2 every contact; the user role (3) only contacts of their contact groups (`pg_cart_quote_contact_scope_sql()` → `pg_contact_owner_sql()`): the Customer box's search, the `?contact_id=` prefill and `pg_cart_quote_create_check()` (its `$owner`: the signed-in person, or the API application's owner). Out of reach reads "The contact could not be found." (API 422 `contact_id`).
- Symptom fixed: such a person saw every contact's name and e-mail in the box and could make a quote for any contact.

## What read clean?
- Seen at 1440 and 390 px, light and dark: the list (all states, a deleted contact, nobody named, the longest contact and product names, a 100000 quantity), one quote (`?id=`), a contact's list, not found (`?id=999`), New link with its confirm and the link notice, the form's refusals (quantity 0 and 2.5, no product, past and malformed date, a donation, a deleted contact), the link page open, expired and invalid.
- The box searches (products, contacts, Turkish letters), Add to Cart into a guest cart and a second press adding nothing, the gift card cut to 100 on the page.
- A product in the Recycle Bin never reaches the product box: binning writes `enabled = 0`, and the search asks `enabled = '1'`.

- 2026-12-18: the plan against the cart's own rules (`pg_cart_line_quantity_limit()`, `pg_cart_line_stock_allowance()`: same minimum, maximum and stock cut), apply's same-cart check and its `initialize_order()`, completion through `pg_order_complete()` only, the API state filter against `pg_cart_quote_state()`, cancel and new link racing the last day, the Workspace card's open count, erasure and export.
- #15313: the token (43 base64url, hash and 6-character hint), GET changing nothing, expiry in the site's zone and its agreement across state, API filter and Workspace card, prices and currency (no price kept, market price on add, member prices on reprice), the plan, apply, completion, API list/get.

## What was left?
- The list prints a quantity unformatted ("× 100000") where the link page writes "100.000"; several e-Gift Card products share one short description, so a quote's names do not tell them apart.
- A gift card line the cart already holds: `add_order_item()` refuses the sum past 100 cards and the quote's line is dropped with no word while the other lines go in (rare; the plan does not read the cart).
- The shared cart link leaves the builder's custom billing answers, VAT id and tax exemption on the order: bug #16194 (`cart-link-order-owner.md`).

Related: docs/memory/commerce/cart-quotes.md, docs/memory/commerce/cart-quotes-screens.md, docs/memory/ui/cart-quote-screen-layout.md
