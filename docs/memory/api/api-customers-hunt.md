---
name: api-customers-hunt
description: Bug hunt of the external API customers resource, 2026-12-05, #13610: zip limit, search by every word with Turkish folding, opt-in for the whole address; what read clean, what was left
---

## What was the area?
- Given by a coordinator on 2026-12-05: `includes/api/resources/customers.php` (list, filters, read, the address-book write, delete, the customer's wishlist, consents, subscriptions, allow-mail) and its tests. Start files `api/api-user-role-rows.md`, `grep -i customer docs/memory/api/INDEX.md`.

## What did it fix? (#13610, tests/api_customers_hunt_test.php)
- `zip` on POST /customers and POST /customers/{id} took 50 characters for the varchar(10) `business_zip_code`, so the non-strict session cut it and the client got 200. The column is varchar(50) now and `max_length` with it; the test checks every text field of both routes against the contacts table of the setup SQL (`api/api-text-field-limits.md`).
- GET /customers?search= was one LIKE of the whole text per column: "Ada Lovelace" found nobody, "YILDIZ" missed "Yıldız". `api_customer_search_sql()` builds it as the contact list does (`pg_list_search_terms()`, `pg_list_search_where()`, bound with `pg_db_bind()`): every word in the first name, last name, e-mail or member number, I/ı folded on a Turkish site.
- An `opt_in` sent to either write changed one record, while every other writer (Create/Edit Contact, sign-up, e-mail preferences, İYS) gives all contacts of an address one status and campaigns read it per record: an API opt-out was still mailed through a duplicate. `api_customer_sync_opt_in()` passes the status sent to the address's other contacts after the rehearsal stop, with Audit Trail lines.

## What does a customer made without `opt_in` start with?
- Not subscribed, with the mark that nobody asked (`core/new-contact-keeps-opt-out.md`), so it is no refusal of its address (#19902). Before, the column's default of 1 made every such customer a campaign recipient. Customers stored before keep their value; updates are unchanged.
- An `opt_in` sent, true or false, is an answer and clears the mark. The Customer answer carries `opt_in` and `opt_in_unasked`, what is stored.
- Filed in a group that takes subscriptions (`contact_group_id`): the `opt_in` sent is the list's choice; without one no row is written, as a 0 there is a refusal of the list that a merge and the send check read for the whole address. Only a list the address left stays left (`pg_contact_import_keep_list_opt_outs()`). Before, a 0 was written.

## What read clean?
- The user-role row rule on every route, the create's group choice, refusal of rule-filled groups, delete refusals (account, ERP) and its three deletes as the screens do, lead source check, e-mail check, cursor and keyset paging, include_count, wishlist, consents (cookie rows left out), subscription moves and their dry runs, allow-mail refusal, the buyer's name and card digits only with orders:read.

## Which written fields does an answer give back?
- `salutation`, `title` and `address.line_2` since #23489.
- `contact_group_id`: the answer of POST /customers names the group the customer was filed in, null for none (`CustomerCreated`, `api_customer_created_present()`, #23498). No read names one, as a customer may be in several groups: GET /contact-groups/{id}/members.
- `description` is write-only and its parameter says so: it may be a private staff note. Do not add it to an answer.
