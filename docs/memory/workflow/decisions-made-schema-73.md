---
name: decisions-made-schema-73
description: Decisions list, schema part 73 (2026-12-15): one column on config for the largest context a person may set for an assistant talk; 0 means the assistant's own ceiling
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-72.md`.

## Where is the site's largest context for a talk kept? (owner, 2026-12-15, agent channel poll message 2642)
- In a column. He chose "Sütun eklensin"; not chosen: no field, so that a site could set no ceiling of its own.
- Asked for plan `assistant-talk`, step AT11 (`plans/assistant-talk-use.md`): Site Settings › Assistants and agents › "Use by person" has the field "Largest context a person may set". `decisions-made-schema-67.md` and `-72.md` cover the talk's own columns, not a site setting.
- What the answer covers: one unsigned integer column on `config`, not null, default 0; 0 means the assistant's own ceiling. Added in a 2026.11.0 migration step of its own with `install_add_column()`, run twice on a dev database. No data update, no index; nothing released is changed or dropped.
- The column's name is the PR's own call; the PR body names the `[SCHEME]` item.
- Why a column: every other site setting is a column of `config`, read with the row the request already has, and carried by the database's backup.
- The value is the site's ceiling `ws_talk_limit_view()` takes: a person's higher limit is cut to it and told so (`plans/assistant-talk-memory.md`).
