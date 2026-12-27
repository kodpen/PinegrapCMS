---
name: page-cache-consent-answer
description: A visitor who answered the cookie notice gets the kept page: one copy, drawn as unanswered; the head's line and pg_consent.js read the answer's cookie
module: page_cache, consent
---

## Does an answer to the cookie notice end the page cache for a visitor?
- No (FC11). Before, the gate and the router refused every request with the `pg_consent` cookie, and the notice is on by default: whoever answered it got no kept page again.
- While the page cache is on (`pg_consent_drawn_for_all()`) a page is drawn the same for every answer, one copy for all, and the browser reads the cookie. With it off the page is drawn for the visitor as before.

## What in a page depends on the answer?
- Three places, all asking `pg_consent_drawn_choices()` / `pg_consent_drawn_allows()`, which know no answer while the page is drawn for all: the Consent Mode default, the held video players, the software's Google tag. A new thing printed by the answer asks them too, never `pg_consent_choices()`.
- What the server decides itself keeps the visitor's answer (`pg_consent_choices()`, `pg_consent_allows()`): cookies, the visitor journey, ad conversions, the anonymous counts, returning visitors.

## Why does the line in the head read the cookie itself?
- A Google tag the site added by hand runs at once. The update of `pg_consent.js` (deferred) comes after it, so from one copy it would first hear "denied" from a visitor who said yes. `pg_consent_mode_script($choices, true)` reads the cookie by the rules of `pg_consent_parse()`; the states come from `pg_consent_mode_states()` alone.
- Staff who act as a customer get the fixed "denied" line, as before.

## What did the session need?
- A yes to marketing keeps the visitor journey in `software.lead_journey`, a list. It counts as anonymous now (`$allowed_lists` in `pg_page_cache_session_anonymous()`): no page prints it. Without that "Accept all" set `pg_nc` with its first page and every later one was drawn.
- `page_view.php` moves the returning visitor's cookie (`pg_ret`) on for a visit answered from a copy; the page would have done it.

## What about Back in the browser?
- A kept page may lie in the browser's own cache with its scripts running. `pg_consent.js` compares the cookie at `pageshow`: a category withdrawn meanwhile loads the page anew, one allowed meanwhile starts.

## How was it tried?
- The 57 starter sites, 2,197 addresses, a whole visit with its cookies and beacons: 1,155 pages from the cache after each answer (none, both refused, statistics alone, both allowed), the figure without an answer; 0 before.
- Chromium at 360 and 1,280 px, four answers, cookieless measurement off and on, with a held script, a script written to run, a YouTube player, the software's Google tag and one added by hand: a refused category starts nothing, an allowed one starts in the same load, the notice shows in no frame, a changed answer holds on the next page and after Back.
- A copy first drawn for a visitor who allowed everything is letter for letter the one drawn without an answer.

Tests: `tests/page_cache_consent_test.php`. Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/cookie-consent-notice.md, docs/memory/platform/cookie-consent-held-players.md
