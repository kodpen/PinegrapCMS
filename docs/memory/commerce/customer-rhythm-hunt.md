---
name: customer-rhythm-hunt
description: Bug hunt of customer rhythm (2026-12-13): what was fixed, what read clean, what was left as it is
---

## What did the hunt fix?
- The reorder link remembered a cart that took no line and sent the visitor to an empty cart; every later press added nothing (`customer-rhythm-reorder-link.md`).
- `GET /reports/customer-rhythm` answered `own_interval` true for two orders on one day, while the interval was the store's median (`api/api-customer-rhythm-report.md`).

## What read clean?
- The pure rules (`customer_rhythm.php`): pairs, product and group rhythm, gaps, store median, curve counts and finish, chance, expected value, stages, forward step, due products.
- The pass (`customer_rhythm_pass.php`): walk paging, packed records, refunded units, gone keys, H7 curve-only check, write statement, came-back before tell, delete of unwritten rows, lease and state file.
- The tell step: brake per key and per contact (also within one batch), window once per purchase, held back share, reminder written before the announce, payloads.
- Report part, list and CSV name rules, settings form (token, Manager gate), contact card row choice, group rule SQL, flow filter and outputs, export and erase.

## What was left as it is?
- The contact card's and `rhythm.due`'s "Products due" has no window end (the rules say so): a product due long ago stays listed until bought again.
- The report list's "Own interval" column shows the store's median for a one-order customer without a mark (the card marks it).
- A customer ordering every 23 hours makes no gap: `pg_customer_rhythm_customer()` compares each order with the one before, `pg_customer_rhythm_purchases()` with the visit's first.

Related: docs/memory/commerce/customer-rhythm.md
