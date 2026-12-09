---
name: decisions-made-product-194
description: Decisions made, product part 194 (2026-12-08): a site may let Google Analytics measure visitors who refuse statistics cookies, without cookies; a switch that is off by default
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-193.md`.

## May Google Analytics measure a visitor who refused statistics cookies? (owner, 2026-12-08, said to the architect)
- Before: the Google tag is held until the visitor allows statistics; a refusing visitor sends Google nothing and is missing from Google Analytics.
- Why asked: Owner (2026-12-08): "Google analistik veri toplamıyoruz ya, bir şey duydum ... kişisel veri toplamadan ziyaretçi bilgilerini toplayan Google servisi varmış sanırım, o neydi araştırsana". What he had heard of is Google's advanced consent mode: the tag runs with no cookie and sends pings without an identifier, from which GA4 may model users and sessions.
- The architect proposed a site setting, off by default, that the site turns on itself and that says what is sent. Owner (2026-12-08): "Planlayalım önerin yerinde".
- Decided: a switch on the Google Analytics connection, off by default. While on, a refusing visitor's page runs the tag under denied consent: no cookie, but the request reaches Google with the IP address and browser details. The cookie notice tells the visitor so.
- Why off by default: a running site's notice promises that refusing sends Google nothing; the pings are not free of personal data, as the IP address travels; no regulator's ruling on them was found.
- Not chosen: on by default; leaving things as they are.
- The architect's part: the purchase event goes with the unheld tag, as it names no person (`decisions-made-product-87.md`); a page without `<head>` keeps the hold; turning the switch writes an activity log line; no schema change (`config_text`).
- For running sites: nothing changes until the site turns the switch on.
- Built in PR #14688: `platform/ga-cookieless-measurement.md`.

Related: docs/memory/platform/ga-cookieless-measurement.md, docs/memory/platform/cookie-consent-notice.md, docs/memory/platform/cookie-consent-new-cookies.md, docs/memory/ui/connections-google-analytics-page.md, docs/memory/workflow/decisions-made-product-87.md
