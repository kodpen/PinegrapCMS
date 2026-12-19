---
name: affiliate-sign-up-widget-hunt
description: Bug hunt of the Affiliate Sign Up Form widget and affiliate_sign_up_form.php (2026-12-19, #17013): what was fixed, what read clean, what was left
module: widgets_affiliate_sign_up
---

## What was fixed?
- The handler found the account by the session's username copy: after a rename it made a contact with no account, or overwrote the contact and e-mail of the account that took the old name. It reads `pg_session_user_id()` now (`core/member-account-by-session-id.md`).
- An approved affiliate's kept code was still checked for length, shape and owner; a code from before those rules, or typed by staff, refused every later send (`commerce/affiliate-sign-up-code.md`).
- A post whose sign-in had ended went to sign in and then to the classic screen; it comes back to the posting page (`affiliate-sign-up-widget-signed-out.md`).

## What read clean?
- Field names: the starter's controls and the handler's reads match one to one; `pg_liveform_single_values()` covers every posted field.
- Prefill: the session user id's contact, nobody's in a background render, the sample account in a Preview; values are filled through `_pg_member_fill_control()` (escaped).
- CSRF: `_pg_member_form_wrap()` prints the token, the handler calls `validate_token_field()` before any read.
- Next page from the page row, never the posted id; `pg_widget_id` only borrows a widget of this kind; the confirmation is set only after the saves (`db_q() or output_error()`).
- E-mail change: checked against other accounts' usernames and e-mails, the pending reset link cleared.
- Terms: the widget and the handler both read the page row's terms page; a deleted terms page drops the box on both.
- Program off: the handler answers before the sign-in; the widget draws no PHP warning.
- `registration_entrance.php` passes `send_to` through `pg_safe_redirect_path()`: no open redirect.

## What was left?
- #17018: the classic screen's content (`get_affiliate_sign_up_form_screen_content.php`) still prefills from the session username.
- The terms box is required only by the posted `current_page_id`'s row: a hand-made post without it skips the terms. The applicant's own agreement only.
- The handler does not check the e-mail (100), name (100) or website (255) lengths the starter's boxes hold; a longer hand-made post ends in "Query failed.".
