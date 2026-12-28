---
name: account-existence-hunt
description: Bug hunt of an account opened from a link while the site names no accounts (2026-12-28): form, checkout, change of address, affiliate, provider, storefront API; what was fixed, read clean, left
---

## What was looked at?
- The setting of [[account-existence-setting]] on and off: the account a form and the checkout open, a member's change of address, the affiliate form, a provider's sign-in, the storefront API's sign-up. The sign-up through a link itself was read clean the same day.
- Walked on a sandbox, in the panel's language and two site languages: a trial form and a form with a fee, a guest's order (free, by transfer, completed by a payment service's message) for a new address, one with a proven account and one with an unproven account; the link on another device, a second time, and after the setting was turned off.

## What was fixed?
- The e-mail of `pg_account_opening_order_mail()` added the bought membership days a second time. A buyer whose unproven account ended after the bought days, and before twice as many, read "What you bought is not open yet. The shop has been told", got no member number and no way in, and the shop had been told nothing. PR #22597.

## What is meant to be so?
- A record joins an account only by the link of its own e-mail; a set password alone proves no address (`account-email-proven.md`), so a second guest order waits too.
- A known member on a membership form gets no e-mail: nothing was left out.

## What was not tried?
- A provider's sign-in, a payment service and an e-mail delivered for real.

Related: docs/memory/core/account-existence-setting.md, docs/memory/core/account-opening-one-answer.md, docs/memory/core/account-address-by-link.md
