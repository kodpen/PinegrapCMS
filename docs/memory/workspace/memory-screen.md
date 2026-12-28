---
name: memory-screen
description: The Memory screen: its tabs General, This channel and Mine, who has which, reading without writing, who wrote a row last, the mark New, two people correcting one record, its speed
---

## Which tabs does the Memory screen have?
- General, This channel and Mine, one part (`PGWsMemory.mount(pane, channel|null, start)`, #21732). The Workspace list's More › Memory opens it as a drawer on General (`showMemory()`, `workspace.php?view=home&panel=memory`); a channel's Memory tab and Open the memory in Channel settings open it on This channel.
- More › Memory is listed for whoever reads the general memory (`ws_memory_general_reach($viewer, false)`, flag `memory` of `ws_nav_groups()`). Who reads and writes each: `channel-memory-kinds.md`; the screen has no rule of its own.
- `ws_memory_panel_tabs()` says with every answer which tabs the person has. A channel a guest reads shows This channel alone, without a strip (`ws_memory_guests_read()`); without "May use assistants" General is missing.
- `.ws-memory-lead` is a tab's first line (who reads it, what never goes in); its right end is for a control of the whole tab: on Mine the switch "Use my memory" (`assistant-my-memory.md`).
- An open one follows what an assistant writes, and its address names a tab, a channel or a record (`assistant-my-memory.md`).

## Where is the server side?
- `includes/workspace/channel_memory_panel.php`, required by the cases `ws_memory_list` and `ws_memory_save` of actions.php alone. `general=1` the general memory, `mine=1` the viewer's own (no person's id is read from the request), else `channel_id`.

## What does whoever only reads see?
- No New record; the drawer's fields are read only and its first line is `ws_memory_write_refusal()` (`read_only` of the part); the foot has Close alone. A refused tab says why where its rows would stand.

## Who wrote a row last?
- At the row's end (`writer`, `via` of `ws_memory_panel_entry()`): a person's face; the assistant's mark before the face of the person it worked for (`written_via`); an application's name.
- New: an assistant wrote it last, at most seven days ago (`WS_MEMORY_PANEL_NEW`).
- The drawer's last line: "Written by … on …, changed by … through … on …". `written_via` tells the last writing alone, so "through" stands with that one.

## What happens when two people correct one record?
- A record carries `version` (`ws_memory_panel_version()`, its content and time); the save sends back the one its drawer opened. Another one stored: code `memory_changed` with the record as it stands, nothing written. The drawer fills the fields left alone with what is stored, keeps the typed ones with "Stored now: …" beneath, and the next Save goes over that version. Before, the second save silently wrote over the first.
- A record deleted, moved or never in that memory: code `memory_gone`, the same sentence for all three, so nobody learns that another person's record exists; Save again keeps the text as a new record.
- The read and the write of one save stand under a lock of the record (`GET_LOCK`). The API's update carries no version.

## How fast is it?
- 27 queries for one record and for 500 (sandbox, 2026-12-26), about 85 ms, 850 KB with 500 texts of a thousand characters. A face of letters is sent as initials, not as a picture (1.17 MB before).

Tests: `tests/workspace_memory_screen_test.php` over `tests/helpers/memory_screen_run.php`.

Related: docs/memory/workspace/channel-memory-kinds.md, docs/memory/workspace/workspace-memory-tab.md, docs/memory/workspace/workspace-memory-form-drawer.md
