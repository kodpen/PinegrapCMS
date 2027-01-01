---
name: decisions-made-schema-149
description: Decisions made, schema part 149 (2027-01-01, owner poll 708): the application connected by sign-in that wrote a Workspace note, ws_notes.updated_via_client_id and ws_note_versions.via_client_id
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-148.md`.

## Does a note's history name an application connected by sign-in? (owner, 2027-01-01, poll 708, message 14638)
- Asked: may two small fields be added so that the note's history names the application, old notes staying as they are and nothing written backwards?
- Owner: "Ekle". The application's name is seen in the note's history and on the note's card; it comes out with this version.
- Before: an application with a key was kept since 11.0.257 (`decisions-made-schema-37.md`), one a person connected by sign-in counted as that person, so the history named the person alone.
- Architect (2027-01-01): `ws_notes.updated_via_client_id` and `ws_note_versions.via_client_id`, both INT UNSIGNED NOT NULL DEFAULT 0, one step of 2026.11.0 (11.0.472), no backfill. 0 is a person's own save or an application with a key.
- Architect: the name is seen on the note card, in the version list and in the API's `changed_by`; a deleted application reads as it does in messages.
- Built as `workspace/workspace-note-changed-by-app.md` says.

Related: docs/memory/workflow/decisions-made-schema-37.md, docs/memory/workflow/decisions-made-schema-131.md, docs/memory/workspace/workspace-note-changed-by-app.md
