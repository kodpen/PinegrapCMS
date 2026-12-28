---
name: page-messages-shown-once
description: "A Messages element on the page itself shows a message once; a classic form region does not repeat it; a page showing messages is never kept by the page cache (#22508)"
module: designer_messages
---

## How long does a message stay in the element?
- One view. The placeholder is filled before the regions are drawn, and a form of the same page still needs its marks and typed values, so nothing is taken away there: `pg_messages_shown_note()` remembers the form entries printed, `pg_messages_shown_take()` takes those messages out when the request ends.
- Taken: the fields' error marks and sentences, the notices, the warnings that were printed. Typed values stay; a message that came up later in the request stays. A form left with nothing goes from the session, or the visit would stay out of the page cache.
- Not used up when the visitor does not see the answer: a HEAD request, a prefetch, a redirect (`pg_messages_draw_seen()`). An e-mail, the Preview, the SEO pass and the search index are not filled at all.
- Symptom otherwise: an error of a form the page does not draw stood on every view of the visit (tried on a sandbox, 2026-12-28).

## Does a classic form region repeat them?
- No. `output_errors()`, `output_notices()` and `get_warnings()` of `liveform` leave out what the element printed in this request (`pg_messages_not_shown()`); the red fields and their inline sentences stay. What a region finds while it draws is printed by the region.
- Architect (2026-12-28): both as `widget-own-boxes-once.md` has it for the widgets.

## How do the element and the page cache meet?
- The answer that shows messages is marked `pg_page_cache_personal('messages')`: it is not kept even when a region emptied the session's forms while drawing.
- A visitor with a message waiting carries the marker cookie, so the router does not answer from a kept page.
- Trying it: headless Chrome and curl are crawlers to the cache (`personal_crawler`); send a browser's User-Agent.

Test: `tests/page_messages_shown_test.php`. Related: docs/memory/designer/messages-node-settings.md, docs/memory/designer/widget-own-boxes-once.md
