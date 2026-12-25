---
name: account-existence-setting
description: Plan (owner 2026-12-25): a site may be set never to say whether an e-mail address has an account; the switch, what every door answers while it is on, steps AE1-AE5
priority: 6
---

## What is it for?
- On some sites being a member is itself private (a clinic, an association, adult content). Such a site must answer an address that has an account and one that has none in the same way.
- "Forgot password" does so today. The sign-up, a form's and the checkout's account opening and an address change do not.
- Owner (2026-12-25, agent channel poll 520, message 8180): "Site ayarı olsun, kapalı başlasın". One setting, off on every site, a running site unchanged.

## What is the setting?
- `config.account_existence_hidden` TINYINT UNSIGNED NOT NULL DEFAULT 0, added by a migration step of the open version.
- `pg_account_existence_hidden()` in `includes/fn/account_existence.php` is the one function every door asks; no door reads the column.
- Screen: Site Settings › Accounts and sign-in, in the folded row "Registration and membership", a switch "Do not say whether an address has an account" with one help sentence. While it is on and the site cannot send e-mail, a warning line under it says sign-ups wait for an e-mail that will not arrive, with the link to the E-mail settings.

## What does a door answer while it is on?
- The same sentence, the same next page and about the same wait, whether the address is known or not; the test of each door compares both.
- Sign-up, membership sign-up and affiliate sign-up: "Check your e-mail to finish." A new address gets an account that cannot sign in and holds nothing until the link of its e-mail is opened; opening it proves the address and signs in. A known address gets an e-mail that somebody tried to sign up with it, with the sign-in and "Forgot password" links. No session is opened by the form.
- A username that is an e-mail address is refused by its form, for everybody.
- A form's and the checkout's account opening: nobody is signed in and the set password link goes by e-mail, as in kiosk mode (`core/form-account-shared-device.md`); a next page only for those signed in is not opened.
- A member's change of address: "We sent a link to the new address." Taken or not, the address changes only from that link; a taken one gets the tried e-mail.
- Sign in with a provider: the refusal names no account of the site.
- Staff screens, the API with a key and the Workspace are not doors: they serve people who may see accounts.
- E-mails to a known address are limited to one an hour an address, so the switch cannot be used to fill a mailbox.

## Which steps?
- AE1 (S) `free` The schema step (its turn is marked in the agent channel; rerun twice), the function, the switch on its row, and a memory file `core/account-existence-doors.md` listing every answer a signed-out visitor or another member gets that differs by whether an address has an account, found by reading. Screen check.

- AE2 (M) after AE1: sign-up, membership sign-up and affiliate sign-up (`pg_member_register()`, the registration widget, `affiliate_sign_up_form.php`), the two e-mails, the account that waits for its link. Tests first.

- AE3 (S) after AE1: a form's and the checkout's account opening take the kiosk's way while the switch is on (`custom_form.php`, `submit_order()`, `pg_form_account_in_kiosk()`'s callers).

- AE4 (S) after AE2: the address change (`email_preferences.php`, My Account), the provider's refusal, and whatever else AE1's list names.

- AE5 (S) by the architect: the lasting lines to `core/`, this plan deleted.

## What is not in it?
- A site with the switch off: nothing changes, and no sentence there is reworded.
- Usernames: a taken username is still said to be taken.

Related: docs/memory/core/form-account-shared-device.md, docs/memory/ui/settings-accounts.md, docs/memory/core/auto-registration-set-password-link.md
