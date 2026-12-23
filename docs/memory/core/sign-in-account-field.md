---
name: sign-in-account-field
description: The account box of the sign-in forms: a text field labelled "Email or username", its attributes, a page's own layout file, Forgot password, the scripts' shared sign_in.js
module: auth
---

## What does the account box look like?
- `validate_login()` takes an e-mail address or a username, so the box is `type="text"`, labelled `lang('Email or username')`, `autocomplete="username"`. `type="email"` makes the browser hold back a username before anything is sent.
- The layout templates that were `type="email"` carry `inputmode="email"` and `autocapitalize="none"`, so a phone keeps its e-mail keyboard and types no capital first letter.
- Symptom (#18136): on a login page drawn by `includes/templates/login.php`, the username `admin` was refused by the browser, while the same values posted to `index.php` signed in.

## Which forms were changed with it?
- `includes/templates/login.php`, `change_password.php` and `change_password_system.php` (`change_password.php` checks the current password with the same `validate_login()`): the field took only an address.
- The membership entrance's login form (`includes/templates/membership_entrance.php`, both system layouts in `get_membership_entrance.php`) and the installer's lock screen (`includes/install/states.php`): already text, but labelled "Email"; its default card (`pg_membership_entrance_default_cards()`) followed in #18161.
- The two Change Password templates print every label through `lang()`; they were English on a Turkish site.
- Already right: `get_login.php`, the login region, the registration entrance, the sign-in question screen, the designer's Login and Change Password widgets' starting layouts.

## Is a space around the name a problem?
- No: `liveform::add_fields_to_session()` trims every posted value. A browser strips the spaces of an e-mail field but not of a text one, so this trim is what a pasted address relies on.

## Which sites get it?
- A page on the custom layout whose layout was never edited is drawn from the template, so it changes with the update. A page with its own layout file (`page.layout_modified`, [[layout-own-file]]) keeps what its owner wrote. The starter site's login page has its own file, a text field with an `<input type="submit">`.

## Does Forgot password take a username?
- No, on purpose: `forgot_password.php` looks the account up by address only, so its box stays `type="email"`, labelled "Email".

## How do the sandbox scripts sign in?
- `signIn(page, base, user, password)` in `tools/screenshots/sign_in.js`, used by the scripts of that folder, `tools/prototype_speed/measure.js` and `tests/js/sketch_feel.js`. It names the sandbox account by its address, which either field type takes, presses the form's submit control, `<button>` or `<input>`, and says which field the browser refuses.
- Before (#18135) each had a copy that pressed `input[type="submit"]` and typed `admin`: on a page drawn by the template it ended in a 30-second timeout.

## What checks it?
- `tests/login_identifier_field_test.php`, `tests/screenshot_sign_in_test.php`.

Related: docs/memory/core/sign-in-one-message.md, docs/memory/ui/panel-screenshots.md
