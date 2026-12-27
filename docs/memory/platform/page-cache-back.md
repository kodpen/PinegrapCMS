---
name: page-cache-back
description: Back to a kept page after Add to Cart, sign-in or a currency choice loads it anew: the values 1 and 2 of pg_nc, the pageshow script in every kept page, what stays with its typed form
module: page_cache
---

## What went wrong?
- A kept page is `public, max-age=0`, so the browser holds it in its back/forward cache and its HTTP cache; a drawn page is `no-store`. After Add to Cart, Back showed the page with an empty cart; after a sign-in it still said "Log In".

## What is the rule?
- Every kept page carries a short script (`pg_page_cache_back_inject()`), with or without a form and whatever `page_cache_forms` says. On `pageshow` from Back or Forward it reads `pg_nc`: 1 loads the page anew, 2 or none leaves it as it was, what was typed included. Nothing is asked of the server.
- Both ways back are met: `persisted`, and a navigation of type `back_forward`, which takes the page from the HTTP cache. A page opened or loaded again never reloads itself: a proxy that ignores `pg_nc` would send it round for ever.

## What does pg_nc say?
- `pg_page_cache_session_mark()`: none for an anonymous session; 1 when the visit's pages look different (cart, sign-in, currency, any key added later); 2 when only a form was sent or a message waits. Nothing about the person.
- 2 exists for a sent form: loading anew would lose the answers the browser still shows and the drawing's key, by which the same form sent twice is known (`form_sent_once.php`). A new session key a form leaves goes into that list.
- It is not HttpOnly any more, as the script reads it. Changing it gains nobody anything: without it a browser gets the copies everybody gets.
- The mark keeps no visit off the kept pages that was not off them before: it is set and cleared by the same rule as ever, only its value is new.
- One mark is enough, no counter: a kept page is always drawn for an anonymous visit, so what matters is whether the visit still is one. After signing out the kept page is right again.

## And the cookie notice?
- `pg_consent.js` does the same for its own cookie (`page-cache-consent-answer.md`): it compares the answer with the one the page was started with and loads anew only when something was withdrawn.

## How is it tried?
- Playwright starts Chromium with the back/forward cache off: `ignoreDefaultArgs: ['--disable-back-forward-cache']`. `page.route()` switches the HTTP cache off, so outside hosts are shut out with `--host-resolver-rules`.

Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-cache-proxy-rules.md
