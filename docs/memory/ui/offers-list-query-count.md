---
name: offers-list-query-count
description: All Offers list (view_offers.php) reads the rules, conditions, results, products and shipping methods of its offers together: the query count with one offer and with many, and what keeps it flat
module: offer_list_edit
---

## Why did the All Offers list ask the database six times an offer?
- `pg_offer_list_entry()` loaded each offer as the editor does (`_pg_offer_load()`): the offer, its rule, the rule's products, its conditions, its discount steps and its results, one query each.
