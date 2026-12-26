---
name: email-preferences-kept-address
description: E-mail Preferences saves for a member whose stored address would be refused today (no address, shared, letters in the domain) while they leave it alone; a new one is checked
module: email_preference_lists
---

## Why could a member not save E-mail Preferences?
The page checked the address on every save: one stored as `ada at example` was stopped by the browser, one two accounts share answered "That email address is already in use.", though only a list tick was changed (#21251).

## What does the save do now?
- `pg_email_preferences_address_kept($stored, $posted)` (`includes/fn/email_preference_lists.php`) compares both through `pg_email_one_spelling()`: a browser posts the domain of an e-mail box in its xn-- form. Another letter case counts as a new address.
- An address left alone passes the two checks. A save that does not touch the name or address leaves them and what hangs on them as they are: the UPDATE of `user` writes `user_contact` alone.
- Contacts that have the address keep their own spelling of it. The member's own contact with another address still takes the account's, unless that one is no address.
- A new address is checked and written as before. An account without an address still has to give one ("Email is required.").

## How is the box drawn?
`pg_email_preferences_box_type()`: `type="text"` with `inputmode="email"` while the stored value is not an address, on the default screen and in the designer's widget; `email` otherwise.

Tests: `tests/email_preferences_list_tick_test.php`. Related: docs/memory/ui/user-form-untouched-names.md
