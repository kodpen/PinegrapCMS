---
name: cookie-consent-new-cookies
description: Adding a front-end cookie or third-party tag under the cookie notice: necessary or not, pg_consent_setcookie() plus a session copy, pg_consent_catalogue(), revoke names, pg_consent_hold_scripts().
---

## Does a new front-end cookie need consent?
- First ask whether it is strictly necessary: the session, signing in, the cart, a view the visitor picked (`software[device_type]`). Those are set with `setcookie()` and listed under `necessary`.
- Anything else (statistics, marketing) goes through `pg_consent_setcookie('analytics'|'marketing', $name, $value, $expires)` (`includes/fn/consent.php`): sent only when the visitor allowed that category, always while the notice is switched off (`pg_consent_allows()`). Keep the value in the session too, so the visit works without consent; only remembering it beyond the visit waits. Example: `software[tracking_code]` and `software[affiliate_code]` in `get_page.php`.

## Where must it be listed?
- In `pg_consent_catalogue()`, under its category with a one-line purpose: a cookie that is not there does not appear in the notice.
- If turning the category off again must delete it, also in `pg_consent_revoke_names()` (a trailing `*` matches a prefix, as in `_ga_*`); `pg_consent.js` deletes those names. No script deletes an HttpOnly one (`cookie-returning-visitor.md`).

## When does the notice delete a category's cookies?
- On every answer that refuses the category (Reject all, Save with it off, closing before answering), whatever the answer before it: a cookie set while the site did not ask yet (consent switched on later, an older version) would otherwise stay, and `get_tracking_code()` / `get_affiliate_code()` keep reading it. Before PR #7092 only a withdrawal (allowed → refused) deleted them, so a first "Reject all" kept them.
- Only a withdrawal also reloads the page: a held script that already ran cannot be stopped in place. `tests/consent_js_revoke_test.php` runs `pg_consent.js` in Node for both cases.

## How does a third-party tag the software prints wait for consent?
- `pg_consent_hold_scripts($html, $category)`: every `<script>` becomes `type="text/plain" data-pg-consent="<category>"`, its `src` kept as `data-pg-src`, and `pg_consent.js` starts it in place once the visitor agrees, no reload. Google Analytics in `get_page_content.php` is held this way, unless the site measures refusing visitors without cookies (`ga-cookieless-measurement.md`). Never print such a tag as a plain `<script src>`.
- `data-pg-consent-builtin` keeps the software's own held tags out of `pg_consent_page_services()`, so their cookies are listed in the catalogue by hand (`_ga, _ga_*`).
- A tag the site adds itself is held by its author (`data-pg-consent`, named with `data-pg-consent-name`); the notice lists it from the page. A video player (iframe) too: `cookie-consent-marked-players.md`.
- A tag marked `data-pg-consent` (analytics or marketing) but written to run (no `type="text/plain"`) is held by `pg_consent_hold_marked()` in `pg_consent_insert()`, as if its author had held it. Before PR #11461 it ran before any answer while the notice listed it as waiting. The category and name may be unquoted (`data-pg-consent=marketing`): listed either way.
- A held module keeps `data-pg-type="module"`, which `start()` restores (`cookie-consent-hunt.md`).
- A held tag inside an HTML comment (commented out, a conditional comment) is not listed: `pg_consent_page_services()` drops comments first, as the browser never runs it. Before PR #4577 the notice asked about such a service.
- The category is read in any case on both sides: the notice lowercases it, and `pg_consent.js` `start()` lowercases it and accepts only `analytics` or `marketing`. Before PR #4587 `data-pg-consent="Marketing"` was listed but never started, and `"constructor"` started without consent.

## Who writes the `pg_consent` cookie?
- Only `pg_consent.js` (value `1.a1.m0`, `SameSite=Lax`): `setcookie()` on PHP 7.1–7.2 cannot set `SameSite`. PHP only reads it, through `pg_consent_parse()` / `pg_consent_choices()`.

Related: docs/memory/platform/cookie-consent-notice.md
