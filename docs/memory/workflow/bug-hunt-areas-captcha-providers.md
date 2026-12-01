---
name: bug-hunt-areas-captcha-providers
description: The bug hunt of the CAPTCHA providers (2026-12-01): three faults fixed on the Connections pages and the log, what was read clean
module: captcha
---

## Which area was hunted?
- `captcha-providers` (`bug-hunt-areas-15.md`): `includes/fn/captcha.php`, `get_captcha_fields()` / `get_captcha_info()` / `validate_captcha_answer()` in `includes/fn/auth.php`, every door that asks (custom form, comments, e-mail a friend, registration, privacy request, the custom form and register widgets), the CSP and consent rows, the Forms and spam card and `connections.php?service=turnstile|hcaptcha`.

## What did the hunt fix?
- A provider's page of Connections said "Forms use it now." while the CAPTCHA switch was off, when forms ask nothing. `pg_captcha_in_use()` adds the switch.
- The page led to "Accounts and sign-in › Spam Protection", a card that no longer exists: the card is "Forms and spam" (help line and the "Where it is used" row).
- The activity log line for keys a provider refused told the operator to correct them in the Security settings, which hold no key fields since #10785: it now names the provider's page of Connections.

## What was read clean?
- Siteverify outcomes against both providers' current error-code lists (2026-12-01): every listed code lands in pass, retry, misconfigured or unavailable as `waf/form-captcha-providers.md` says; a missing token never calls out; a form with an earlier error is not checked.
- Draw and check use the same staff gate; a provider's widget replaces the question on every door; the answer box is dropped from layouts; no door validates a CAPTCHA it does not draw (the membership entrance asks none).
- Settings decide: switching, enable with stored keys, an unreachable provider kept off with its keys, a refused key marked with nothing written; the Connections save and Disconnect post their provider.
- CSP is sent after `functions.php` loads, so the provider's sources join the built-in policy.

## What was not run?
- No real provider call: the outcomes are unit-tested from the documented answers.
- The script tag goes with the first widget of a request only; a register widget whose design has no CAPTCHA section spends it. Not changed: such a widget cannot register with CAPTCHA on anyway.

Related: docs/memory/waf/form-captcha-providers.md, docs/memory/ui/connections-accounts-signin-page.md
