---
name: decisions-made-product-138
description: Decisions made, product part 138 (2026-12-01): a page that carries several lists announces a feed for each list under the list's own name; its ?rss=true address keeps answering as before
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-137.md`.

## Which feeds does a page with several lists announce? (owner, 2026-12-01, agent channel poll 19, message 277)
- Before: a page announced one feed, built from one widget: a record widget before a form list, a form list before a catalog list, a catalog list before a product, and of two lists the first. On dev.pinegrap.com the home page carried a rooms list and a journal list, and its feed gave the rooms only.
- How it came up: the owner's request of 2026-12-01 to check how several system widgets on one page behave.
- The question, with what it leaves alone: whether such a page announces each list's feed under the list's name; the page's `?rss=true` address not changed. The other way offered: the first list only, as it is.
- Owner: "Her listenin akışı".
- Decided: a page announces one feed for each public list it carries (form lists and catalog lists), each named after its list. A person who gives a feed reader the page's address is offered every one of them.
- Not changed: `?rss=true` on the page answers with the same items and guids as before; a list that is not public or is filtered by the viewer has no feed; a teaser stays a teaser (`decisions-made-product-109.md`).
- Running sites: a page with one list announces what it announced; a page with several gains the further `<link rel="alternate">` lines.
- Plan: structured-data-feed-quality, step RF4.

Related: docs/memory/workflow/decisions-made-product-137.md, docs/memory/workflow/decisions-made-product-109.md, docs/memory/designer/catalog-rss-structured-data.md
