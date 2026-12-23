---
name: cookie-returning-visitor
description: The returning-visitor cookie pg_ret: when it is sent (condition in use, analytics allowed), what a visitor without consent reads as, a browser that already carries it
module: page_audience, consent
---

## When is `pg_ret` sent?
- Only while something published holds the condition "Audience: returning visitor" (`__audience_returning`), and only when the visitor allowed analytics (always while the cookie notice is switched off).
- Recognising a browser for a year to show it other content is not strictly necessary, so it is an analytics cookie beside `software[number_of_visits]` (`cookie-consent-new-cookies.md`).

## What does a visitor without consent read as?
- New. The running visit's value is kept in the session only, so nothing changes during the visit.

Related: docs/memory/designer/audience-conditions.md, docs/memory/platform/cookie-consent-new-cookies.md
