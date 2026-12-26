---
name: order-search-own-address
description: Ctrl+K and the Workspace's search find an order by its own e-mail address, phone, parcel, payment number, reference code or its invoice's number: when each is asked, what it costs
module: order_search
---

## By what is an order found?
- By its own billing e-mail address, not only the one its contact has today; by its billing and shipping phone numbers in any spelling; by a parcel's tracking number, typed with spaces or hyphens or without (#19174). Before, an order without a contact was found by no address at all.
- `pg_order_search_own_sql()` (`includes/fn/order_search.php`) is the `by` of the order entry in `ws_record_kinds()`, so both boxes, the # list, the pickers, `GET /workspace/search` and Pinegrap AI's record search follow. `GET /orders` has filters of its own (`email` is the billing address, whole).
- The row looks as before: no kind says in the search by what it was found.

- By the payment service's number of its payment (`orders.transaction_id`), which the bell's alert and a bank's notice name it by: one word of eight characters or more with a digit.
- By what stands on a paper the customer kept (#20732): the reference code (ten letters and digits, whole), and with the ERP on the whole number of an invoice, a return (`full_number`, `gib_number`) or a delivery note (`pg_order_search_papers_sql()`; letters and digits, no space). The result is the order, not the ERP paper.

## Who finds them?
- Who found orders before: the e-commerce right and `ws_record_search_scope()` (no incomplete order). View Order shows that reader the address, the phones and the parcels already.

## When is each asked?
- The address: when what is typed holds no space.
- A phone: seven digits or more and nothing else (`pg_phone_search_or_sql()`, any country, `ui/phone-search-places.md`).
- A parcel: letters and digits, seven digits or more, no word of three letters alone beside them.

## What does it cost?
- 200,000 orders, 300,000 parcels, one query, before and after. MariaDB 10.11: a word 0.39 / 0.62 s, a full name the same, a phone number 0.40 / 0.7 to 1.3 s, a parcel number 0.40 / 1.1 to 1.5 s. MySQL 8.0: 0.57 / 0.64, the same, 0.6 / 0.75 to 0.95, 0.6 / 0.9 to 1.0 s.
- The paper numbers came later and were not measured.
- Every other condition but the reference code (its unique index) is `LIKE '%…%'`: no index helps, none is missing.

Tests: `tests/order_search_own_test.php`.

Related: docs/memory/workspace/workspace-record-kind-search.md, docs/memory/ui/list-search-phone-number.md
