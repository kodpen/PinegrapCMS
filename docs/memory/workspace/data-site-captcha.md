---
name: data-site-captcha
description: The captcha of a Data table's add from the site (#16078): when the Site access tab and the API may turn it on, the provider it needs, what start tells a page, pg_data.js captcha(element)
module: data_site
---

## Who is asked?
- A visitor not signed in, on an add, when the table's rules hold `captcha: true`. Members and staff are not asked; update and delete never.
- The server's side: `waf/data-rows-endpoint.md`.

## When may it be on?
- Only while Add is Everyone and the site has a provider. `pg_data_site_captcha_check($captcha, $levels, $provider)`, pure: `captcha:add` while Add is not Everyone (it would guard nothing), `captcha:provider` with none (every add would be refused). The tab's and the API's save both run it in `ws_wtable_site_save_check()`.
- `pg_data_site_captcha_provider()`: the form captcha's provider (Turnstile or hCaptcha, `waf/form-captcha-providers.md`) while the CAPTCHA switch of Site Settings is on, as only then the site's CSP lets its script load; '' otherwise. The built-in maths question is never offered: a page a developer writes cannot draw it.
- A provider removed later leaves the stored switch on and the add check fails closed; the tab then shows the switch off and disabled, and its next Save stores it off.

## Where is it set?
- Tab: the switch under Add (`data-site-access-tab.md`); the form's reading counts `site_captcha` only with Add at Everyone, so the hidden switch never refuses a save.
- API: `captcha` (bool) in the body of `POST /workspace/tables/{id}/site-access`, off when left out; refused 422 naming `captcha` (`data-site-access-api.md`).
- Before #16078 nothing set it: the tab had no control and the API kept what was stored.

## How does a page pass it?
- `start` answers `captcha: {provider, site_key, script}` to a visitor the table asks (`pg_data_rows_captcha_out()`, pure).
- `pg_data.js`: `start()` gives `captcha: true`; `captcha(element)` loads the provider's script once (`render=explicit&onload=`), draws its widget in the element and answers true, or false when none is asked. Each `add` then sends the widget's answer and resets the widget after, whatever the outcome (an answer is good for one add). `add(cells, {captcha})` gives a page's own answer instead.
- A refused answer rejects with the code `captcha` and the server's message.

## Tests?
- `tests/data_site_test.php` (the rule, the form's reading, the switch), `tests/data_site_api_test.php` (the body), `tests/data_rows_write_test.php` (start and add with the switch on), `tests/data_rows_script_test.php` (the widget drawn, sent and reset).

Related: docs/memory/workspace/data-site-access.md, docs/memory/waf/data-rows-endpoint.md, docs/memory/workspace/data-site-script.md
