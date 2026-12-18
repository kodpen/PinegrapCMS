---
name: form-captcha-settings
description: Choosing the CAPTCHA provider and its keys - the Forms and spam card, the provider's page of Connections, the siteverify check before saving, test keys refused.
module: captcha
---

## How is a provider chosen and its keys checked?
- `pg_captcha_settings_decide()` (pure) -> `pg_captcha_settings_check()` before the config row is written (siteverify with a made-up token; `pg_captcha_settings_answer()`, pure: a key error is marked; no answer keeps the keys with `enabled` 0, so an unreachable provider never refuses every form) -> `pg_captcha_settings_save()` after. `pg_captcha_settings_refusal()` also refuses without cURL. Choosing one provider switches the others off.
- Keys typed on the provider's page of Connections since #10785. A post without a provider's key fields only switches it: on with its stored keys (`enable`, asked first), or off.
- Test keys are refused: choosing a provider whose stored keys are its test keys, or saving them for the chosen one, is marked "These are the … test keys…", and the card warns when stored ones are switched on. Why: Turnstile's always-pass secret answers success even to a made-up token, so a site left on test keys let every bot through (PR #16226).
- Tried against both endpoints with their test keys: Turnstile names a wrong secret (`invalid-input-secret`) even for a made-up token; hCaptcha judges the token first (`invalid-input-response`), so a wrong hCaptcha secret shows up only on the first real submission (refused and logged). 

Related: docs/memory/waf/form-captcha-providers.md, docs/memory/ui/connections-accounts-signin-page.md
