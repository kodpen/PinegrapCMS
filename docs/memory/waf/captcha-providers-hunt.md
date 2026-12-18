---
name: captcha-providers-hunt
description: Bug hunt of the CAPTCHA providers (Turnstile, hCaptcha) and the built-in maths question (PR #16226) - what was fixed, what read clean, what was left.
module: captcha
---

## What was fixed?
- The widget followed the browser's language, not the page's: `pg_captcha_widget_language()` gives Turnstile `data-language` and hCaptcha's script `?hl=`.
- hCaptcha's test site key with a real secret answers `not-using-dummy-secret` (tried 2026-12-18 on api.hcaptcha.com); it was read as "unavailable" (log said the provider could not be reached) and `not-using-dummy-passcode` as "retry" (visitor asked again forever, nothing logged). Both are now key faults (misconfigured).
- The providers' test keys let every answer through (Turnstile's `1x…AA` secret passed the token `made-up`), and the settings saved and switched them on. `pg_captcha_test_keys()`: forms fall back to the question, the settings refuse them, a test-key pass counts as misconfigured.

## What read clean?
- Every form that draws a CAPTCHA checks it under the same switch and staff rule: custom forms (classic, layout, widget), sign-up (classic, layout, widget), comments (classic, widget), e-mail a friend, privacy request.
- Empty or missing token refused without a call; a replayed token is refused by the provider (`timeout-or-duplicate`); provider down fails closed.
- Hostname is not compared: a site key's domains are set at the provider and a token is one solve whichever page used it, so the check would add nothing but refusals on alias domains.
- The secret is never drawn back (Connections page draws it empty) and never logged (the log carries error codes or cURL's error).
- CSP adds both providers' hosts while the switch is on; consent lists the provider as necessary and never holds its script; the stepped form's draft never stores the CAPTCHA box.
- Built-in question: key from `random_bytes`, answer in the session, spent on every check; an empty answer leaves it unspent but a guess spends it.

## What was left?
- `pg_data.js` loads the provider for a Data table's add without a language (a page's own script; `data_site.php` was held by another PR).
- The built-in sum (0-18, 9 most often) is readable by a script that keeps its cookie; making it harder is a product change.
- Password reset asks no CAPTCHA; adding one is a product change.

Related: docs/memory/waf/form-captcha-providers.md, docs/memory/waf/form-spam-checks-hunt.md
