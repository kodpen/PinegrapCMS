---
name: customer-rhythm-hunt
description: Bug hunts of customer rhythm (2026-12-13, 2026-12-18): what was fixed, what read clean, what was left as it is
---

## What did the hunts fix?
- 2026-12-13: the reorder link remembered a cart that took no line and sent the visitor to an empty cart; every later press added nothing (`customer-rhythm-reorder-link.md`).
- 2026-12-13: `GET /reports/customer-rhythm` answered `own_interval` true for two orders on one day, while the interval was the store's median (`api/api-customer-rhythm-report.md`).
- 2026-12-18 (#16218): a product bought again on a marketplace under the same e-mail key was still due from the older web purchase (`customer-rhythm-rules.md`).
- 2026-12-18: days per unit rounded to two places made a product bought by the thousand 0.01 or 0 days a unit, due at once; now four places (`customer-rhythm-rules.md`).
- 2026-12-18: reminders and returns were counted in the UTC month, not the site's (`customer-rhythm-report.md`).
- 2026-12-18: a refunded or cancelled last order was taken for a curve change by H7, so the customer kept the old order's stage (`customer-rhythm-store.md`).

## What read clean?
- The pure rules (`customer_rhythm.php`): pairs, product and group rhythm, gaps, store median, curve counts and finish, chance, expected value, stages, forward step, due products.
- The pass (`customer_rhythm_pass.php`): walk paging, packed records, refunded units, gone keys, write statement, came-back before tell, delete of unwritten rows, lease and state file, a rerun of a batch after a stop (no second event or reminder).
- The tell step: brake per key and per contact (also within one batch), window once per purchase, held back share, reminder written before the announce, payloads.
- Report part, list and CSV name rules, settings form (token, Manager gate), contact card row choice, group rule SQL, flow filter and outputs, export and erase, `reorder.php` and its link.

## What was left as it is?
- The contact card's and `rhythm.due`'s "Products due" has no window end (the rules say so): a product due long ago stays listed until bought again.
- The report list's "Own interval" column shows the store's median for a one-order customer without a mark (the card marks it).
- A customer ordering every 23 hours makes no gap: `pg_customer_rhythm_customer()` compares each order with the one before, `pg_customer_rhythm_purchases()` with the visit's first.
- H7 holds a customer in Slipping away for good once a curve change puts their band under 10%: issue #16219, a question for the architect.
- A contact with orders under two keys (an old and a new e-mail) has two rows; the old one moves on to Late and Lost and is announced while the contact orders under the new one. One key per customer is the Customers Report's rule.
- The Products with a rhythm table shows days per unit with one decimal, so a product bought by the thousand reads "0.0 days".

Related: docs/memory/commerce/customer-rhythm.md
