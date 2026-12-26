---
name: page-cache-forms-rules
description: Plan page-cache-forms, the rules every step keeps: the address that hands out a form's values, when it is asked, no scripts, Back and second tabs, the CAPTCHA that arrives later
---

## Which address hands the values out?
- `form_values.php` in the software folder. POST only, `Cache-Control: private, no-store`, `X-Robots-Tag: noindex`, JSON. Asked with the page's forms, all in one call, at most ten: `cart` or `form:<page id>`, digits checked.
- It answers the session's token and, for each site form, a fresh `pg_form_issued`, a `pg_form_drawing` and the CAPTCHA (none, or the question's text and key, in the page's language).
- The page's own request: `Sec-Fetch-Site`, where the browser sends it, is `same-origin`; else the `Origin` names the host and port this request came to (the rule of `pg_consent_answer_same_origin()`, made one shared function). Else 403, no value, no CORS header.
- That one host counts and no other: not the site's second name, not a subdomain, not another site of the same installation. A request without either header is refused.
- Limit: a bucket of its own like the beacons' (`waf-beacon-bucket.md`), 240 a minute an address, as a school shares one. Over it 429, and the form goes the way without scripts. It never spends the sensitive allowance.
- A bot that calls it costs 5 ms, 15 queries and one session; a drawn page costs 19 to 34 ms, 65 to 101 queries and a session. Crawlers do not POST.

## When is it asked?
- At the first touch of a form: focus, pointer down or a changed field in it, or on a button that names it. Never at load or when it scrolls into view: a footer form is on every page, and a reader needs no session for it.
- One call fills every form of the page. The values count for 10 minutes; a later press asks again.
- A press before they came is held after the form's own validation, the line of `pg_send_once.js` says it is being sent, then `requestSubmit()` with the same button. A site form is not sent within 3 seconds of its values: the script waits, or a one-field form would be refused as too fast.

## What about Back, a page left open, a second tab, a proxy?
- `pageshow` from the back/forward cache and a tab shown again make the values old. The boxes carry `autocomplete="off"`, so a browser does not fill in a spent question.
- The script keeps the drawing's key in `history.state`, where `pg_cf_drawing_field()` puts it, or a form sent again after Back is not known.
- Open overnight: the first press fetches new values, where today it is refused. A question that ran out (one hour) is asked anew.
- Tabs share the token; each has its own question, 20 at once as today.
- A proxy keeps the page and passes the software folder (`page-cache-proxy-rules.md`).

## What does a visitor without scripts get?
- The form sends. A post from the site's own page with an empty token and the copy's mark `pg_kept` changes nothing: what was typed is kept (`pg_upgrade_keep_post()`, no password or card), the page is drawn fresh with it, the token and the question, and says "One more step: answer the question and press the button again." A chosen file is chosen again.
- Any other post without a token is refused as today. The same way serves a script whose call failed.
- The CAPTCHA's place says in `<noscript>` that the question comes after the button. A provider's check needs scripts, as today.

## How is a CAPTCHA that arrives later drawn?
- By `get_captcha_fields()` as today, so its look and right-to-left are today's. In the copy the question is a sentence, "The question appears when you start filling in the form.", and the answer box is read-only (a disabled one takes no touch). Same height, no layout shift: without its place reserved the trial moved a page by 0.016.
- Arriving it is not announced. A press without an answer puts the focus into the box, whose label is the question; a changed question says so in a `role="status"` line.
- Turnstile and hCaptcha hold nothing of a visitor: their box stays in the copy.
