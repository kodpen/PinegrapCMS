---
name: chat-direct-messages-steps-4
description: Plan chat-direct-messages, CD4: the Workspace off: the frame opens with talks only, the actions that answer, slot 23 in its "Chat" form, the list and the card, screen check
---

## Where is the plan?
- `chat-direct-messages.md`; CD3: `-steps-3.md`; boards S2 and S4 of `ui/chat-entry-drawing.md`; the same road for mail: `workspace/mail-workspace-off.md`.

## CD4: the Workspace off (boards S2, S4)
- `ws_screen_gate()` takes `$talks`: with the Workspace off `workspace.php` opens for a team member while `ws_direct_on()`. A channel that is no direct message, a view or a tool asked by address gets today's "not switched on" sentence.
- `ws_talk_actions_without_workspace()` (pure): the bootstrap, the sync, the tick and the actions CD2 classed `message`. `ws_action_switch_allows()` takes `$talks_on` and lets one through only for a direct message. The bootstrap and the sync then carry direct messages only: no channel, discussion, tool, count or inbox line of the Workspace. A test holds the list to CD2's classes, as `tests/workspace_mail_gate_test.php` does for mail.
- Slot 23 is printed for a team member in its "Chat" form: the chat icon, "Chat", the count of the direct messages and the chat; CD1's row is then drawn only for an account outside the team.
- The list: the head "Chat" without the gear, the search field filtering the rows, "Direct messages" with its "+", the row "Site visitors"; no Today, channels or dock.
- At the list's foot the card: "Workspace", "Turn on the Workspace to reach more: channels, tasks, notes, flows.", the button "Turn on the Workspace" (to the switch in Site Settings, only for a person who may change it) and a close button. Closed per person, kept where the panel keeps a person's closed hints; the PR names the store.
- Sandbox with the Workspace off: the row, the list, a talk, the card for an administrator and for a manager, 390 px; then the switch turned on and the same talks found (S3). Memory: `workspace/direct-messages-screen.md`, a new `workspace/direct-messages-workspace-off.md`.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/plans/chat-direct-messages-steps-5.md
