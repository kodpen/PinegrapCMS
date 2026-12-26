---
name: decisions-made-schema-111
description: Decisions made, schema part 111 (2026-12-25, architect under the rule of poll 468): the base of a campaign profile's schedule becomes plain text
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-110.md`.

## May the base of a campaign profile's schedule become plain text? (architect, 2026-12-25, under owner poll 468)
- Yes. `email_campaign_profiles.schedule_base` was `enum('action','calendar_event_start_time')` and needs the value for an event's end (`decisions-made-product-348.md`). By the owner's rule of 2026-12-24 (`decisions-made-schema-95.md`) such a column turns to plain text on the architect's word.
- It becomes `VARCHAR(40) NOT NULL DEFAULT 'action'`, collation kept; the step is skipped where the column is no ENUM any more and writes no row. A released version made the column, so no creating step of the open version changes.
- With it, as `decisions-made-schema-96.md` asks: every earlier step that adds a value to this ENUM first asks whether it still is one; every place that reads the column's type to know whether an upgrade ran takes `varchar(` as a yes; the form refuses an unknown base; one function lists the bases for the form, the import and the API.
- It adds no column, so it takes a free place between two turns on the migration file, marked in the agent channel.

Related: docs/memory/workflow/decisions-made-schema-95.md, docs/memory/workflow/decisions-made-schema-96.md
