---
name: bug-hunt-areas-contact-list
description: Bug hunt of the Contacts list (2026-12-05): filters, names, the view kept, groups and Hot Contacts; three faults fixed in #13754, what read clean, what was left and why
module: contact_list
---

## What was the area, and what was read?
- Contacts list: `view_contacts.php` whole (request loop, period arrows, Export, Delete All Contacts, Merge, group picker, Advanced Filters, toolbar) and `includes/fn/contact_list.php` whole (views, filter SQL, sort, search columns, source, rows, Hot Contacts row, Followed by, Remind me dialog).
- Also: `merge_contacts()` (`includes/fn/contacts.php`), the merge of `edit_contacts.php`, `get_number_of_contacts()`, the quick edit's use of the source (`includes/fn/contact_list_edit.php`).

## What was fixed? (#13754)
- Advanced Filters opened with the boxes of the last time, not the group picked meanwhile: `pg_contact_list_advanced_toggle()` (`ui/contact-user-list-view-kept.md`).
- The duplicates view compared addresses as typed when putting the user's copy first (`ui/contact-list-duplicates-view.md`).
- The list source served the duplicates view to the user role through the rows and selected-row actions: `pg_contact_list_view_allowed()` (`ui/contact-list-duplicates-view.md`).

## What read clean?
- Group cleaning, `[None]` seeding, the sent-groups marker, the range start, the empty lines, the deleted-groups label, the box search, the expiration date, the export cells, Hot Contacts columns, reason, followers map and cell.
- The mass Merge reads a contact once per group (no `GROUP BY`), but `merge_contacts()` skips a processed id, so no contact is merged with itself.

## What was left, and why?
- Export, Merge and Delete All Contacts ignore the table's search box: recorded as the list's behaviour in `ui/list-table-driver-lists.md`, so no fault.

Test: `tests/contact_list_hunt_test.php`.
