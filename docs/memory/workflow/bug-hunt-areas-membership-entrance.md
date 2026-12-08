---
name: bug-hunt-areas-membership-entrance
description: Bug hunt of the classic membership entrance (get_membership_entrance.php, membership_entrance.php): the Google prefill and sign-in buttons fixed, what read clean, what was left
module: signin
---

## Which area did this hunt read?
- `get_membership_entrance.php` (the classic screen, system and custom layout), its handler `membership_entrance.php`, `pg_member_activate()` in `includes/fn/auth.php`, the hand-off in `signin.php`; tests in `tests/membership_entrance_test.php`.

## What did it fix?
- After a Google (or other provider) sign-in that matched no account, the classic screen filled in nothing: the notice was put on the form before `is_empty()`, and a notice is stored on the form in the session, so the form never read as empty. The prefill now asks `field_in_session('token')` (as the membership widget does) and runs before the notice: `pg_signin_membership_prefill()`.
- On that return the classic screen drew the sign-in buttons again, which the widget never does (`designer/member-widgets-tokens-and-fields.md`); a second press only came back to the same screen. Now no buttons while the pending record lives.
- The fifteen-minute life of the pending record is `pg_signin_membership_pending_live()` on this screen; `pg_member_activate()` and the widget keep their own copy of the same check.

## What read clean?
- Member id: number and surname on file must match a contact with no account, one message for every failure (`pg_member_activate()`); the error text puts `h(MEMBER_ID_LABEL)` into an unescaped alert, which is right.
- A repeated wrong id: the script is in `waf_sensitive_scripts()`, so posts are rate limited; the login half has the throttle and question gates.
- Redirects: `send_to` is urlencoded into the handler's own address, followed only through `pg_safe_redirect_path()` (`send_user_to_login_home()`, the confirmation's Continue link); `return_to` likewise.
- Escaping: hidden `send_to` fields, labels and prefilled values go through `h()` / `output_field()`.

## What was left, and why?
- An expired membership (`expiration_date` in the past) can still be activated: the account opens and a membership page then refuses it with "membership could not be verified". Activation never read the date; whether it should refuse is a product question, not a fault fixed here.
- On the Google return the address field stays editable, while the account always takes the verified address; the widget behaves the same way.
