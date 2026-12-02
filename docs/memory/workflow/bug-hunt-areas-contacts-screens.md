---
name: bug-hunt-areas-contacts-screens
description: Bug hunt of the Contacts list and Edit Contact (2026-12-02, PR #12961): what it fixed, what read clean, what was left
---

## What was the area?
- Given by coordinator K3 on 2026-12-02: All Contacts (`view_contacts.php`, `includes/fn/contact_list.php`) with its filters, quick edit (`includes/fn/contact_list_edit.php`), Export, Delete All and Organize Selected; Create and Edit Contact (`includes/forms/contact_form.php`); the bulk edit (`edit_contacts.php`); `organize_contacts.php`; `view_orders_for_contact.php`.
- Stayed off: rule-filled groups' internals, newsletter, import, users list, privacy centre, `merge_contacts()` internals.

## What was fixed? (#12961)
- A contact's orders opened to a User without the commerce right (`ui/contact-orders-list.md`).
- A taken affiliate code drew an error page and lost the typed form (`ui/contact-form-refused-save.md`).
- A User could not save a contact reached only through a rule-filled group of theirs (`ui/contact-user-role-groups.md`).
- Advanced filters: unticking every group was ignored (`ui/contact-list-filters.md`).
- Organize Selected let a User remove contacts from their last group (`ui/contact-user-role-groups.md`).
- Merge Selected merged a contact in two groups with itself (`core/contact-merge-role.md`).

## What read clean?
- Escaping of names, companies, notes, groups and addresses in the rows, the hot view, the advanced filters, the dialogs and the notices; the group picker and its counts; [None] and role 3 group limits; date range; Export's query and cells; Delete and Delete All refusals and their Audit Trail lines; the view kept through Export, Delete All, Merge and Create; the quick edit's checks and redraw; Organize's offered groups and count; the bounce badge and Allow again.

## What was left?
- Edit Contact's Delete logs the names the form posted, not the stored ones; Allow again reloads with no notice. Low harm, not changed.

Related: docs/memory/workflow/bug-hunt.md
