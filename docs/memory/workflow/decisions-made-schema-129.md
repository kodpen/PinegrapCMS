---
name: decisions-made-schema-129
description: Decisions made, schema part 129 (2026-12-26, owner's plan, architect's columns): ws_channel_memory.user_id and written_via in the table's CREATE, ws_profiles.assistant_memory
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-128.md`.

## Which columns do the three kinds of memory need? (architect, 2026-12-26, for `workspace/assistant-memory-overview.md`)
- `ws_channel_memory.user_id INT UNSIGNED NOT NULL DEFAULT 0` with `KEY idx_user (user_id, pinned, updated_at)`: set, the record is that person's own and its `channel_id` is 0; both 0, it is the general memory.
- `ws_channel_memory.written_via VARCHAR(16) NOT NULL DEFAULT ''`: '' a person or an application wrote it themselves, else the assistant that wrote it for the author (`pinegrap_ai`, `claude`, `model`). `author_*` and `updated_by_*` keep naming the person or the application.
- `ws_profiles.assistant_memory TINYINT UNSIGNED NOT NULL DEFAULT 1`: the person's switch "Use my memory". A lasting choice, so it is not kept in the session as "Read my plans" is.
- The owner agreed to the plan with one column named; the second and third are the architect's and were told to him the same day.

## How are they written into the migration? (owner, 2026-12-26)
- `ws_channel_memory` is a table of the open version: its two columns and the key stand in its CREATE, and one catch-up step adds them with the idempotent helpers where the earlier shape ran; run twice. `ws_profiles` came with 2026.4.4, a released version: its column is added by the same step and nowhere else. No table is dropped, renamed or made a second time: a site's stored channel and general memory stays in place (`decisions-made-product-405.md`).
- The step takes the next free number at its merge.
