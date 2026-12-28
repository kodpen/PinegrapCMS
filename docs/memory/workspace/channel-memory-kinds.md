---
name: channel-memory-kinds
description: The three kinds of memory in ws_channel_memory (a channel's, a person's own, the general one): how they are told apart, who reads and writes each, which readers leave a person's out
---

## Which three kinds are there?
- One table, `ws_channel_memory` (#21653, step 11.0.437): `user_id` set is that person's own record (its `channel_id` is 0), `channel_id` set a channel's, both 0 the general memory. `ws_memory_kind()` is the one function that tells them apart (`person`, `channel`, `general`, '' for no record); one with both set counts as the person's. "channel_id 0" alone says nothing.
- `written_via`: '' when the writer wrote it themselves, else the assistant that wrote it for them (`ws_memory_save(…, $via)`: `pinegrap_ai`, `claude`, `model`); each change sets it anew. `ws_profiles.assistant_memory` (1) is the switch "Use my memory", read by `ws_memory_person_on()`, written by `ws_my_memory_keep()` (`assistant-my-memory.md`): off, no assistant is given the person's index or a text of theirs.
- What they ask to keep for themselves while it is off goes nowhere else: `assistant-memory-switch-off.md`.

## Who reads and writes which?
- `ws_memory_can_read($viewer, $row)` and `ws_memory_can_write($viewer, $place)` decide all three; a place is a channel row, `ws_memory_general_channel()` or `ws_memory_person_place($user_id)`, and `ws_memory_place($row)` gives a record's.
- A channel's: read by its readers, written by who may post in it.
- A person's: that person alone, a member of the team, whatever anybody's role; an Administrator does not read it (`ws_memory_person_is()`).
- General: read by a member with "May use assistants", written by those of them with the roles Administrator, Designer and Manager; who may post in an agent channel (`ws_memory_general_can()`) reads and writes it whatever their role or switch (`ws_memory_general_verdict()`, pure).
- The panel asks this gate (`memory-screen.md`); the API asks it for a call that holds the memory's own permission (`channel-memory-api-permissions.md`).

## Where does a person's record never show?
- Every query over the table carries `ws_memory_shared_sql()` (`user_id = 0`), names one person (`$user_id` of `ws_memory_rows()` and `ws_memory_projects()`, `user_id` in the options of `ws_memory_index_rows()` and `ws_memory_search_page()`), or reads one record by its id and asks the gate. `tests/workspace_memory_kinds_test.php` fails a new query that does neither.
- Not even for its owner, where others read the answer or the permission was given for channels: a flow's assistant job and its box, the job's record, an agent's brief, an API call without the memory's own permission or by an application that answers others (404).
- An erasure says whose own memory holds the erased name, never a record; an export run by staff gives number and dates (`core/person-assistant-memory-privacy.md`).
- No note tells a channel of its change (`ws_memory_note_of()`): the general memory's note goes to every agent channel.

## May a record change its kind?
- Only a channel's to the general one (`channel-memory-general.md`). A person's is refused by `ws_memory_move_fault()` and again in `ws_memory_move_general()`; a save into another memory by `ws_memory_in_place()` in `ws_memory_check()`.

## What does a channel shared with a guest show?
- Its own records alone, in every assistant's request, an agent's brief and the Memory tab (`ws_memory_guests_read()`: a guest's room, a channel shared now, a discussion of either): a guest reads what an agent answers from its brief. The team opens the other two tabs from the Workspace list's More; Move stays on the rows.

- What an assistant is given of the three: `assistant-memory-digest.md`; how it writes them: `assistant-memory-writes.md`.

Related: docs/memory/workspace/channel-memory.md, docs/memory/workspace/channel-memory-general.md
