---
name: counter-sale-phone
description: Counter sale (add_order.php) on a phone: no F2/F4/F9 hints without a keyboard, one "Complete the sale" with the floating bar, placeholder "Barcode or product" (#12930)
---

## Where are the key hints left out?
- `@media (hover: none)` hides every `kbd` inside `.pg-sale` (`backend.src.css`): the F2 beside "Scanner ready", F4 on the customer's Pick, F9 on "Complete the sale", Enter on "New sale". The keys still work where a keyboard is plugged in.
- The "Keyboard shortcuts" window (`#pg_sale_keys`, menu ⋮) stands outside `.pg-sale` and keeps its list.

## Why is "Complete the sale" shown once?
- Below lg (1024 px) the status column drops under the cart and the floating bar (`#pg_sale_savebar`) carries the total and its own "Complete the sale" (`#pg_sale_bar_go`). At the page's end both stood on screen.
- `refreshSavebar()` (`assets/js/add_order.js`) sets `.has-savebar` on `#pg_sale` while the bar is not hidden (`savebarHidden()`: an open sale with a line); below lg the payment card's `#pg_sale_complete` is then `display: none`. From lg the bar is not drawn and the card's button is the only one.

## How does the product box fit 375 px?
- The placeholder is "Barcode or product" ("Barkod ya da ürün"); it was "Scan a barcode or search for a product", cut to "Barkod okutu" on a phone. The heading's description still says the long form.
- Below a 420 px entry card (`@container`, `.pg-sale-entry`) the scan icon (decoration) is left out and the till view's 1.15rem text steps down to 1rem, so the box holds about 155 px beside "× 1" and Add.

Test: `tests/add_order_phone_test.php` (Node for `savebarHidden()`, source pins for the rules).

Related: docs/memory/commerce/counter-sale-keyboard-focus.md
