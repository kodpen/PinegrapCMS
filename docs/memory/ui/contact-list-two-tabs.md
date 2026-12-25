---
name: contact-list-two-tabs
description: Contacts list in two browser tabs: next rows, sort, Excel file and a quick edit's row keep their own tab's filters (list_tab); Submitted Forms and Products too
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

## Which filters draw the row a quick edit answers with?
- The ones of the tab it was made in: the source's `edit` address carries them, and the screen hands them to the answer. Contacts `view_contacts.php?filter=…&list_tab=…`, Submitted Forms `view_submitted_forms.php?list_tab=…`, Products `view_products.php?filter=…` (its view is its only filter). A page drawn without them draws by the ones picked last.
- Symptom before the fix of issue #18325: with another group, form or view open in a second tab, a saved email lost its link, Last Modified stayed old, and some Products cells came back without their content.
- Orders draws the status cell from the order itself, not from the list's source; Pages and Users name their view in the address.

## How is a source with queries tested?
- `tests/list_tab_test.php` runs it in a process of its own, on a module root of small files that load the real ones, with `contact_form.php` replaced: that file queries over `db::$con`, which a stub of `db_items()` does not reach.

Related: docs/memory/ui/one-person-two-tabs-hunt.md
