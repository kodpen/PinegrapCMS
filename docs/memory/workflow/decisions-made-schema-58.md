---
name: decisions-made-schema-58
description: Decisions made, schema part 58 (2026-11-29): no table for the panel's replies to a form submission; a reply is a row of comments, kept apart by rules
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-57.md`.

## Does a panel reply to a form submission get a table of its own? (owner, 2026-11-29, agent channel poll 270, message 15631)
- Asked, as promised under poll 266 (`decisions-made-product-123.md`): a table `form_reply` (which submission, who wrote, which address, the text, when). The reason given: more than a hundred queries read `comments`, and a private reply must show in none of them.
- Owner: "bence iyi bir planlama ve kurallarla yorum tablosuna yazılsın, sadece 2. bir yorum tutucu için boşuna yeni tablo açmayalım."
- Decided: no table. A reply written in the panel is a row of `comments` in the submission's thread, and rules keep it out of the site and out of the lists of comments.
- Nothing is added to the schema for it: no column either, and `comments.kind` keeps its three kinds.
- Running sites: no row changes and no step runs; a site has no reply until somebody writes one.

## What are the architect's readings, not his words?
- The rules: a reply is the row without a page (`page_id` 0), one function writes it, and each reader of `comments` is sorted into "never meets it", "leaves it out" or "meets it on purpose", with a test that fails on a reader not yet sorted. Written in `plans/form-reply-rules.md`; the plan: `plans/form-reply.md`.
- The address a reply went to is not kept: `comments` has no column for it, and the screen shows the submission's address.

Related: docs/memory/workflow/decisions-made-product-123.md, docs/memory/plans/form-reply.md, docs/memory/data/comments-table.md
