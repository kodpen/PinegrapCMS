---
name: account-existence-doors
description: The setting "Do not say whether an address has an account": the one function that answers it, when its switch is drawn, the doors it covers by step
module: account_existence
---

## Which setting is it, and where is it?
- Site Settings › Accounts and sign-in, the row "Registration and membership". Owner (2026-12-25): `workflow/decisions-made-schema-117.md`.
- The `config_text` row `account_existence_hidden`: `1` is on, no row is off, as on every site at the start. No column: `config` takes none (`data/config-table-no-varchar.md`).
- A door asks `pg_account_existence_hidden()` (`includes/fn/account_existence.php`) and never reads the row. `functions.php` does not load the file: a door loads it with `require_once` where it asks.

## When is the switch drawn?
- While every door of `pg_account_existence_doors()` has `closed` true (`pg_account_existence_offered()`), as all have now; else it is neither drawn nor saved. A new door is added there.
- That array and the list below hold the same doors, steps and order (`tests/account_existence_test.php`).
- Any other write of the setting asks the same function. The API and the assistant's settings list have none.
- `pg_account_existence_save()` writes it with the pane and, when it changed, an audit line of its own under `security`: the pane's line holds the `config` row alone.
- On, the row's line begins "Accounts not disclosed"; while no system e-mail can leave (`pg_account_existence_mail_stopped()`) a warning links E-mail sending.

## Which doors does it cover, and what do they answer while it is on?
- AE2 `sign_up`: `pg_member_register()` (`includes/fn/auth.php`), form and widget. "Check your e-mail to finish."; no session; the account opens from its link (`sign-up-by-link.md`).
- AE2 `membership_sign_up`: `pg_member_activate()` (`includes/fn/auth.php`), form and widget. An address with an account ends with the sentence every request ends with, and is told by e-mail.
- AE2 `username_address`: an e-mail address is refused as a username, for everybody.
- AE2 `storefront_sign_up`: `api_storefront_customer_sign_up()`. 202 `accepted`, no session; its schema and documentation line say so.
- AE2 `sign_up_limit`: every try counts, by address and by visitor, with one refusal.
- AE2 `sign_up_notices`: the welcome e-mail, the staff notice and the ad event wait until the link's page was sent; opening the link changes nothing.
- AE3 `form_account`: `custom_form.php`. Nobody is signed in, the link goes by e-mail, message and next page are the same for every address (`account-opening-one-answer.md`).
- AE3 `checkout_account`: `submit_order.php`, `pg_order_complete_from_payment()`. The same on the receipt page and in its e-mail.
- AE3 `receipt_membership`: a guest's receipt names no member number and nothing that waits; an e-mail of its own to the billing address does.
- AE4 `address_change`: `email_preferences.php`, reached from My Account. "We sent a link to the new address."; it changes from the link (`account-address-by-link.md`).
- AE4 `affiliate_sign_up`: `affiliate_sign_up_form.php` and its widget, a signed-in member's form; a changed address answers as above.
- AE4 `provider_refusal`: `signin.php`. One sentence for every reason (`pg_account_existence_refusal()`); "Connect" names no account.
- AE4 `form_watchers`: `add_or_remove_watcher.php`. An address stays as typed; one named for an order's line names nobody.
- AE4 `form_record`: `custom_form.php`, `pg_order_complete_lines()`. A form's record tells nobody whether its address had an account (`form-record-says-no-account.md`).
- Meant so: the records a guest's order makes are stored without an account also when the order joins one, as every guest is then shown the same after the order.

## What is no door?
- "Forgot password", a refused sign-in and the membership confirmation link stay as they are.
- Staff screens, the API with a key and the Workspace. A taken username that is no address is still said to be taken.

Related: docs/memory/ui/settings-accounts.md, docs/memory/core/form-account-shared-device.md
