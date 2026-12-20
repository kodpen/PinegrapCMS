---
name: default-page-type-screens
description: The default registration entrance, membership entrance and email preferences screens (no page of the type, or maintenance mode): look A cards, the helpers, what stays the system layout's (#17096)
module: auth
---

## Which screens are these and when are they drawn?
- `registration_entrance.php`, `membership_entrance.php` and `email_preferences.php` draw their default screen in `output_header_secure()` when the site has no page of the type, or while a visitor is kept to the panel (maintenance mode, the country restriction: `platform/maintenance-mode-sign-in.md`).
- The default screen is the `page_id`-less call: `get_registration_entrance()`, `get_membership_entrance()`, `get_email_preferences()` with no page. A page of the type on the system layout still draws the old system layout (tables, `software_input_text`) inside the site's own page; only the default screen changed.

## How are they drawn?
- On look A's recipes (`design_examples.php`, Fields section): `pg-field-label`, `pg-input`, `pg-field-help`, `pg-checkbox` with a `pg-text-2` label, `pg-button pg-button-fill` / `pg-button-quiet`.
- Registration and membership entrance: two cards, Login and Register, side by side from `lg`, one under the other on a phone (`pg_secure_cards()`); both forms' messages stand above the cards. "Continue as a Guest" (`?allow_guest=true`) is a quiet button under the Login card's form. The sign-in buttons stay at the foot of the Register card.
- Email preferences: one card (`pg_secure_card()`, `bi-envelope`); the lists sit in a `fieldset.contact_groups` hidden with `d-none` until the e-mail box is ticked (`init_email_preferences()` in `backend.src.js` fades it in).
- Helpers (`includes/fn/auth.php`): `pg_secure_cards()`, `pg_secure_field_row()` (label, field, help tied by `aria-describedby`), `pg_secure_check_row()`, `pg_registration_entrance_default_cards()`, `pg_membership_entrance_default_cards()`; `pg_email_preferences_default_form()` in `includes/fn/mail.php`.

## What did not change?
- Field names, form ids (`login-form`, `register-form`, `guest-form`), hidden fields and button names: the handlers and `liveform::prepare()` read them, and `pg_legal_kvkk_signup_html()` puts the KVKK box before `name="submit_register"`.
- What each form saves and who may open it.

## What was wrong before?
- The default screens printed the system layout's bare forms (two-column tables, no card), unlike login and forgot password. At 390 px email preferences scrolled sideways: its email field had `size="40"` (461 px wide, page `scrollWidth` 461). Now `pg-input` is 100 % of the card.
- The membership entrance printed a refused submit's typed passwords (`p`, `password`, `password_verify`) back into the page source as values; they are now blanked as the registration entrance does, on every layout.
- The membership entrance's default screen printed only `output_errors()`, so the notice of a provider sign-in that matched no account was never shown; it now prints `get_messages()`.

## What checks it?
- `tests/default_page_type_screens_test.php` (look A classes, no `software_input_*`, no table, no `size=`, the names kept, no password printed back); `tests/registration_entrance_test.php`.
- Sandbox with maintenance mode on: all three at 1440 and 390 px, light and dark, `scrollWidth` equal to the width; a refused sign-up and an email preferences save came back to their screen.

Related: docs/memory/platform/maintenance-mode-sign-in.md, docs/memory/designer/member-widgets-handlers-and-forms.md
