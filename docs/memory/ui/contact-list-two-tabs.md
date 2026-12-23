---
name: contact-list-two-tabs
description: Contacts list in two browser tabs: next rows, sort and Excel file keep their own tab's filters (list_tab in pg_contact_list_source()); which list sources read the session
module: contact_list, list_tab
---

## Which contacts do the next rows of a tab come from?
- From the filters that tab was drawn with. `pg_contact_list_source()` reads the copy its `list_tab` parameter names (`includes/fn/list_tab.php`), puts it in the session while `pg_contact_list_kept_source()` builds the source, and puts the filters picked last back. `params_out` carries the key.
- A key the session no longer keeps lists by the filters picked last, as Submitted Forms does.
- Symptom before the fix of issue #18139: with group A in one tab and group B in another, scrolling, sorting or the list's Excel file in the first tab brought group B.

## Does the sort meet between tabs?
- No: the browser sends its sort with every batch and with the Excel file. The sort picked last is kept for the next time the list is opened, in any tab.

## Which other list sources read filters from the session?
- Of the lists in `pg_list_table_definitions()` only Contacts, Submitted Forms and Commissions do, and all three read `list_tab`. The others carry their filters in the list's parameters (read in the code, 2026-12-22).

## How is a source with queries tested?
- `tests/list_tab_test.php` runs it in a process of its own, on a module root of small files that load the real ones, with `contact_form.php` replaced: that file queries over `db::$con`, which a stub of `db_items()` does not reach.

Related: docs/memory/ui/one-person-two-tabs-hunt.md
