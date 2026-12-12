---
name: form-spam-checks-hunt
description: Bug hunt of form spam protection (#15147) - CAPTCHA (maths, Turnstile, hCaptcha), fill time, StopForumSpam, limits on every public form: what was fixed, read clean, left.
---

## What was fixed?
- A designed form (custom_form widget) whose CAPTCHA block was deleted in the designer printed no question while CAPTCHA was on, yet custom_form.php asked it: every visitor got "You must answer the question". `pg_cf_ensure_section()` now adds the `captcha` section before the first submit button (or at the end) before the section bindings fill it; the comments widget already did this for its own form.
- The designed sign-up (register widget) had the same fault (`validate_captcha_answer()` in the registration path); it uses the same helper.
- A post refused as "too fast" set the retry note, so the form drawn next was signed 3 s in the past and an instant second post passed: the fill time stopped nothing for a script keeping its cookie. `pg_cf_retry_noted()` leaves the note out after a "too fast" refusal ([SECURITY]).

## What read clean?
- Check order in custom_form.php (fill time, CAPTCHA, StopForumSpam, limits, hook); the signed token and its verdicts; the 24 h expiry.
- Maths question: answer kept in the session by key (20 pending, 1 h), spent on check, honeypot first; answer id and `<label for>` (numbered second CAPTCHA); privacy request's own labelled box.
- Providers: keys read once per request, fallback to the question without cURL or keys, script once per request, token length cap, siteverify outcomes against both providers' documented error codes, fail closed with the 10-minute log, settings check.
- Staff-only exemption is the same in drawing and checking on every form; CSP sources for both providers (frame-src added when the policy has none); the necessary consent row.
- StopForumSpam: https through `pg_curl_run()`, once per request, fails open, only after a passed CAPTCHA.
- Comments, privacy request, e-mail a friend: CAPTCHA drawn and checked under the same switch; forms never reach the page cache (CSRF token).

## What was left?
- hCaptcha's `not-using-dummy-passcode` counts as "retry"; hCaptcha's page says it means a test site key with another secret (a key fault). Not changed without trying it against the endpoint.
- A classic custom layout labels its own answer box; `get_captcha_info()` gives it no id.

Related: docs/memory/waf/form-submission-checks.md, docs/memory/waf/form-captcha-providers.md, docs/memory/designer/custom-form-options-and-rules.md
