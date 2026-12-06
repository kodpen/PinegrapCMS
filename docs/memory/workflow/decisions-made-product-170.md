---
name: decisions-made-product-170
description: Decisions made, product part 170 (2026-12-06): the architect on three bug issues: a search term's capital I, the coordinator's Pause of a volunteer, a waiting volunteer who fits later
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-169.md`. The part after, of the same day: `decisions-made-product-171.md`.
- These are the architect's, each a technical choice or the reach of a rule memory already holds; none was asked of the owner.

## How does a site search term read a capital I? (architect, 2026-12-06, agent channel message 745, #13804)
- Found: `pg_site_search_term()` lower-cased `I` to `i` on every site, so "IŞIK" was counted as "işik" beside "ışık" and one word's counts were split.
- Decided: the term takes the language of the page searched on. On a Turkish page `I` becomes `ı` and `İ` becomes `i`; elsewhere as before.
- Not chosen: folding i, I, ı and İ into one key as the catalog search does (`data/catalog-search-turkish-i.md`). There folding only adds matches; here the term is shown and a promote line is made from it, so it stays a spelling a person typed.
- Days already stored are not rewritten: the table is new in 2026.11.0.

## Does the coordinator's Pause free a volunteer's coming places? (architect, 2026-12-06, agent channel message 745, #13805)
- Found: the volunteer's own Pause and Mark as left gave the coming places up; the coordinator's Pause kept them. The paused volunteer was still reminded and could not check in (the check-in reads active volunteers), and the waitlist never moved.
- Decided: it frees them by the same helper after the move (`core/volunteer-self-move.md`), and its confirm says so. "Paused" means one thing whoever pressed it.
- Not chosen: keeping the places and letting a paused volunteer check in; it would undo what "paused" stops (calls, the check-in).

## When does a waiting volunteer who comes to fit later get a free place? (architect, 2026-12-06, agent channel message 745, #13806)
- Found: the waitlist pass ran only when a signed place was given up. A waiting volunteer it passed over as not fitting (busy at that hour, a document out of date) stayed waiting beside a free place, and a newcomer could take it first.
- The rule stays: a free place goes to the first waiting volunteer who fits (`core/volunteer-shift-rules.md`).
- Decided, the pass runs in three places: at Sign up under the shift's lock, before a newcomer takes a free place; after a volunteer's own place is given up, for the roles that volunteer waits on; in the general job's volunteer pass, for every coming shift with a free place and a waiting row.
- Not chosen: a "Sign up" button for the waiting volunteer (the place would wait for a press), a pass on every view of the page (a write on a read).

## What do they change for running sites?
- Nothing stored. All three parts are new in 2026.11.0, the open version.

Related: docs/memory/workflow/decisions-made.md, docs/memory/visitors/site-search-rollup.md, docs/memory/core/volunteer-self-move.md, docs/memory/core/volunteer-signup.md
