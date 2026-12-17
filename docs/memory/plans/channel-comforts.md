---
name: channel-comforts
description: Plan (owner 2026-12-16): Mark as unread, handing a channel's ownership over, a typing line, the message menu grouped; steps CHC1-CHC5
priority: 6
---

## What is it for?
- Owner (2026-12-16, agent channel message 2915): the four things a walk through the channels found missing, "Dördü de" (`workflow/decisions-made-workspace-73.md`).
- How each is put together: `plans/channel-comforts-parts.md`.

## What holds for all four?
- No table, no column, no setting. A step that cannot do without one asks (Working mode 10).
- A channel, a discussion and a direct message get each of them, but where the parts file says otherwise; a talk with an assistant, a mailbox's room and a guest's page get none.
- What the screen does the Site API does too, by the same function, in the step that builds it; its schema test covers the route (`php tools/check_api_schema.php`).
- Every new word through `lang()` with its Turkish (`tools/tr_add.php`).

## The steps (claim as `[plan:channel-comforts] CHC1 — …`)
The plan's holder marks lines `free`; a line without the word waits. A `free` line that says "after" is given out once the steps it names have landed. The steps change `workspace.js` one after another, never two at once.

- CHC1 (M) `free` Mark as unread: the server's function and action, `POST /workspace/channels/{id}/unread`, the entry of a message's menu, the open channel holding the mark, the list's row. Tests of the mark, red first. Screen check: a channel, a discussion, a direct message, a phone's width.
- CHC2 (M) `free` after CHC1 and CEL2 of `plans/channel-event-lines.md`, whose `owner` notification and owner line it uses: "Make the owner" in Channel settings' People, its confirm, `POST /workspace/channels/{id}/owner`. Tests of who may and who may be made, red first. Screen check: the People tab as the owner, as staff, as a member.
- CHC3 (M) `free` after CHC2: the typing line: the mark a writing browser sends with `ws_sync`, the stamp under `data/temp`, the line above the writing box. Tests of the stamp's reading and its ageing. Screen check with two signed-in browsers: a channel, the discussion panel, a direct message.
- CHC4 (M) `free` after CHC3 and RB2 of `plans/reply-box.md`, which builds the talk's menu from the same entries: the grouped menu, its submenus on a pointer, on touch and by keys; `tests/workspace_context_menu_test.php` extended. Screen check: own and somebody else's message, a picture, a decision, a phone's width, the keys.
- CHC5 (S) after all: close-out, by the architect: `workspace/direct-messages-scope.md` and `workspace/workspace-context-menu.md` corrected, memory of the four in `workspace/`, this plan and its parts file deleted.

Related: docs/memory/plans/channel-comforts-parts.md, docs/memory/workflow/decisions-made-workspace-73.md
