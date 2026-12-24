---
name: express-order-labels-language
description: The cart label and the special offer code label of an Express Order page: which language a built-in text stored by the page's first view is read in, what an own and an empty label keep (#19900)
module: widgets_express_order
---

## Why can the row hold a label in another language than the page?
- `pg_express_order_page_row_add()` fills `shopping_cart_label` and `special_offer_code_label` of `express_order_pages` once, with `lang('cart')` and `lang('Special Offer Code')` of whoever draws the page first (or runs the legal documents step), where the widget has no labels of its own.
- The symptom (#19900): a German page's "could not be found" message named the box in English for every later customer.

## How are the two labels read?
- Through `pg_express_order_labels($row)` (`includes/fn/widgets_express_order.php`), never straight from the row: `express_order.php` (messages), `get_express_order.php` (the classic page) and the Express Order widget (`widgets_cart.php`). A new reader for a visitor asks it too.
- A label equal to the built-in text in any of the software's languages (`pg_lang_wordings()`) is worded in the language the request speaks, as the sentence around it is; the site's own translation of that text goes first. The comparison is the receipt subject's: [[order-receipt-empty-subject]].
- The rows are not rewritten and no migration step cleans them.

## Which labels stay as stored?
- One the shop wrote, to the letter and in every language. "Cart" with a capital and "Offer Code" are not the texts the row is made with, so they are the shop's own.
- An own label that equals a built-in text cannot be told from it and follows the page's language.
- An empty one: the shop shows none. A classic page hides the box with it, a converted layout's `offer_code` flag turns off. So the row is never filled with an empty label in place of the built-in text.
- The page's settings screen shows and saves the stored text.

## Do other page rows made on a first view hold a text?
- No. Billing Information, Shipping Address, Order Form, Order Preview and the affiliate form add an empty row and copy only what the widget's settings say.

Tests: `tests/express_order_stored_labels_test.php`. Related: [[checkout-page-settings-row]]
