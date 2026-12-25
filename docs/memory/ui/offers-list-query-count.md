---
name: offers-list-query-count
description: All Offers list (view_offers.php) and the dashboard's offer sentences read the rules, conditions, results and shipping methods of their offers together; query count with one offer and with many
module: offer_list_edit
---

## How many queries does the All Offers list run?
- About 47 with one offer and 49 with 45, none an offer; the shared frame (sign-in, menu, footer) is most of them. Before: 50 and 300 (#20931).
- It loaded each offer as the editor does (`_pg_offer_load()`: the offer, its rule, the rule's products, its conditions, its discount steps, its results, a shipping result's methods), and the Incomplete mark looked each product up.
- Sandbox, MariaDB 10.11, 45 offers of every kind, administrator: CPU 27 to 21 ms, time 53 to 32 ms. One offer: no change (14 ms, 23 ms).

## How are the offers read together?
- `_pg_offer_load_many($offers)` (`edit_offer_f.php`) takes whole `offers` rows and answers offer id => state, one query a table. `view_offers.php` hands each state to `pg_offer_list_entry()`; without one, as after a quick edit, the offer is loaded alone.
- `_pg_offer_sentences()` (the dashboard's offers tile) uses the same read.
- The editor, the API and a quick edit's save load one offer with `_pg_offer_load()`. Both readers build the state in `_pg_offer_state()`: a new condition type or offer field is added there, once.
- `_pg_offer_is_incomplete($state, $products)` finds a deleted product in the list's own `_pg_offer_products()`; without `$products` it asks the database.

## What keeps it flat?
- `tests/offers_list_query_count_test.php` runs the list's lines of `view_offers.php` on a counting database: forty offers ask what three ask, nothing twice, and each state equals the one loaded alone.

Related: docs/memory/ui/list-table-quick-edit-offers.md, docs/memory/ui/offers-list-chips.md
