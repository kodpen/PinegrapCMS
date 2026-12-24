---
name: cookie-returning-visitor
description: The returning-visitor cookie pg_ret: when it is sent (condition in use, analytics allowed), what a visitor without consent reads as, a browser that already carries it
module: page_audience, consent
---

## When is `pg_ret` sent?
- Only while something published holds the condition "Audience: returning visitor" (`__audience_returning`) and the visitor allowed analytics (always while the cookie notice is off). `pg_audience_returning_plan()` decides, `pg_audience_returning_touch()` acts.
- Decided (architect, 2026-12-23, #19024): recognising a browser for a year to show it other content is not strictly necessary, so it is an analytics cookie beside `software[number_of_visits]`. Before PR #19048 every site sent it with every page, before any answer, listed as necessary.
- It goes through `pg_consent_setcookie('analytics', …)`, so it is not HttpOnly: the notice's script must be able to delete it.
- The notice lists it only while the condition is in use.

## How does the site know the condition is in use?
- `pg_audience_returning_in_use()`: one reading in `data/cache/audience-returning.json`, kept under `config.page_cache_generation` and at most 10 minutes. Every write that changes what pages show raises that number, with the page cache off too (`page-cache-invalidation.md`), so no writer calls anything of its own.
- The Duplicate links of a page, a design and a common region are GET requests and raise nothing; a copy stands where its original does, so it never changes the answer.
- What counts: a page outside the Recycle Bin, the Drafts folder and archived folders; a draft a running experiment shows; a design's own tree drawn by a page without one; a shared component placed on such a page (also inside another component), drawing a common region, or shown by an enabled pop-up. A component placed nowhere does not count.
- A failed query or a reading in progress with no old answer reads as unknown: no cookie, no listing, the page is drawn.

## What does a visitor without consent read as?
- New, whatever cookie the browser carries (`pg_audience_returning_visitor()`, also behind `pg_preview_as_viewer()`).
- The session keeps the running visit only (`$_SESSION['software']['audience_visit']`), so a yes given in the middle of a visit counts it from its first page. An earlier visit in the same session is not remembered.
- That key is on the list of `pg_page_cache_session_anonymous()`; without it each later page of the visitor would bypass the page cache. A page that reads the condition stays personal by `pg_audience_cache_rule()`.

## What about a browser that carries the cookie from before?
- That one is HttpOnly, so the notice's script cannot delete it. Not answered: it is neither read nor deleted. Refused: the next page drawn deletes it. Allowed: the visits it knows go on, and the next page sends it again without HttpOnly.
- On a site that no longer uses the condition it is left to run out, unless analytics is refused.

## Tests?
- `tests/audience_returning_cookie_test.php`.

Related: docs/memory/designer/audience-conditions.md, docs/memory/platform/cookie-consent-new-cookies.md
