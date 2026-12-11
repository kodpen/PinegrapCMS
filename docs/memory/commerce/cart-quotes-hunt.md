---
name: cart-quotes-hunt
description: Bug hunt of cart quotes (PR #15070): the link page says a refused press once, the new quote form names its product and quantity columns; what read clean
module: cart_quotes
---

## What did the hunt fix?
- Link page (`cart_quote.php`): a press refused because the quote was cancelled, ordered or expired after the page opened, or the link was no longer valid, showed the same sentence twice (a warning above the title, then the card). `pg_cart_quote_error_shown()` (pure) lets the warning through only while the card lists products to add, e.g. a cart that took no line.
- New cart quote (`add_cart_quote.php`): the quantity boxes had only an aria-label; on a phone ten bare "1" boxes stood each under a product box. A caption row "Product" / "Quantity" (aria-hidden, the boxes keep their own names) heads the rows, and each quantity stays beside its product (`col-8 md:col-6` / `col-4 md:col-3`).

## What read clean?
- Seen at 1440 and 390 px, light and dark: the list (all states, a deleted contact, nobody named, the longest contact and product names, a 100000 quantity), one quote (`?id=`), a contact's list, not found (`?id=999`), New link with its confirm and the link notice, the form's refusals (quantity 0 and 2.5, no product, past and malformed date, a donation, a deleted contact), the link page open, expired and invalid.
- The box searches (products, contacts, Turkish letters), Add to Cart into a guest cart and a second press adding nothing, the gift card cut to 100 on the page.
- A product in the Recycle Bin never reaches the product box: binning writes `enabled = 0`, and the search asks `enabled = '1'`.

## What was left?
- The list prints a quantity unformatted ("× 100000") where the link page writes "100.000"; several e-Gift Card products share one short description, so a quote's names do not tell them apart.

Related: docs/memory/commerce/cart-quotes.md, docs/memory/commerce/cart-quotes-screens.md, docs/memory/ui/cart-quote-screen-layout.md
