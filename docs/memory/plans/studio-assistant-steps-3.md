---
name: studio-assistant-steps-3
description: What step SA7b of the plan studio-assistant builds: an assistant whose application lacks the page design permission says so in the picker and gets it there on a person's yes
---

## Where is the list?
- In `studio-assistant-steps.md`. This file says what SA7b builds; the rule and the owner's words are `workflow/decisions-made-product-207.md`.

## What is there today? (read 2026-12-11)
- `pg_design_ai_agents()` (`includes/designer_ai.php`) marks an assistant not ready when its application lacks `design:read` or `design:write`, with the sentence "The application is missing these permissions: design:write".
- `assets/js/designer_ai.js` draws it as a disabled row of the picker; the sentence is only its tooltip. With no assistant ready the tab links "Open Assistants and agents".
- There Claude's and Pinegrap AI's rows show "Ready", because `ws_claude_missing()` and `ws_ai_missing()` ask only for the channel's permissions. Nothing on the way names Application Access or gives the permission.

## What does the picker show? (screen)
- A not ready assistant is a row that can be pressed, never a disabled one. Under its name one quiet line: "Its application cannot change pages yet". The permission is named by its Application Access label ("Page design"), never by a scope code.
- Pressed by a person who may open Application Access: a confirm, "Give Claude's application the permission to read and change page designs?", with the application's name and "Give the permission" / "Cancel". On yes the row is ready and chosen, and a toast says so.
- Pressed by anybody else: the line "An administrator gives this permission in Application Access." and nothing changes.
- With no assistant ready the tab's note names the reason of each and keeps its link.

## What do Claude's and Pinegrap AI's rows show? (screen)
- Site Settings › Assistants and agents. The head: "Ready · cannot change pages yet" while the application lacks the permission; the pill stays Ready, the channel works.
- Opened, under Application: one warning line, "This application cannot change pages, so the Design Studio's Assistant does not offer Claude.", and the button "Give the permission" with the same confirm.
- The Studio's link opens the assistant's row that is not ready, opened.

## What does the step keep?
- One function names what an application lacks for page work, by label, used by both screens; the giving is one action behind the panel's token check, open to whoever may open Application Access, and written to the Site Log.
- Nothing is given without a person's yes; no table and no column.
- Tests for the pure functions. On a sandbox: an application without `design:write`, the picker's row, the confirm, the row ready after yes; the same from Assistants and agents; a Designer who may not open Application Access.
