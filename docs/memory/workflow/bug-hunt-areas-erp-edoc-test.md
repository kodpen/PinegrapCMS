---
name: bug-hunt-areas-erp-edoc-test
description: Bug hunt of get_erp_edoc_test.php (the E-Invoice card's Test the connection): what was read, the ERP-gate refusal fixed, what was left and why
---

## What was read?
- `pinegrap/get_erp_edoc_test.php`, the card in `includes/settings/accounting.php`, the `button.pg-edoc-test` handler (`backend.src.js`), `validate_erp_access()`, `erp_edoc_test()`, the two `_ping()` drivers, `erp_edoc_mask()` / `erp_edoc_log()`.

## What was fixed?
- The card is drawn whatever the ERP module's state (`pg_edoc_settings_shown()`) and for any user who reaches the accounting settings. With the ERP off, or for a user without `manage_erp_settings` or with only `manage_erp_readonly`, `validate_erp_access()` printed its HTML error page and the card showed only "An error occurred.".
- Now the `format=json` branch runs the gate under `pg_error_throws(true)` and answers in the card's shape with the reason (403); the denial is still logged. Pinned in `tests/bell_and_edoc_refusal_test.php` (`erp-edoc-settings-card.md`).

## What was checked and found sound?
- Token: `hash_equals()` against the session token in JSON, `validate_token_field()` on a direct post.
- Typed boxes over stored ones: a blank or unchanged box keeps the stored value; an array box counts as not typed; nothing is saved. The card posts no credential box since #11030, so the stored ones are tried and "Last checked" records the answer.
- An unknown provider code is refused by the driver list (`erp_edoc_load()`); `''` answers "No provider is selected".
- Leaks: the lines are the drivers' messages (provider's own error text, company, user e-mail of the connected account), printed with `.text()` / `h()`; the request log masks passwords and tokens (`erp_edoc_mask()`).

## What was left, and why?
- Each press signs in to İşbaşı again (its quota counts logins); there is no press limit. Not a fault a user meets today, and a limit is a behaviour choice.
- A PHP error inside a driver's ping still reaches the card as "An error occurred.": no path to one was found.
