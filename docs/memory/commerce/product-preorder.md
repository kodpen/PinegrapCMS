---
name: product-preorder
description: Product pre-order (11.0.151, PR #5550): columns, the date an order line keeps (11.0.313, #13255), back order path, when it runs, tokens and notes, arrival date bound, hourly end, API field
module: preorder
---

## What is stored?
- `products.preorder` TINYINT (0/1) and `products.preorder_date` DATE NULL (step `upgrade_2026_11_0_product_preorder()`, 11.0.151). Every reader asks `pg_product_preorder_ready()` and selects through `pg_preorder_select_sql($alias, $ready)`, which reads `0 AS preorder, NULL AS preorder_date` before the upgrade.
- `order_items.preorder_date` DATE NULL (step `upgrade_2026_11_0_order_item_preorder()`, 11.0.313; owner, `workflow/decisions-made-schema-63.md`): the pre-order date the line was sold with. `pg_order_complete_lines()` calls `pg_preorder_line_store()` before the line takes stock: the product's running pre-order date (`pg_preorder_line_date()`), else NULL. Counter sales go through it too; marketplace imports do not.
- No backfill: a line placed before the step stays NULL and shows no note. Probe: `pg_order_item_preorder_ready()`; select: `pg_preorder_line_select_sql($alias, $ready)` (`line_preorder_date`).

## How is a pre-order product sold?
- On the back order path: the product screen (`pg_preorder_from_post()`) and the API turn `backorder` on with the pre-order, so every stock gate of cart and checkout lets it through unchanged. No totals code knows about pre-orders (plan decision).
- Turned on it needs a date after today (`pg_preorder_problem()`); the screen and the API refuse otherwise instead of saving it off.

## When does a pre-order run?
- `pg_preorder_active()`: flag set, date after today, and no stock in hand (a tracked product with quantity above 0 ships now; untracked: the date alone). Readers decide live, so an ended pre-order disappears at once.
- `pg_preorder_end_hourly()` (job.php) clears the flag where the date has come or stock is in, 500 rows a pass; the date and the back order stay (the operator turns the back order off).
- A copied product keeps a running pre-order, never an ended one (`pg_product_copy_preorder_date()`, `duplicate-product-copy-parts.md`).

## Where is the note shown?
- Catalog list and product page widgets: `__preorder` (0/1), `__preorder_date`, `__preorder_label` ("Pre-order, ships from <date>"), next to the `__out_of_stock` family; the product starter places `__preorder_label`.
- Cart line: `__item_preorder_label` (cart starter places it), live from today's product: nothing is sold yet.
- Order view widget (the HTML receipt mail and account order page): `__item_preorder_label`; plain-text receipt: appended to the line's description. Both read the line's stored date through `pg_preorder_order_line_label()`, not today's product (#13255: an old stock sale gained the note after its product went on pre-order, a pre-order sale lost it when stock came in). The note stays after the date passes. Before the step they decide from today's product.
- Not in the panel's order screen or order list yet (they never say an order holds a pre-order line).
- Not in the express order (checkout) lines, the product feeds or marketplaces yet.

## How is the arrival date bound?
- `get_shipping_methods()` (shipping.php) answers `code => 'arrival_date'` when a real requested arrival date (custom or fixed choice) falls before the latest running pre-order date of the order's active lines (`pg_preorder_order_earliest_arrival()`).
- The classic checkout's Shipping Address and Arrival step (`shipping_address_and_arrival.php`, classic page and widget) refuses the same day where it is chosen (`pg_sa_preorder_arrival_message()`).

## When is an advance order sent?
- An address with nothing but running pre-orders is in no pick wave and gets no automatic label until the product's day, a moved day or early stock (#19349: `pick-pack-waves.md`, `shipment-label-auto.md`). One line that ships now lets the whole address through.

## What does the API carry?
- `products.preorder_date`: the running pre-order's day or null; a write with a date after today starts it (back order on), null or '' ends it, 422 otherwise, 503 before the step.

## Why "Ön satış" in Turkish?
- "Backorder" is already "Ön Sipariş" in the panel; pre-order texts say "ön satış" so the two switches are not read as one.
