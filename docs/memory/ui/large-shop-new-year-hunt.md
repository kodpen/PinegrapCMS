---
name: large-shop-new-year-hunt
description: Bug hunt of a large shop over the queries of the new year (PR #24136): the code of 29 December 2026 beside that of 1 January 2027 on one database; what was slow or failed and is fixed, what reads clean, what was left
module: order_line_apart, pack_line_state, privacy_names_left, subscription_folder_access
---

Measured on MariaDB 10.11 with a 128 MB buffer pool: 120,000 orders of 240,000 lines, 62,000 contacts, 20,000 products, 30,000 subscriptions with 133,000 events, 20,000 returns, 40,000 gift cards, 61,000 folder accesses, 44,000 invoices, 60,000 flow runs.

## What was slow or failed (PR #24136)?
| What | 29 December | before | now |
|---|---|---|---|
| My Account of any customer, right after the update | 1.3 s | 1.3 s | 0.28 s |
| View Order, 300 lines | 2.7 s | 4.7 s | 1.15 s |
| View Return, 300 lines | 0.65 s | 3.0 s | 0.9 s |
| Returns, all or received | 0.27 s | 0.49 s | 0.33 s |
| Erasing a person with 268 phone numbers or more | failed | failed | 11 s with 4,000 orders |

- Update: on MariaDB an ALTER that copies a table leaves it without statistics, and the server counts again only after a tenth of its rows changed or a restart. Ten tables (`order_items`, `contacts`, `subscriptions` …) had none, so a query with an index at hand read them whole. `install_refresh_statistics()` runs ANALYZE over the InnoDB tables before the last version is written: 1 s for 505 tables.
- View Order and View Return: `subscriptions.order_item_id` is in no index; an EXISTS by the line alone read all 30,000 twice a line. A line's subscription is asked by `order_id` and the line; so does `pg_subscription_folder_access_ended_lines()`.
- Two products of one name (`pg_order_line_apart_codes()`): each line was held beside every other one. The shared names are found once an order.
- Erasure: one pattern held every phone number on file, the recipients' too. PHP refuses it from some 17 numbers on, so a note holding a number was not told; the database from 268, and the erasure ended in "Query failed". It goes in parts of 10 and 100.

## Which traps does such a query hold?
- MariaDB works a derived table with GROUP BY out again for each row (LATERAL DERIVED) when it is joined by its group columns: 1,600 lines took 6.3 s. A LIMIT in it does not stop that; a second table around it with the LIMIT does (0.016 s).
- `GROUP BY title` takes the column `products.title`, not the alias of that name.

## What reads clean?
- The update from its steps since 29 December: 11 s, again 2 s; killed after 1.5 to 3.5 s and run again, the same schema and the same checksums.
- Orders, Returns, Subscriptions, Contacts, Gift cards: every filter, every sort both ways, five searches each: same rows, order and totals. 221 lists of the API with `updated_since`; exports of orders and contacts byte for byte the same.
- The jobs: as before, memory too. Changing or skipping 25,000 subscriptions of one product: 0.7 s to look at, steps of 8 s.
- Data request of 5,000 records 1.8 s (1.55 before); merge of a contact with 4,000 orders 0.4 s, of 300 contacts 6 s as before; an invoice of 200 orders (50 is the limit) 1.9 s.

## What was left?
- #24152: `subscription_events.order_id` has no index: 13 ms a question. #24153: tables converted or rebuilt elsewhere lose their statistics too.
- Every panel page: the menu's count of overdue documents 0.033 s, 0.061 with 12,000 opening lines; with the settlements added up once it would be 0.025 less.
- The API's `/returns` asks 20 queries a return (11 before): 1.0 s for 200. My Account asks 3 an order: 0.44 s with 400.
- The flow runs are read whole for a merge: 14 ms a merged contact.
- Not tried: MySQL, a real payment service, a browser's drawing time.

Tests: `tests/large_shop_new_year_test.php`, `upgrade_runner_test.php`, `privacy_own_memory_test.php`.

Related: docs/memory/ui/large-site-before-release-hunt.md, docs/memory/release/upgrade-large-shop-figures.md, docs/memory/core/privacy-copied-texts.md
