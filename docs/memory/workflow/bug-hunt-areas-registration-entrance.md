---
name: bug-hunt-areas-registration-entrance
description: Bug hunt of the Registration Entrance (2026-12-06, #14095): send_to as a list, passwords printed back, a login field refusing usernames, the KVKK box of a custom layout
---

## Which area did the hunt read?
- `get_registration_entrance.php` (default screen, both system layouts, custom layout), `registration_entrance.php` (login, guest, register posts), and what they call: `pg_member_register()`, `get_registration_entrance_screen()`, the registration widget's renderer for comparison, `pg_legal_kvkk_signup_html()`, the generated layout `includes/templates/registration_entrance.php`.
- Tests: `tests/registration_entrance_test.php` draws the default screen in a PHP process of its own, with `pg_render_layout_type('system')`, so no database is needed.

## What did the hunt fix?
- The page's own address (`get_page.php`) reaches `get_registration_entrance()` without `pg_request_single_values()`: `?send_to[]=x` stopped the screen with a TypeError in `urlencode()`/`h()`. `send_to` is read once, as a string or `''`.
- A refused submit printed the typed passwords back into the page source (`value="…"`): the login form refused for an empty address, the sign-up refused for a taken username. Both forms' password fields are drawn empty after a refused submit, as the widget does.
- The login form's account field was `type="email"` labelled Email (default screen and the generated layout); `registration_entrance.php` takes a username too. Now a text field, "Email or username", `autocomplete="username"`, as the login page (`bug-hunt-areas-login-regions.md`).
- On a custom layout the KVKK lines went in front of the page's first submit button, the login form's (layout buttons carry no `name`), so the consent was never posted with a sign-up. `pg_legal_kvkk_signup_html()` now picks the first submit after `name="password_verify"` when there is no `submit_register`; the membership entrance's custom layout gains the same.

## What read clean?
- The address is asked once (`member-email-asked-once.md`); a typed copy is still compared. Password rules: `pg_password_refusal()`; a mismatch or refused password blanks both copies.
- A signed-in role-3 member is sent on (`send_user_to_login_home()`, which honours `send_to`) unless they may edit the page's folder; the guard runs before any post.
- `https` sites post to an absolute `https://HOSTNAME…` address, others to a relative one; the guest form posts relative on the same host.
- Where the visitor goes: the designed page goes to its `send_to` or back to itself with the confirmation notice; the default screen to `registration_confirmation.php` with `send_to`; refusals go back with `send_to` and `allow_guest`.
- The CAPTCHA answer is reset on every draw; `opt_in` starts ticked on the first view only and an unticked box stays unticked after a refusal (a pre-ticked box is the product's choice, `core/sms-consent-box.md`).

## What was left, and why?
- `includes/templates/login.php` and `membership_entrance.php` still draw `type="email"` login fields: outside this area.
- A signed-in editor (or a manager) who submits the default screen's register form opens a second account and is signed in to it; the widget hides its form when signed in. Refusing the post is a behaviour change, not taken here.
- The 8-character minimum (`password-min-length.md`) is not told before submit while Require Strong Password is off; telling it would be new text on several screens.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/member-email-asked-once.md
