---
name: contact-number-since-lists
description: How a panel list, a search box or a customer panel leaves out what an earlier holder of a contact number left: the condition in the join, the "No name" cell, get_file.php, speed
module: contact_number_since
---

## A list joins the contact for its name: where does the condition go?
- Into the join: `LEFT JOIN contacts ON orders.contact_id = contacts.id` + `pg_contact_since_sql('orders', null)`. The record stays on the list and its contact reads as nobody; in the `WHERE` the record would be gone.
- A name cell that is a link needs a text of its own then: `lang('No name')`.
- A query of one contact's own records (`WHERE contact_id = …`) takes it in the `WHERE`; one record already read asks `pg_contact_since_holds()`.

## Does a search box ask too?
- Yes: a record from before the day is found by what it says itself (its billing name, its answers), never by the contact's name, address or member number. The order list has two forms of its search, joined and by tables (`pg_order_page_list_search_tables()`); both ask.
- `ws_record_kinds()` never reads the database, so the Workspace search adds the condition in `ws_record_search_from()`.

## Where can it not be asked?
- In a file `get_file.php` runs: `functions.php` is not loaded there, so the function is not either.

## How fast is it?
- 300,000 orders and 100,000 contacts (MariaDB 10.11), without and with the condition: the list joined and searched by name 0.49 and 0.50 s, the search by tables 0.64 and 0.68 s, the customers 0.22 and 0.24 s. (confirmed 1, 2026-12-31)

Related: docs/memory/core/contact-number-since.md
