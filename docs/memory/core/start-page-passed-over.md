---
name: start-page-passed-over
description: A start page the person cannot open now (private access or membership ended, binned, deleted) is passed over at every sign-in and link: pg_user_start_page_name(), who is asked
module: panel_entry
---

## What happens at the sign-in when the start page cannot be opened?
- It is passed over: the sign-in goes on to the panel or My Account, and the links to it (My Account, Folder View, the user menu's My Start Page) are left out. The stored `user.user_home` stays, so access given again brings it back (#19339).
- Before, a person whose access to a private folder had ended or was taken back landed on that page's 403 at every sign-in.

## And a start page in a membership folder?
- It is passed over too while the person has no member ID or an ended membership, unless they may edit the folder: the rule is `pg_membership_refusal()`, the one `get_page.php` asks (#19352). Before, every sign-in ended on that page's 403.
- My Account then says what the refusal said (`commerce/membership-one-year-hunt.md`).

## Which function answers it?
- `pg_user_start_page_name($user_id, $user_role, $page_id)` (`includes/fn/panel_entry.php`): the page's name, '' when there is nothing to open. It asks `pg_live_page_name()` (deleted, Recycle Bin), then for a User-role account `pg_user_opens_page()` (a private folder, access that runs). Roles 0 to 2 open every folder.
- A page taken off the site as a draft lies in a private folder, so the same rule covers it.
- Every sign-in door ends in `send_user_to_login_home()` (password form, remembered browser, passkey, provider, two-step, device limit, registration and membership entrance, Login as User). `set_password.php` has the same choice in its Continue link.
- A page the visitor asked for (`send_to`) comes first and is never passed over: its own refusal is the answer.

## What does the administrator read?
- Create User and Edit User still warn about such a start page (`pg_user_rights_warnings()`): signing in passes it over.

## What is not covered?
- The Password Reset e-mail (`reset_password.php`) asks only `pg_live_page_name()`, so its Login line may name a page the person cannot open.
- A start page is a page id, so it is never an address of another site.

Tests: `tests/live_page_name_test.php`.

Related: docs/memory/core/deleted-record-pointers-hunt.md, docs/memory/core/new-colleague-hunt.md
