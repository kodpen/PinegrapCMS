---
name: school-season-hunt
description: Bug hunt of a small bookshop's school season (2026-12-25, PR #20480): scans of a GTIN, search by publisher, a class list as an order form, a counter order on account; fixed, read clean, left
module: list_paging, widgets_order_form, order_view
---

## Which story was walked?
- A bookshop in Germany with one till and an online shop on the Bookshop template, on a sandbox: 20,000 titles by CSV with the ISBN as GTIN, 40 shelves, 7% on books and 19% on the rest, class lists, a school's return, a book ordered at the counter.

## What was fixed?
- A scanned ISBN was unknown to Increase and Decrease Inventory, Pack, Stock count and the ERP's product box, though the till sold by it: a products file fills the GTIN, not `product_barcodes`. They ask `pg_whole_code_product()` last (`barcode-stock-scan-checks.md`).
- The shop's search and the site search did not know the brand, so a publisher's name found nothing (`data/product-code-spelling-search.md`).
- A new Order Form widget printed the ID / SKU under "Product name", and a sold-out product without a message of its own stood there with no box and no word (`designer/order-form-widget.md`).
- View Order called the buyer of a counter sale "Walk-in customer" when the account picked at the till had no contact (`counter-sale-order-screen.md`).

## How does a shop sell a class list?
- A product group with the list's books in it and a page with the Order Form widget on that group: one link for the parents, each takes out what they own. Two classes go into one cart; a product on both lists becomes one line of two. A product gone while the page was open is named and the other ticks stay.

## How are books left out of an offer?
- A product offer on the groups that may be discounted leaves the books alone. An order discount ("10% off the order") takes from every line but donations, books too: a shop with fixed prices makes none.

## What read clean?
- Import: 20,000 rows in 71 s, the second week's 10,000 with 3,600 changed in 30 s; accents, quotes, semicolons, a decimal comma, equal titles.
- Search by ISBN with and without hyphens, author without accents and in either order, words in another order; a shelf page in 0.1 s, filters by author, language and age.
- Order, order page, printed order, ERP invoice, VAT report and profit report: the same figures at two rates with a product offer and an order discount; a return of one line of each rate.
- Create Order: three scans one line, an unknown code between two others, the connection gone, two people paying, half paid with the rest on the account.

## What was left?
- Goods that arrive are not given to a counter sale that waits for them, and nobody is told whom to ring (`arrived-goods-waiting-orders.md`: a counter sale counts as handed over).
- Order Reports has no level by product group or brand; the products file has no column for groups or attributes.
- Not walked: the author's evening with its waiting list, click and collect, gift wrap, a school's order in two deliveries, points and gift cards on books.

Tests: `tests/school_season_hunt_test.php`.

Related: docs/memory/commerce/import-products-hunt.md, docs/memory/commerce/counter-sale-overview.md
