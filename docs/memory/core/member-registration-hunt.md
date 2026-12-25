---
name: member-registration-hunt
description: Bug hunt of the public sign-up (registration entrance, registration confirmation, confirm_email_address.php), 2026-12-15: the confirmation screens fixed, what read clean, what was left
module: auth
---

## Which area was read?
- `registration_entrance.php` (login, guest and register halves), `get_registration_entrance.php` (system and custom layout, desktop and mobile), `registration_confirmation.php`, `get_registration_confirmation_screen_content.php`, `confirm_email_address.php`.
- Their helpers: `pg_member_register()` and the staff notice in `includes/fn/auth.php`, the registration widget (`_render_system_widget_registration()`), the welcome e-mail (`pg_account_email_send_welcome()`), the KVKK box, the `registration` folder gate in `get_page.php`.

## What was fixed?
- The registration and membership confirmation screens showed the address of the account whose username matched the session's copy, and that copy as the username. They now read both from the account of the session's user id (`member-account-by-session-id.md`); a session whose account is gone shows them empty, with no PHP warning.

## What read clean?
- A refused sign-up comes back with what was typed, passwords left out, the marketing and KVKK boxes as they were, and `send_to` and `allow_guest` kept: the legacy screen through the redirect's query string, the widget through `return_to`.
- Where the member lands: the legacy screen goes to the Registration Confirmation screen with `send_to`, its Continue link through `pg_safe_redirect_path()`; a widget goes to its next page, else back to its own page with the confirmation notice.
- One account per address and per username, letter case aside (the `user` columns' collation) and spaces aside (the liveform trims every value); a username that is an e-mail address is refused (`sign-up-by-link.md`).
- Escaping of hidden fields, labels and the confirmation values; translated texts; `send_to` and `allow_guest` sent as a list count as not given.
- `confirm_email_address.php` (the e-mail preferences address change): as `email-preferences-address-proof.md` describes it.

## What was left?
- `pg_member_register()` writes the posted marketing answer to `contacts.opt_in` of every contact with the address even when the widget had no `opt_in` control (0 then); the consent log rightly records nothing. Open with the other unasked-answer questions in `consent-log-writer-gaps.md`.
