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
- `pg_user_opens_page()` asks it through `pg_membership_user_refusal($user_id)`. A membership has no start date: one that has not begun is an account without a member ID.
- My Account then says what the refusal said (`commerce/membership-one-year-hunt.md`). Once the membership runs, the start page opens again by itself.

## And the site's own page after the sign-in (the Login widget's page setting)?
- Passed over by the same rule while it is closed to the account (#19352). The form sends it as `send_to`, so the widget notes in the session that it is the site's choice (`pg_sign_in_site_page_note()`), and `send_user_to_login_home()` asks `pg_sign_in_site_page_closed()`. The session carries the note through the second step and a provider's screen.
- The same page asked for by the visitor (the sign-in page's own `?send_to=`) is not noted, so its refusal answers.

## Which function answers it?
- `pg_user_start_page_name($user_id, $user_role, $page_id)` (`includes/fn/panel_entry.php`): the page's name, '' when there is nothing to open. It asks `pg_live_page_name()` (deleted, Recycle Bin), then for a User-role account `pg_user_opens_page()` (a private folder, access that runs; a membership folder, a membership that runs). Roles 0 to 2 open every folder.
- A page taken off the site as a draft lies in a private folder, so the same rule covers it.
- Every sign-in door ends in `send_user_to_login_home()` (password form, remembered browser, passkey, provider, two-step, device limit, registration and membership entrance, Login as User). `set_password.php` has the same choice in its Continue link.
- A page the visitor asked for (`send_to`) comes first and is never passed over: its own refusal is the answer.

## Where does the Login line of an e-mail lead?
- The Password Reset and New Account e-mails: `pg_user_login_path()`, the start page or, while it is passed over, My Account. Before, the first named a page the person could not open and the second the site's root.

## What does the administrator read?
- Create User and Edit User still warn about such a start page (`pg_user_rights_warnings()`): signing in passes it over; a members' page has a sentence of its own.

## Which start page does a link give a new account?
- `do.php?action=set_start_page&page_id=…` keeps the number in the session; the sign-up asks `pg_sign_up_start_page_id()`: a page the visitor may open now or with that sign-up. A registration or guest folder opens to every account, a membership folder to a contact whose membership runs. A private, archived, binned or deleted page is not stored; the administrator chooses a private one on Edit User once access is given.

## What is not covered?
- The page after a new password (`set_password.php`) or a sign-up that a widget names is opened once, closed or not.
- A start page is a page id, so it is never an address of another site.

Tests: `tests/live_page_name_test.php`.

Related: docs/memory/core/deleted-record-pointers-hunt.md, docs/memory/core/new-colleague-hunt.md
