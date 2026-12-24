---
name: header-cart-total-after-price
description: The header's cart region and the Cart Link widget show the same total as the cart under them after a product's price changed: both are drawn once the page has priced the cart
module: cart_header_late
---

## Why did the header show the total from before a price change?
- The lines' prices are brought up to date by the cart and express order themselves (`update_order_item_prices()`), while they are drawn. The header stands above them and was drawn first, so it read the old prices and the next page was right (#18642). A changed quantity, a line taken off and an offer's price came one page late the same way.

## What happens now?
- Classic design: `get_page_content.php` leaves a placeholder where `<cart></cart>` stood and fills it once the `<system>` region is drawn (`pg_cart_region_html()`).
- Page Design Studio: the Cart Link widgets of a page are held back (`pg_cart_link_hold()`) and drawn after the page's other widgets, so the mini cart follows too.
- A designed page whose cart is the classic one in a System Region: prices and offers are worked out before the Cart Link is drawn, as that region comes long after the widgets. A quantity that cart lowers itself while drawn (stock ran out) reaches that Cart Link on the next page only.
- A saved cart's link (`?r=`) counts as a cart too, and so does a cart that may come back by itself (`cart-comes-back.md`); it is read from the address, as a record page's own address also fills `$_GET['r']`.

## What does an ordinary page show?
- The prices the cart keeps. A price changed in the panel reaches the header when the cart or a checkout page is opened (or something is put in the cart), and the shopper is told of it there (`cart-product-changes-hunt.md`). No ordinary page writes to the cart or prices it.

## What does it cost?
- Nothing for a visitor without a cart. With one, a designed page reads its widgets' kinds in one more query.
- A Preview, the search index and the SEO pass hold no Cart Link back and price nothing for it (`pg_preview_as_may_write()`).

Test: `tests/cart_header_late_test.php`.

Related: docs/memory/commerce/cart-product-changes-hunt.md, docs/memory/designer/widget-lists-cart.md
