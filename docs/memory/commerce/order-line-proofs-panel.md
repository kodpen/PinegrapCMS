---
name: order-line-proofs-panel
description: Proofs of order lines in the panel: the block "Proof" of View Order, the orders list badge and filter, what each shipping door does with a line that waits
module: order_proof_panel, order_proof_ship
---

## What does View Order show?
- Under each line of a placed order the block "Proof" (`pg_order_proof_block()`): folded, "Not asked for", while the line has neither mark nor version; else open, a row a version, newest first. A cancelled order shows only the versions it has, with no buttons, and "Closed" where it waited; so does a line refunded in full.
- "Send a proof" and "Approve for the buyer" open windows outside the screen's form; both post to `order_proof.php` (commerce right, token, the order's ship mark lock). The form names the newest version the person saw: a newer one refuses the press.
- The file: an upload (any type the upload blocklist lets through but a HEIC photo, the server's limit) or a copy of a file of Files the person may open. It lies in the private folder "Order proofs" (`pg_cf_private_folder()`).
- `pg_order_proof_tell_buyer()` is the one place for the mail of a version sent or approved by staff; `order_proof.php` and the API ([[order-line-proofs-api]]) call it. It answers '' when a mail went, else why not, as the screen warns: no e-mail address, no way to the page (no key of the site's own and no account), or only that none went.

## When does a line stop waiting?
- Approved, or nothing of it is left to send: `pg_order_proof_line_done_sql()`. Sent in full (a typed quantity, or a parcel that left), or refunded or returned whole.
- A marketplace's own cargo number does not count until the package is shipped (its address then gets a ship date): Trendyol gives the number with an open package.
- A counter sale is paid at the till and made later, so only a refund or return ends its wait. A pre-order sold there keeps its handed over units, which count as sent (`counter-sale-preorder.md`).
- The list, the block and every door read this one condition (`pg_order_proof_line_waits_sql()`, of an address `pg_order_proof_address_waits_sql()`).

## Which doors refuse a line that waits?
- `update_order()` (Save, "Mark as shipped", the bulk mark, the tracking number file, the Site API, the Workspace): `pg_order_proof_ship_check()` before the first write, answer code `proof_waits`. It refuses a higher shipped quantity, a new parcel, an arrival entered, a marketplace order's first ship date.
- A line whose shipped quantity is typed as 0 is not in the parcel, so the address's other goods can go first.
- Labels: Create Label, bulk, automatic, API (409 `proof_not_approved`), a marketplace's label. The automatic label counts its days from the approval.
- Pick waves and Pack leave the address out; one already in a wave is taken out ("Waits for its proof, taken out"); Pack says why.
- ShipWorks: the order is not in the feed; `updateshipment` answers error 8. A version and an answer move `orders.last_modified_timestamp`, so the feed finds the order again.
- A delivery note: [[order-line-proofs-delivery-note]].
- No door: a marketplace that reports the package shipped: it is recorded.

## How is it shipped all the same?
- The shipment card's "Ship it all the same" takes a reason for Save, "Mark as shipped" and Create Label of that address, in that request only (`pg_order_proof_ship_release()`); the activity log gets it. With a reason the "pack is checked" switch does not hold the label, as Pack does not open the address.
- The API takes one too (`proof_reason`). Bulk runs, files, Pack and ShipWorks take none.

## The orders list?
- Pill "Waiting for proof approval" beside the status, also on a contact's orders and View Order's head. The quick filter of that name (`?quick=proof`) has a count and narrows the exports; it is drawn only while an order waits or it is on.
- The bell: `order-line-proofs-bell.md`.

## What is open?
- "To ship" and the menu's count still hold orders that wait.

Tests: `tests/order_proof_ship_test.php`, `tests/order_proofs_test.php`.

Related: docs/memory/commerce/order-line-proofs-model.md, docs/memory/commerce/units-to-send.md
