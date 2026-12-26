---
name: decisions-made-schema-128
description: Decisions made, schema part 128 (2026-12-26, architect; owner poll 581): a key for pre-order lines, order_documents.source, a pack part's kept title, a booking's lane and own hours
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-127.md`.

## Which key do pre-order lines get? (architect, 2026-12-26)
- A plain key `order_items (preorder_date)`, for the reader that asks whether a pre-order went out lately (`pg_preorder_lines_out_sql()`).
- Conditions: the idempotent helper, the step run twice, EXPLAIN on MySQL 8 and on MariaDB, and the PR says how long the step holds a table of 1.7 million lines; a long hold is named in the release notes. `products.preorder_date` is looked at in the same PR.

## Who gave an order's legal acceptance? (architect, 2026-12-26)
- `order_documents.source VARCHAR(16) NOT NULL DEFAULT ''`: '' the buyer, 'panel' a staff member. The open version made the table, so the column stands in its CREATE too.
- One fact: `pg_consent_staff_session()` through `pg_consent_answer_origin()`. No column names the staff member; the Site Log's line does (`pg_log_operator_line()`), so a cleared log leaves "staff" without who: accepted. `orders.legal_acceptance` carries `"source": "panel"` for a payment that comes back without a session; the consent log gets 'panel'.

## What does a pack's part keep of a product that is removed later? (architect, 2026-12-26)
- `order_item_components.product_title VARCHAR(255) NOT NULL DEFAULT ''`, written once at the sale by `pg_bundle_take_stock()`. One reading function: the kept name, else today's, else "A removed product". `form_data.part_product_id` rides the same step.

## How is a service without staff stored? (owner poll 581; architect, 2026-12-26)
- `booking_services.own_hours TEXT NULL`: NULL means staff take the service; set, nobody takes it and these are its weekly hours.
- `bookings.lane INT UNSIGNED NOT NULL DEFAULT 0` and `UNIQUE idx_staff_slot (staff_id, lane, slot_at)`; `booking_resource_uses (booking_id, resource_id)`. The step rides the booking plan's last merge.
- A resource has no count of its own: ten alike are ten rows, and "How many" in the drawer writes them (Desk 1 to Desk 40).
- Overlap and a second need are guarded by `pg_booking_resource_claim()`: locks on every resource, lowest id first. Finding of its worker: on MariaDB and MySQL 8.0, 30 of 30 rounds of two requests for the last place ended in one booking (confirmed 1, 2026-12-26).

## Which steps of the open version carry these?
- Each PR takes the next free step number at its merge; the columns above are the shape, not the number.
