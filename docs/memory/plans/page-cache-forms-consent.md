---
name: page-cache-forms-consent
description: Plan page-cache-forms, FC11: a visitor who answered the cookie notice gets the kept copy; the notice's script does the rest; what the trial showed, what is built, the four browser tests
module: page_cache, consent
---

## Why?
- The gate and the router refuse every request that carries the notice's cookie (`consent`). The notice is on by default, so once it is answered a visitor gets no kept page: 0 of 2,197 on the starter sites.
- Decided (architect, 2026-12-26): it comes with this plan, before the release.

## One copy, or one an answer? (trial, 2026-12-26)
- One copy. The page is drawn as for a visitor who has not answered, and `pg_consent.js` reads the cookie, as it does right after an answer.
- In Chromium on Store, answers no/no, statistics, marketing and both, with the software's Google tag, a held marketing script, an analytics script written to run and a YouTube player: from the copy each answer started exactly what it starts today, in one load.
- One thing the script cannot do in time: the Consent Mode default in the head is printed by the server. A Google tag the site added by hand heard "denied" from the copy, though statistics were allowed, and "granted" today. With the head's line reading the cookie itself it heard the same as today.

## How many pages does it give?
- For a visitor who answered, on the 2,197 addresses: 0 today, 1,155 with FC11 alone, 2,175 with FC2 to FC5 as well, the same as for a visitor without an answer.

## What is built?
- `consent.php`: three places draw as unanswered whatever the cookie says: the head's default, the held players, the software's Google tag (`get_page_content.php`). The head's inline line reads the cookie, by the map of `pg_consent_mode_states()`, one source for both.
- What decides on the server keeps the real answer: `pg_consent_setcookie()`, the counts, the journey, ad conversions, "returning visitor" conditions. A test lists both kinds.
- `page_cache.php`: `consent` leaves the gate and the router's check. The page is drawn the same whether or not the setting for forms is on. Staff and a session acting as a customer are drawn as today.
- `pg_consent.js`: on `pageshow` from the back/forward cache it compares the cookie with the one the page was started with, and loads the page anew when something was withdrawn. Kept pages may be held by that cache; drawn ones never were.
- The proxy guide needs no new rule: a proxy already answered these visitors from its copy.

## Which tests come first? (each tried in a browser on a sandbox)
- (a) A refused category starts nothing from a copy, not even once: scripts, a script written to run, players. Trial: held.
- (b) What was allowed starts without a second load. Trial: held.
- A test of its own: the head's line reads the answer's cookie, so a Google tag added by hand hears "granted" at its first command where statistics are allowed, never "denied" first. Trial: held with the line, not without it.
- (c) The notice does not flash for a visitor who answered, at 360 and 1,280 px. Trial: shown in no frame.
- (d) A withdrawn or changed answer holds on the very next page, also one opened with Back. Trial: held on the next page; Back from the browser's own cache was not tried.
- A copy first drawn for a visitor who allowed everything is letter for letter the one drawn for a visitor without an answer.
- With cookieless measurement on (`ga-cookieless-measurement.md`), the same four.
