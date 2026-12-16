---
name: assistant-talk-add-file
description: Plan assistant-talk, step AT14 (owner 2026-12-16): the writing box takes a file of the file manager; the picker changes the assistant in the Workspace; the ring and the picker's list redrawn
---

## What is it for?
- Owner (2026-12-16, of dev.pinegrap.com): "özellikle workspace dekini dene ai model değiştirici orada da var ama değiştirmiyor. kullanım bilgisi göstergesi bozuk yapılmış. dosya eklemeye site dosyaları ekleme gelmemiş. ai model seçici arkaplam opak olmış blur eklenebilir."
- The architect opened both screens there the same day and saw each of the four.

## What is wrong today?
- The Workspace draws the talk with `pgAssistantTalk.mount(holder, data, {id: 'ws_assistant', place: 'workspace'})` (`workspace.js`): no `onPick`, so picking another assistant closes the list and nothing changes. The panel's column passes one and changes.
- The ring (`.pg-assistant-ring`) is a 20 px conic pie with a hole of `rgba(0, 0, 0, .28)` laid over it: the fill shows through the hole, so it reads as a crescent, and at 0% as a dark disc.
- The picker's list (`.pg-assistant-pick-list`) has the floating surface's colour, 84% opaque, without its blur: the field's words show through it. The ring's popover (`.pg-assistant-pop`) has the blur.
- "+" opens the device's file dialog only.

## How is each part put together?
- The picker in the Workspace: picking opens that assistant's talk in place, as its row in the sidebar does, and the address becomes `?assistant=<key>`.
- The ring: a ring, not a pie. Its hole shows the writing box's own surface, at every share and in both themes; at 0% only the track. Its colours and what it counts stay.
- The picker's list: the floating surface as the look draws it, colour and blur together, by the rule the ring's popover uses; no second rule.
- "+" opens a menu of two, as the Workspace's paperclip does: "From this device" (today's upload) and "From the file manager" (the one picker, kind `channel_file`: `ui/picker-site-lists.md`).
- A file of the file manager rides above the field until the line is sent, as an upload does. It reaches the talk as a copy, the way `ws_library_send()` copies to a channel: the same refusals and ceiling, and who may pick which file does not change (`workspace/workspace-file-manager-files.md`).
- Where the screen did not print the picker, "+" uploads as today. All of it holds wherever `pgAssistantTalk.mount()` draws the box.

## The step (claim as `[plan:assistant-talk] AT14 — the writing box`)
The plan's holder marks lines `free`; a line without the word waits.

- AT14 (M) `free` The four parts in one PR: `pg_assistant_talk.js`, `pg_assistant_cards.js`, `workspace.js`, `backend.src.css`, the attach action. Tests of the action's refusals, red first. Screen check: the picker changing in the Workspace and in the panel; the ring at 0, 50 and 100%; the list over a filled field; a file of the file manager sent; dark and light, 360 px.

Related: docs/memory/plans/assistant-talk.md, docs/memory/ui/assistant-panel.md
