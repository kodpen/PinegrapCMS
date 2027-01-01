---
name: workspace-note-changed-by-app
description: The application that changed a Workspace note, with a key (11.0.257) or connected by sign-in (11.0.472): columns, doors, "Changed by @handle via X", the API's changed_by
---

## What is kept?
- `ws_notes.updated_app_id` and `ws_note_versions.app_id`, INT UNSIGNED NOT NULL DEFAULT 0 (11.0.257). 0 means a person saved; existing rows stay 0. Columns bind: `workflow/decisions-made-schema-37.md` (poll 180).
- Why: an application's key acts for a person, so `updated_by` alone named that person for every agent.
- `ws_notes.updated_via_client_id` and `ws_note_versions.via_client_id`, the same type: the `oauth_clients` id of an application a person connected by sign-in, which writes in the person's name (`upgrade_2026_11_0_ws_note_via()`, 11.0.472; `workflow/decisions-made-schema-149.md`, PR #24284). No backfill: older notes name the person.
- Readers probe `ws_note_app_ready()` and `ws_note_via_ready()` (both columns each) before naming them: files land before the step runs.

## Who writes the application?
- `ws_note_save()` writes `updated_app_id = ws_note_saver_app($data)` on a new note and on every change, beside `updated_by`. `updated_via_client_id = ws_note_saver_via($data)` the same way; one of the two is 0.
- Both come only from the API's `ws_api_message_writer()`: create, update, a channel's note (`ws_note_channel_write()`), "Copy to my notes" (`ws_note_copy_mine()`) and messages forwarded into a note (`ws_forward_to_note()`), and so the MCP tools over them. A person's own device gives 0 and 0.
- A note made from a message, an import (Word too) and a put back in the panel are a person's: 0.
- The panel's `ws_note_save` action builds `$data` from a fixed field list, so a screen can never name an application.
- `ws_note_claude_deliver()` sets both to 0.
- `ws_note_version_keep()` stores the kept state with the `updated_app_id` it had, and keeps a version when the application or the connection changes, as it does when the person changes (`note-version-put-back.md`).

## How is it shown?
- `ws_notes_present()` (so the card map `ws_note_cards_map()` too) gives `updated_app` (`ws_app_sender()`, null for a person) and `changed_by`, the words "Changed by @handle" (`ws_note_changed_by_words()` over `ws_note_changer()`): a person by `@username`, an application by its name (it has no handle).
- Through a connection the person is named with it, as a message's notices do: "Changed by @ada via ChatGPT" (`ws_note_changer_name()`, `ws_note_via_name()`; `updated_via` in the note's answer). A connection deleted since reads "OAuth connection".
- `ws_note_versions()` gives `app` and `changed_by` per version.
- API: `changed_by` (`WorkspaceMessageSender?`, `ws_api_note_changer()`) on a message's `note_card` and on `WorkspaceNote`; user_id null with app_id for an application with a key; through a connection user_id is the person's and `name` is "Ada via ChatGPT" (the shape has no field for a connection). `updated_by` stays the person.
- The channel card's foot (`workspace_channel_notes.js` `changedWords()`) draws `changed_by`, then ` · ` and the time; nothing when it is empty.
- The card's Versions drawer (`versionWho()`) and the notes screen's version list (`startNotes()` in `workspace.js`) draw each version's `changed_by`; the drawer says "Person" when it is empty, the list draws no line.
- The notes screen's head ("Last changed by"), its reading window and its "changed meanwhile" toast, the print page and what an assistant reads of a note take `changer`, the same name without the handle.
- On a phone the card's foot wraps, and so do the names in both version lists: cut short, the application's name was the part lost. The one-line row of the Notes tab and the notes screen's head stay cut, the head whole in its tooltip.

## What was left?
- `GET /workspace/notes/{id}/versions` gives `saved_by`, the person, alone; it never named an application with a key either.
- Tests: `tests/workspace_note_app_test.php`.

Related: docs/memory/workspace/workspace-note-changed-meanwhile.md
