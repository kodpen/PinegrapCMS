---
name: preorder-file-opens-on-its-day
description: When a file bought as a pre-order (e-book, audio, software: private folder access) opens, from which day its days of access count, what the buyer reads before it, and the one mail on the day
module: preorder_access
---

## When does a file bought as a pre-order open?
- When its product is out, by the rule of `pg_preorder_active()`: the date has come, stock is in, or the shop ended the pre-order. A moved date moves the opening. The days of access (Access duration on Edit Product) count from the day it opened.
- Before (#19589) it opened with the order, and the days ran out before the file was there.
- A set's own file follows the set's day, the latest of its products ([[product-bundle-parts-told]]): a line has one day.
- Each line for itself: a file that is out opens with the order. The same for a free file and a counter sale.

## What does the order line keep?
- `order_items.access_from` DATE NULL (owner, `workflow/decisions-made-schema-93.md`). A line waits while `preorder_date` is set and `access_from` is NULL. A line that waits for its payment holds 9999-12-31 (`access-opens-when-paid.md`). Any other line has no `access_from`: its access began with the order (`pg_preorder_access_day()`).
- The upgrade gives pre-order lines already sold their order's day: what is open stays open.
- The column came in an earlier PR (#19636), so a development site can have lines sold in between. `upgrade_2026_11_0_order_item_access_gap()` gives those whose buyer has the folder open their order's day, once (config_text row `preorder_access_filled`): their days run on from the order, also when the pre-order's date is past.
- A reader of what orders opened adds `pg_preorder_access_open_sql()` and takes the day from `pg_preorder_access_day()` or `pg_preorder_access_at_sql()`: cancel, refund, a course's enrolment day, Purchased Access.

## Who opens it?
- `pg_preorder_files_open()`: the hourly job (`pg_preorder_end_hourly()`), the save on Edit Product and `PATCH /products/{id}`. The buyer's own visit to My Account or the order opens it too (`pg_preorder_visit_open()`): the day begins at midnight, the job comes within the hour.
- Each line is claimed by an UPDATE before its access is given, one transaction per order, so two runs never open or mail twice.
- What was returned before the day is not opened; a cancelled order opens nothing, a restored one at the next job.
- The read starts at the products that give access and takes the lines by the `product_id` index. Started at `order_items` it would read the whole table every hour.
- A product that came out and gives no access closes its lines (`pg_preorder_access_none_close()`): a folder added to it later opens nothing for old orders. An access column that is not set counts as no access (`pg_preorder_access_none_sql()`, #23446).

## What does the buyer read?
- Before: "Opens on <date>" in the shop's date form, "Opens when it is released" without a date, in place of the product's own receipt message with its download link: receipt page, receipt e-mail, order page, Purchased Access on My Account.
- On the day: one mail per order ("Your pre-order is out") in the order's language, with each file, its last day and the link to the order.
- An order without an account: the staff get the notice that access waits, when it opens and not before; no mail.

## What does the API say?
- `items[].access_from` of an order: the first day of the access, null for a line that gives none, waits, or belongs to a cancelled order.

## What stays as it is?
- A product's own "e-mail a page" goes out with the order.
- A shop that ends a pre-order by mistake opens the files and sends the mails; nothing closes them again.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/order-access-after-sale.md, docs/memory/commerce/order-cancel-folder-access.md, docs/memory/commerce/course-enrolment-day.md
