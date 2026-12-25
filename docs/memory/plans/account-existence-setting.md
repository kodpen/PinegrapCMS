---
name: account-existence-setting
description: Plan (owner 2026-12-25): a site may be set never to say whether an e-mail address has an account; the switch, what every door answers while it is on, steps AE1-AE5
priority: 6
---

## What is it for?
- Where being a member is itself private (a clinic, an association), a site answers an address with an account and one without alike.
- Owner (2026-12-25, agent channel poll 520, message 8180): "Site ayarı olsun, kapalı başlasın". One setting, off on every site, a running site unchanged.

## What is the setting?
- The `config_text` row `account_existence_hidden`: '1' is on, no row is off. No column, no schema step (`data/config-table-no-varchar.md`).
- `pg_account_existence_hidden()` in `includes/fn/account_existence.php` is the one function every door asks.
- Screen: Site Settings › Accounts and sign-in, row "Registration and membership", a switch "Do not say whether an address has an account". While the site cannot send e-mail a warning line under it links the E-mail settings.
- The switch is neither drawn nor saved until every door of `core/account-existence-doors.md` follows it: one list in code names each door and its step, and the API's and the assistant's write ask the same function.

## What does a door answer while it is on?
- The same sentence, next page and about the same wait for a known and an unknown address; each door's test compares both.
- Sign-up and membership sign-up: "Check your e-mail to finish." A new address gets a link; its request waits 24 hours at most. Opening the link changes nothing; its page asks for a password and the send opens the account and signs in. No password is kept before that. A known address gets an e-mail that somebody tried, with the sign-in and "Forgot password" links.
- Where the request waits: the table `email_confirmations`, asked of the owner as poll 527; nothing of it is built before his answer.
- The storefront API's sign-up: one status and body for both, no session.
- The sign-up limit counts every try. The welcome e-mail, the staff notice and the ad event wait until the link's page was sent.
- A form's and the checkout's account opening: nobody is signed in, the set password link goes by e-mail as in kiosk mode (`core/form-account-shared-device.md`), and the form, the checkout and the receipt say one sentence for every address.
- A member's change of address, the affiliate sign-up's included: "We sent a link to the new address." It changes only from that link; a taken one gets the tried e-mail.
- A form's watchers list keeps the address as typed, never an account's username.
- Sign in with a provider: the refusal names no account of the site.
- E-mails to a known address: one an hour an address.
- Staff screens, the API with a key and the Workspace are not doors.

## Which steps?
- AE1 (S) `free` The function, the row's reader and writer, the list of doors in code and in `core/account-existence-doors.md`. No switch yet.

- AE2 (M) after AE1 and the owner's answer to poll 527: sign-up and membership sign-up (`pg_member_register()`, the registration widget), the storefront API's sign-up, the limit, the two e-mails, the waiting request. Tests first.

- AE3 (S) after AE1: a form's and the checkout's account opening and their one sentence (`custom_form.php`, `submit_order()`, `pg_form_account_in_kiosk()`'s callers).

- AE4 (S) after AE2: the address change (`email_preferences.php`, My Account, `affiliate_sign_up_form.php`), the watchers list, the provider's refusal. The last of AE2 to AE4 draws the switch. Screen check.

- AE5 (S) by the architect: the lasting lines to `core/`, this plan deleted.

## What is not in it?
- A site with the switch off: nothing changes.
- A taken username is still said to be taken; a username that is an e-mail address is refused for everybody.
- The membership confirmation link answers "invalid" when its address got an account meanwhile.

Related: docs/memory/core/form-account-shared-device.md, docs/memory/ui/settings-accounts.md, docs/memory/core/auto-registration-set-password-link.md
