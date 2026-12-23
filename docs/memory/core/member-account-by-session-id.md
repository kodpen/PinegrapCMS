---
name: member-account-by-session-id
description: Member screens find the signed-in account by the session's user id (pg_session_user_id()), never by the session's username copy, brought up to date once a request (issue #13983)
module: auth, membership
---

## How does a member screen find the signed-in account?
- By `pg_session_user_id($_SESSION)` (`includes/fn/auth.php`): the int `sessionuserid`, 0 when the session holds none, a list or a non-digit value. It is the key `pg_session_signed_in()` checks.
- E-mail Preferences (`email_preferences.php`, `get_email_preferences.php`), Update Address Book (`update_address_book.php`, `get_update_address_book.php`) and the address book's remove link (`remove_recipient.php`) read and write the member's rows by it.
- The registration and membership confirmation screens (`get_registration_confirmation_screen_content.php`, `get_membership_confirmation_screen_content.php`) read the address and the username they show from the account of that id; the staff Registration Confirmation e-mail is built from the same content.
- The Affiliate Sign Up Form widget prefills from the account of `pg_session_user_id()`, only for a signed-in viewer (`_pg_acct_signed_in()`), the sample account in a Preview (`designer/affiliate-sign-up-widget.md`). Its handler `affiliate_sign_up_form.php` writes the contact and e-mail of the same account (#17013).
- The classic Affiliate Sign Up Form page (`get_affiliate_sign_up_form_screen_content.php`) prefills from the same account (#17018); before, a rename left it blank or filled from the account that took the old address.
- The classic photo gallery page (`get_photo_gallery.php`) reads an album's membership from the loaded account (`USER_MEMBER_ID`, `USER_EXPIRATION_DATE`, `pg_gal_membership_refusal()`) and lists albums by `check_view_access()` (`platform/folder-access-readers-hunt.md`).
- E-mail Preferences takes its signed-in path only when `pg_session_signed_in()` is true; a session without a valid account takes the signed link path. Its "already in use" check leaves out the account by `user_id`, and it renames the username with the address only when the stored `user_username` equals the stored `user_email`.
- A page in a membership folder (`get_page.php`) checks the loaded account's own membership: `USER_MEMBER_ID` and `USER_EXPIRATION_DATE`, each read only when `defined()`, through `pg_membership_refusal()` (`includes/fn/membership.php`), as `get_file.php` does. No member id (an account without a contact too) refuses; a blank or zero end date is a lifetime membership; the end date itself still counts.

## Why not `$_SESSION['sessionusername']`?
- It is a copy. Before it followed a rename, another signed-in browser kept the old name: these screens found no account, or, once a new account had taken the old name, read and wrote that one's preferences, address book and unfinished orders.
- `initialize_user()` brings the copy up to date on every request (`pg_session_username()`): a rename made by an administrator or in another browser reaches the session with its next request. A new screen still asks by id.

## Which screens still look the account up by the session username?
- Not yet changed, front screens: the order history actions (`order_history_retrieve_order.php`, `order_history_reorder.php`, `order_history_delete_order.php`), `get_view_order_screen_content.php`, `get_express_order.php`, `custom_form.php`, `add_comment.php`.
- Not yet changed, the rest: `connect_user_to_order.php`, `get_email_a_friend_screen_content.php`, `includes/fn/forms.php`, `content.php`, `mail.php`, `auth.php`.

## What guards it?
- `tests/member_account_by_session_id_test.php`: the helper's values, that the five files call it and no longer pass the session username to a query, that the classic Affiliate Sign Up Form page finds the account by `user_id`, and that the two confirmation contents read neither the session username nor the account by its username.
- `tests/page_membership_own_account_test.php`: `pg_membership_refusal()`'s values and that `get_page.php`'s membership case reads the loaded account.
