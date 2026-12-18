---
name: decisions-made-product-249
description: Decisions made, product part 249 (2026-12-18): a page experiment's view and page goal count when the page is shown, not on a browser's prefetch request (#16197)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-248.md`.

## Does a browser's prefetch request count a page experiment's view or its page goal? (architect, 2026-12-18, agent channel message 3422)
- No. A request the browser marks as fetched ahead (`Sec-Purpose`, `Purpose`, `X-Purpose` or `X-Moz` holding `prefetch`) counts neither the experiment page's view nor an "Another page is reached" goal when the page is drawn. Both count when the page is shown.
- How: the drawn answer carries a signed beacon as a page cache copy does, but for the experiment only. Its payload holds the page, the experiment and variant the page served if any, and a mark; `page_view.php` counts the view and the page goal from it and stops before visitor tracking and the record view.
- The beacon is written only when there is something to count: the request joined an experiment on the page, or the visitor holds a `pg_exp` bucket. With an empty signing key no beacon can be written, and the figures count at draw as before.
- The beacon's script waits while `document.prerendering` is true, in a page cache copy too: an address bar guess or an operator's own rules prerender a page under the same request header.
- The copy stored in the page cache carries only its usual beacon, never both.

## What stays as it was?
- The page view and session of a prefetch request are counted at draw (#3184, `decisions-made-product-4.md`).
- A prefetch request still draws the bucket and sends its cookie: the answer's body is that variant's.
- A page answered from the page cache already counted these figures by its beacon when shown; the drawn answer now follows it.

## Why, and what was not chosen?
- Issue #16197, found in the A/B experiments bug hunt: a visitor who pointed at a menu link to the goal page was counted as converted though the page never opened. A variant that moves that link gets a different number of such fetches, so the comparison leaned toward one version.
- Not chosen: skipping the count on a prefetch with nothing in its place. The Speculation Rules block is on by default, nearly every menu click in a Chromium browser follows a 200 ms hover, and a followed prefetch makes no second request, so most real conversions would go uncounted.
- Not chosen: leaving an experiment's goal pages out of the block. It covers only that block (not `link rel=prefetch` or the address bar), leaves the view count as it is and costs a query on every drawn page.
- Read from the code (`get_page.php`, `page_view.php`, `pg_page_cache_store_page()`) and memory; no prefetch request was sent from a browser.
- Built by the PR that fixes #16197. Until it lands, `visitors/experiment-goals.md` describes the counting at draw.

Related: docs/memory/workflow/decisions-made-product-248.md, docs/memory/workflow/decisions-made-product-4.md, docs/memory/visitors/experiment-goals.md, docs/memory/platform/speculation-prefetch.md
