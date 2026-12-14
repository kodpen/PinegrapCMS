---
name: panel-ask-assistant
description: Plan (owner 2026-12-10, opened 2026-12-13): "Ask the assistant" on every panel screen; steps PA1-PA6; PA6 not to be started: plan assistant-talk's AT13 closes it
priority: 6
---

## What is asked?
- Owner (2026-12-10, `workflow/decisions-made-product-201.md`): a question box on every panel screen, planned then and put after the launch.
- Owner (2026-12-13, agent channel message 2176, `workflow/decisions-made-product-230.md`): it is built now. His words: "lansman sonrasına bırakılan asistan özelliklerini getirelim onları da aradan çıkaralım".

## What is there already?
- The dashboard's Assistant card has "Chat with an assistant" (`ui/dashboard-v2-ai-card.md`, `ui/dashboard-v2-ai-chat-keep.md`): a line sent with the Workspace's own `ws_send` into a channel the assistant may be asked in, answers read through `ws_sync`, the talk's ids kept in the browser. No list, store or tool of its own.
- A record is named to an assistant by its tag (`<#order:N>`, the kinds of `ws_ref_types()`); the assistant reads it with `read_record`, a list with `search_records`, figures with `read_report` (`workspace/workspace-ai-reading-tools.md`), each under the asker's rights.
- Missing: the box is on the dashboard only, and it knows nothing of the screen the person stands on.

## Why a file for each step?
- Owner (2026-12-13): "plan detaylı olsun yoksa işçiler atlar". A worker reads its step's file and `panel-ask-assistant-rules.md` before it starts; its PR body answers every line of the step's "What must not be skipped?".

## Which steps?
Each waits for the one before it.

- PA1 (M) The chat becomes a module of its own; the card works as before. No screen changes. `panel-ask-assistant-pa1.md`

- PA2 (M) The top bar's button and the drawer. `panel-ask-assistant-pa2.md`

- PA3 (M) A record screen names its record. `panel-ask-assistant-pa3.md`

- PA4 (M) A list or report screen names what it shows. `panel-ask-assistant-pa4-pa5.md`

- PA5 (S) What is said before the first question, the agent guide. `panel-ask-assistant-pa4-pa5.md`

- PA6 (S) Close-out: done by plan `assistant-talk`, step AT13, which replaces the drawer with the docked panel (owner 2026-12-14, `workflow/decisions-made-product-233.md`) and deletes this plan's files.

## What binds every step?
- `panel-ask-assistant-rules.md`: what leaves the screen, whose rights read, what is never built.
- No schema, no table, no store on the server. A step that finds it needs one stops and asks the architect.
- The screen steps (PA2 to PA5) open the panel on a sandbox at 1440 and 390 px, light and dark, and fill "Screen check" (`workflow/screen-step-opens-screen.md`); what a step meets on the top bar and is not yet in the look, it brings to the look (`workflow/screen-step-fixes-what-it-meets.md`).

## What waits for the owner?
- Nothing. The screens are described in words in the step files, from parts of the Design examples screen (`workflow/screen-described-in-plan.md`).

## What is not built?
- An assistant that acts on the screen (fills a form, presses a button) and work it starts by itself: kept out by the owner (`workflow/decisions-made-product-201.md`). A change is proposed as a card in the channel, as today.
- A button in the Page Design Studio, which has its own Assistant and no panel top bar (`ui/main-menu-drawer-top-bar.md`); a keyboard shortcut; a mark on the button for an answer that came while the drawer was closed.

## Close-out
- PA6: `ui/panel-ask-drawer.md` and `ui/dashboard-v2-ai-card.md` checked against what landed; the changelog's `[NEW]` line named in the PR body; this plan's files deleted.
