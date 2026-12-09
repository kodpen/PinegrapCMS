---
name: bug-hunt-areas-user-picker-search
description: Bug hunt of the panel's user pickers (includes/fn/user_picker.php, user_search_action.php): what was read, the answer order fixed, what was read clean
module: user_picker
---

## What did the hunt read?
- `includes/fn/user_picker.php`, `user_search_action.php`, `tests/user_picker_search_test.php`, the combobox's server search (`serverSearch()` in `assets/js/pg_fields.js`) and the screens that call the endpoint: Form Editor (`edit_submitted_form.php`), queue place Staff (`edit_queue_place.php`), application reviewers (`edit_application_program.php`), volunteer coordinators (`includes/fn/volunteer_programme_setup.php`, staff only), and the live chat operator list (`includes/settings/prep.php`).

## What was fixed?
- The 30 answers were sorted by username before the cap, so an account whose username was the word typed ("ali") fell behind 30 others containing it ("aaliyah", "abali" …) on a site with many customers, and typing more could not reach it. Now `pg_user_picker_search_order()` puts the exact username or e-mail address first, then usernames starting with the word (`ui/user-picker-search.md`). Test: `test_user_picker_search_order`.

## What was read clean?
- Picker text: no name gives the username; markup in a name is escaped by `h()` on every screen and set by `textContent` in the combobox and the volunteer row script; the JSON uses `JSON_HEX_TAG | JSON_HEX_AMP`.
- Who searches: manager (2) or above, checked on `USER_LOGGED_IN` / `USER_ROLE` (a disabled account's session loads no user), 403 in JSON; the role scope matches the users list (`pg_user_list_view()`: role 0 every role, others the roles above theirs). Every calling screen offers the search only to a viewer who may use it.
- Matching: `%`, `_` and `\` typed are plain (`pg_list_like_pattern()`); quotes, an empty term and a list as `q` answer nothing; `?` in a value is safe (`pg_db_bind()` binds by pieces). Disabled accounts are left out; no e-mail or role is read back. GET and no token, as the memory already records for a read-only answer.
- The stored user stays shown (`pg_user_picker_label()`): "#id (deleted)" for a removed id, an unknown username as typed.

## What was left?
- Nothing found needing a decision or another file.
