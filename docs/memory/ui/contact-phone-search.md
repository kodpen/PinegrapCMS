---
name: contact-phone-search
description: A contact found by its phone numbers in the panel's Ctrl+K box and the Workspace search: which columns, how many digits, whose contacts, where the file is loaded
module: contact_phone_search
---

## How is a contact found by phone in the two search boxes?
- The `contact` kind of `ws_record_kinds()` has a `by` condition, `pg_contact_phone_search_sql()` (`includes/fn/contact_phone_search.php`), over `contacts.mobile_phone`, `business_phone` and `home_phone`. Before, no phone number found a contact in either box, not even as stored (issue #20144, PR #20134).
- Any spelling finds it (+44, 0, 0044, spaces, brackets): `pg_phone_search_or_sql()`, the reader the lists use (`list-search-phone-number.md`).
- Fewer than seven digits, or a text that is no phone number, adds nothing: the condition is `(0 = 1)`, never empty, as `ws_record_search_where()` always joins it.

## Whose contacts does it find?
- Those the reader may open: `ws_record_search_scope()` is joined after the whole condition, so a role-3 member finds only the contacts of the groups given to them, by phone as by name.

## Why does ws_record_kinds() load the file?
- The kind is its only caller; the file only defines the function.

Tests: `tests/contact_phone_search_test.php`. Related: docs/memory/ui/command-palette-records.md, docs/memory/ui/list-search-phone-number.md
