---
name: customer-rhythm-report-names
description: Who sees customer names in the Customers Report's Rhythm list and its "Export customers" CSV: contacts right, role 3 only their contact groups, "Name not shown", the may_name column (#14128)
module: customer_rhythm_report
---

## Who gets the customer column?
- Only a reader for whom `validate_contacts_access($user, true)` holds: the source (`pg_customer_rhythm_list_source()`) then joins `contacts` (by `contact_id`) and `orders` (by `last_order_id`); the name is the contact's, else the billing name, else the company (`pg_customer_rhythm_name()`), searchable. Others get no name column and no join.

## Which rows are named and linked?
- `pg_customer_rhythm_may_name($user, $contact_id, $names)`: roles 0-2 always (a buyer with no contact by billing name, unlinked); role 3 only a contact `pg_can_open_contact()` admits (their contact groups, as Edit Contact). Otherwise the cell reads "Name not shown" without a link (`pg_customer_rhythm_list_row()`'s `$may_name`), as the Referrals Report's top referrers.
- Symptom fixed (#14128): a role-3 user with Manage Contacts saw names outside their contact groups, and the link opened "Access denied".
- Left as it is: the list's name search still matches a hidden name (the row shows "Name not shown").

## What does the CSV do?
- "Export customers" (`?csv=rhythm&stage=`) only for name readers, 403 otherwise, as the top customers CSV. Columns `pg_customer_rhythm_csv_head()`; dates Y-m-d, value in major units; read in batches of 1,000 by id (`pg_customer_rhythm_csv_print($stage, $user)`).
- The name rule is read as a `may_name` column (`pg_customer_rhythm_may_name_sql()`: `1` for roles 0-2, else the contact in the reader's contact groups via `pg_panel_search_scope_sql('contact_group', …)`), so the export makes no query per row. A refused customer's name cell is empty; a record without the column gets no name.

## Tests?
- `tests/customer_rhythm_report_names_test.php`; the rest in `tests/customer_rhythm_report_test.php`.

Related: docs/memory/commerce/customer-rhythm-report.md, docs/memory/ui/link-rights.md, docs/memory/api/api-customer-rhythm-report.md
