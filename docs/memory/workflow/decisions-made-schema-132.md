---
name: decisions-made-schema-132
description: Decisions made, schema part 132 (2026-12-27, owner): ws_profiles.assistant_past, the person's switch "Look in my past conversations", on by default
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-131.md`.

## Where is it kept whether assistants may look in a person's past conversations? (owner, 2026-12-27)
- `ws_profiles.assistant_past TINYINT UNSIGNED NOT NULL DEFAULT 1`: 1 on, 0 the person turned it off. Owner (2026-12-27): add it, on by default.
- Why on: the assistant looks only when the person's own line asks for something said before, and only in that person's conversations. Why a column: a lasting choice that holds for every assistant and device, so it is not kept in the session as "Read my plans" is.
- The same shape as `assistant_memory` (`decisions-made-schema-129.md`). The table came with 2026.4.4, a released version: one step of the open version with `install_add_column()`, run twice. A failed read is "off".
- What the switch does: `workspace/assistant-looks-in-the-past.md`.
