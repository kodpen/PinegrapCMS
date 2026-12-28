---
name: assistant-my-memory
description: "My memory" in the head of every assistant window, the switch "Use my memory" on the Memory screen's tab Mine, "Paused", the address of a record, how an open Memory screen follows an assistant
module: assistant_panel
---

## Where does an assistant window open the person's memory?
- One link, "My memory" (`pgAssistantMemory.attach()`, `pg_assistant_memory.js`), from what the server says of the person (`ws_my_memory_view()`, `includes/workspace/assistant_my_memory.php`), whichever assistant is asked.
- The Assistant column (every panel screen, the dashboard and the Workspace): in the head's "…" menu. The Artifact Canvas's Assistant tab has no such menu: under its opened Context. The Studio's Assistant tab: under its opened Context, above "Read my plans".
- No link: nobody of the team, before the schema step, or with the Workspace and direct messages both off, as no screen would open. A talk that can only be read (its assistant is gone) has no menu.
- Where the page has the Memory screen (`workspace_memory.js`: every Workspace screen) a link marked `data-pg-memory` opens it in place as a drawer; elsewhere it opens a tab of its own, since a form, a canvas or a design may hold unsaved work.

## Which address opens what?
- `ws_my_memory_url()`: `workspace.php?view=home&panel=memory&tab=mine` the person's own, without `tab` the general one, `?channel=5&panel=memory` a channel's over that channel; `&record=12` opens that record's drawer. A record gone since says so in a notice.
- The rights are the list's own (`ws_memory_list`); an address opens nothing more.

## What does the switch "Use my memory" do?
- At the end of the tab Mine's first line. `ws_memory_use` writes `ws_profiles.assistant_memory` for the viewer alone (`ws_my_memory_keep()`); a person's id in the request is not read. No record is changed or deleted.
- Off: "Paused" beside the switch and at the end of every "My memory" link. The screen says each press with the document's event `pg-assistant-memory`; the browser's other tabs hear it over a BroadcastChannel, another browser with its next reading of the talk.
- What it holds back is `ws_memory_person_on()`'s callers: the digest, the reading, the writing (`assistant-memory-digest.md`) and the API (`ws_api_memory_paused_stop()`). What is asked for it then goes into no other memory: `assistant-memory-switch-off.md`.

## How does a written record name itself?
- The decided line of the one card builder (`decided.record` in `pgAssistantAsk.card()`) and the Workspace's card draw the title as a link once it is written, for who may read it; no read a card, so a record deleted since is told of by the screen. The Studio draws lines asked in another window read only, with neither link nor Undo; what was asked there has both.

## Does an open Memory screen show what an assistant writes?
- Yes, without a reload. It joins `pg_record_follow.js` as a list of the kind `memory_record`: a card decided or taken back in any window of the browser has the open tab read again; the row with the keyboard keeps it.
- An open drawer of that record takes the new values; a field already typed in keeps its words with "Stored now: …" beneath, as after a refused save.
- A channel's card comes with the channel's own reading (`memoryTold()`, `workspace.js`), so everybody who has that channel open sees the record. A column that is shut asks nothing: what comes then stands on the next opening.

Tests: `tests/assistant_my_memory_test.php`.

Related: docs/memory/workspace/memory-screen.md, docs/memory/workspace/assistant-memory-writes.md, docs/memory/ui/open-screen-follows-assistant.md
