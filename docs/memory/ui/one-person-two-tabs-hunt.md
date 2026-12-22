---
name: one-person-two-tabs-hunt
description: Bug hunt of one person with the site or the panel open in two tabs (2026-12-22): one tab's filters reached the other's export, deletion and next rows; list_tab, the import form's file, what read clean
module: list_tab
---

## Why do two tabs meet at all?
- The tabs of one browser share one PHP session. What a screen keeps there and reads again later is the tab's that wrote last, while the older tab still shows its own.

## How does a list act on what its own tab shows?
- `includes/fn/list_tab.php`: when a list is drawn, `pg_list_tab_keep($list, $state)` keeps a copy of its session filters under a key (same filters, same key; the latest 20 a list). The page sends the key back as `list_tab`, in its forms (`pg_list_tab_field()`), its links and the list parameters (`params_out`).
- The action reads that copy (`pg_list_tab_state()`; for a posted selection `pg_list_tab_posted()`). A deletion whose copy is no longer known does nothing and says "The filters of this list are no longer known, so nothing was changed. Check the list and try again."
- A new list that keeps filters in the session takes this way, or carries its filters in the address.

## What was fixed (PR #18140)?
- Submitted Forms: the next rows, the export, Delete Selected on the whole list and Delete All took the other tab's forms.
- Contacts: Export, Delete All, Delete Selected on the whole list and Merge took the other tab's contacts.
- Commissions: the next rows and the Excel file took the other tab's dates; the range now travels in the list's parameters.
- Products: Export took the view opened last in any tab; `#export_form` carries `filter`.
- Data tables: a file chosen in tab 2 was written by tab 1's import form, under tab 1's table name. The form posts `wt_kept` (`ws_wtable_import_form_key()`); another file is refused with "The file is no longer at hand: choose it again.", and Cancel in tab 1 leaves tab 2's file.
- Tests: `tests/list_tab_test.php`, `tests/workspace_wtable_import_two_tabs_test.php`.

## What was measured clean on a sandbox?
- A cart changed or a coupon removed in one tab and paid in the other: the total guard refuses, and the page comes back with the new total. A second payment of a completed order is refused.
- Signed out in one tab: the other tab's form goes to the sign-in and writes nothing. Signed in as another person: the token refuses it, and neither person's record changes.
- Two custom forms at once, or the same form twice: each arrives with its own values.

## What was only read?
- The currency choice changes the display, not what is charged. `view_orders_for_contact.php` and Order Report carry their filters in the address. The ERP accounts and sheet imports keep a file per token. A board or notes import: a second upload ends the first, with a message.
- Not looked at: the language changed in one tab, a role changed meanwhile, `calendars.php`, the page toolbar in two tabs.

## What was left, in files open PRs held?
- #18138: Orders, Export writes the other tab's orders and marks them Exported.
- #18139: Contacts, scrolling adds the other tab's contacts; `pg_contact_list_source()` has to read `list_tab`.
- #18147: the booking widget, Confirm books the time picked in the other tab.

Related: docs/memory/ui/two-people-one-record-hunt.md, docs/memory/ui/contact-user-list-view-kept.md
