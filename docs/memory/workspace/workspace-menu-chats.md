---
name: workspace-menu-chats
description: The Workspace list's "Chats" (people, assistants), its fold key and shut sum, the Unread count, "Site visitors" only with a talk, the empty group's line, Channels "+"
---

## What does "Chats" hold?
- One section and one heading, "Chats" (`side_chats`), in `assets/js/workspace_side.js` after Channels: first the people (`div.ws-side-run.ws-side-people`, today's direct message rows and "Show all"), then the assistants (`div.ws-side-run.ws-side-assistants`: Pinegrap AI, Claude). A hairline closes the first run when the second follows (`backend.src.css`, beside the pinned channels' hairline).
- Its "+" opens a new direct message; it is drawn only while direct messages are on. Direct messages off: the row "Direct messages are off. Turn on Chat" stands in the people's place, for a person who may turn it on (`direct-messages-first-use.md`).
- The talks-only list (the Workspace off) has the section too, with the people alone.
- The AI Chat row is gone. Owner (2026-12-27): "Panelin sohbet sayfasında ve Workspace'te çıkan AI Chat kaldırılsın"; what an old address does: `ui/chat-window-close-delete-ai.md`.
- Which sections are drawn: `sideSections()`; "Chats" with any of people, door or assistants. With Unread the door counts for nothing and an assistant only while its answer waits or it is open, so no bare heading stands over nothing (#16275).

## How does it fold?
- Its fold is the `directs` key of `ws-side-closed`. `sideFolds()` reads only `channels`, `directs` and `visitors`: the keys `threads` and `assistants` of the old sections are no longer read.
- Shut, the heading carries the unread direct messages' count, else a dot while an assistant's answer waits (`sideChatsSum()`); the open row stays shown.

## What does Unread count?
- `sideUnreadCount()`: channels and discussions (`sideUnread()`), people with unread messages and assistants with a waiting answer; until #16237 the assistants were left out. Unread keeps those rows and the open one.

## When is "Site visitors" drawn?
- Only while the person has a conversation with a visitor (`direct-messages-site-visitors.md`).

## What does an empty group show?
- One line, "No channels yet" (`side_group_none`, `.ws-group-empty-line`: `--pg-text-count`, `--pg-fg-3`), for everybody; while a channel is dragged it is the drop place with the dashed frame (`.ws-drop-into`).

## What is the Channels heading's "+"?
- `button.ws-side-section-add` (`section-add:channels`). For a person who manages groups (`hooks.manage`) it opens the Workspace's context menu (`hooks.addMenu()` → `ctxMenu()`) under it, right edges aligned: "New channel", "New group". Escape and a press outside shut it, the arrow keys walk it. For anybody else it opens a new channel at once.
- The "New group" row of the list is gone; the head's "+" and the foot's "New channel" stay.

## Why?
- Owner (2026-12-18, `workflow/decisions-made-workspace-80.md`): the list had piled up (#16237; the redraw: `workspace-list-branches-drawing.md`).

Tests: `tests/workspace_side_chats_test.php`. Related: docs/memory/workspace/workspace-menu-list.md, docs/memory/workspace/workspace-menu-branch.md, docs/memory/workspace/workspace-menu-unread.md
