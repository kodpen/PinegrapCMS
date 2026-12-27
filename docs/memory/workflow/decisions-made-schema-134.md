---
name: decisions-made-schema-134
description: Decisions made, schema part 134 (2026-12-27): the Site keeper's three click counts are three new values of page_click_daily.kind, no table of their own
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-133.md`.

## Where do the keeper's three click counts live? (owner, 2026-12-27, poll, message 11252)
- In today's click table. He chose "Bugünkü tıklama tablosuna, üç yeni satır türü": three new values of `page_click_daily.kind`, for a rage click, a dead click and a form left unfinished.
- No table and no column of their own. The values are added by one step of the open version, with the idempotent helpers, run twice.
- They keep the rules of "Clicks and scroll": off until a person turns the switch on, nothing about the visitor (a field's name, never its value), kept 400 days.
- The step that reads them (SK18) starts once the step it builds on (FJ5c) has landed.
- Any further table, column or value for it is asked of the owner first.

Related: docs/memory/workflow/decisions-made-schema-133.md, docs/memory/plans/site-keeper-steps.md
