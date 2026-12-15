---
name: decisions-made-schema-72
description: Decisions list, schema part 72 (2026-12-15): one integer column on ws_channels for the line a talk with an assistant is compressed up to
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-71.md`.

## Where is a talk's Compress mark kept? (owner, 2026-12-15, agent channel poll message 2510)
- In a column. He chose "Sütun eklensin"; not chosen: a small file a talk under `data/`.
- Asked for plan `assistant-talk`, step AT3 (`plans/assistant-talk-memory.md`): Compress makes every turn up to a line one line each, and the mark is that line. `decisions-made-schema-67.md` said a further column for the talk is asked again; its two columns hold which assistant and the automatic size, neither a line.
- What the answer covers: one unsigned integer column on `ws_channels`, not null, default 0, the id of the last message whose turns are told as lines; 0 means never compressed. Added in a 2026.11.0 migration step of its own with `install_add_column()`, run twice on a dev database. No data update; nothing released is changed or dropped.
- The column's name is the PR's own call; the PR body names the `[SCHEME]` item.
- Why a column: the mark is read with the talk's row on every request, beside the talk's other values; a file a talk would be one more read a request and outside what the database's backup carries.
