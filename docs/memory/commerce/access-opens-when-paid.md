---
name: access-opens-when-paid
description: When the folder access and membership days of a product open for an unpaid order (bank transfer, gift card short): how a line waits, who opens it, what the buyer reads
module: order_access_paid
---

## When does access open for an order that is not paid yet?
- By the product's setting "Open when the order is paid" (`products.access_when_paid`, on Edit Product under Membership and access, shown while the product sells membership days or private access or has a contact group): on, the line's folder access, membership days and contact group wait until the order is paid and the days count from then; off, they open with the order (PR #20121, the group #20566).
- Paid at once or nothing to pay: opens with the order. A part a gift card left short waits like the rest.
- The store's own private folder comes with the order as before, unless it is the waiting line's folder or one above it: then it comes at the payment (`pg_order_paid_access_store_folder_waits()`). A product's e-mailed page, tickets and reward points go out with the order as before.

## Who opens it?
- `pg_order_paid_access_open($order_id)` in `includes/fn/order_access_paid.php`, the only place, for every way an order becomes paid: `pg_order_paid_steps()` (panel, API, payment return, ERP collection, the gift card's part recorded), a cancelled order restored after its payment, a counter sale whose invoice is closed. The buyer's own visit to My Account or the order calls it too.
- Any path may call it at any time: it asks the order itself. Each line is claimed by an UPDATE: an order paid twice opens once, a cancelled one opens nothing.
- A payment taken back leaves what was opened to the refund's rule. A contact group stays after a cancel or a refund until staff take the buyer out: the membership keeps no reason.

## How is a waiting line kept?
- `order_items.access_from` holds `PG_ACCESS_WAITS_PAYMENT` (9999-12-31), written when the order is completed unpaid: the sale keeps the rule it was made with. 9999-12-30 is the same wait of a line whose gift cards the store sent by hand; 9999-12-29 a paid order's gift card line that a person sends.
- No reader takes the mark for a day. The marks and their one condition, `pg_order_paid_access_waits_sql()`, are in `includes/fn/preorder_access.php`: what orders opened is read with `pg_preorder_access_open_sql()`, the moment with `pg_preorder_access_at_sql()` (NULL here: `UNIX_TIMESTAMP()` of that day is 0 or NULL on many servers), the API's `access_from` is null, and so is the personal data export's.
- A pre-order that is unpaid too waits for both: the membership comes at the payment, the folder at the later of the two (`access_from` goes back to NULL at the payment and the pre-order opens it on its day).
- A counter sale waits only when it is sold "later" or split, until its ERP invoice is paid; such a sale has no `paid_at` (one paid now has, `erp/erp-counter-paid-at.md`).

## Where does a further kind of line go?
- A gift card is one: `gift-card-sent-when-paid.md`. A contact group is another: `contact-group-joins-when-paid.md`.
- `pg_order_paid_access_sells()` names the kind and `pg_order_paid_access_line_open()` carries it out, once and inside the claim. No other place opens a line.

## Who writes the setting on for a new product?
- `pg_pb_create_product()`, when its maker says nothing (screen, API, templates, supplier feeds), and `import_products.php`, which has an INSERT of its own. The column's default is 0, for the products there were before.
- A copy keeps the source's value: `pg_product_copy_extra_sql()`. The API field and the import and export column are `access_when_paid`.

## What does the buyer read?
- "Opens when your payment arrives" in place of the product's receipt message with its download link: receipt page and mail, order page, Purchased Access on My Account.
- An order without an account: the staff notice that access waits comes at the opening.

Related: docs/memory/commerce/preorder-file-opens-on-its-day.md, docs/memory/commerce/order-access-after-sale.md
