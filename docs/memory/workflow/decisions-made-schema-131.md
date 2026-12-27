---
name: decisions-made-schema-131
description: Decisions made, schema part 131 (2026-12-26, architect): ws_task_notes.via_client_id, so a note written through a connection names that connection
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-130.md`.

## Where does a task's note keep the connection it was written through? (architect, 2026-12-26)
- `ws_task_notes.via_client_id INT UNSIGNED NOT NULL DEFAULT 0`: the connection (OAuth client) a note was written through, 0 a note written in the panel or with a key. The same column and meaning as `ws_messages.via_client_id` of the open version.
- Why: a note written for a person by a connected assistant read as that person's own; with the column the note says through which connection it came, and the routes that write a note are open to a connection.
- The table came with 2026.4.4, a released version: one step of the open version with `install_add_column()`, run twice; it takes the next free number at its merge. Notes written before it keep 0.
- Not chosen: the connection's name copied into the note (a renamed connection would read two ways).
- Told to the owner the same day; none of this part is an owner decision.
