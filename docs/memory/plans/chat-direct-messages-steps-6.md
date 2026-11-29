---
name: chat-direct-messages-steps-6
description: Plan chat-direct-messages, CD6 (Site visitors inside the frame by the chat's own code, the main menu row's last form) and CD7 (close-out)
---

## Where is the plan?
- `chat-direct-messages.md`; CD5: `-steps-5.md`; boards S2 to S4 of `ui/chat-entry-drawing.md`.

## CD6: Site visitors inside the frame (boards S2, S3)
- `chat_backend.src.js` gives two parts an element can hold: the list and the talk. The chat page mounts both; the frame mounts the list as the section "Site visitors" under "Direct messages", in the row's place, and the talk where the channel view is (`workspace.php?chat=N`), Workspace on or off.
- The section holds the person's chat conversations (a visitor's, a member's, an account's outside the team) with their unread counts; for staff "AI Chat" is its last row. It is drawn for whoever has or may get such a talk.
- "New direct message" gains, for staff, a second group "Other accounts": choosing one starts a chat conversation.
- The talk's lines take the channel view's classes (picture, name, time, text) in both mounts; its head keeps Close, Delete conversation and Make a support request by today's rules.
- The row's last form: slot 23 as "Chat" with the Workspace off and "Workspace" with it on, the count the list's sum; CD1's row and page only for an account outside the team. On a phone the menu button's dot (S4).
- Tests: which mount a person gets; the section's gate; the counts. Sandbox: an operator answers a visitor inside the frame with the Workspace on and off, closes the talk, makes a support request; an account outside the team on its page; 1,440 and 390 px, light and dark.

## CD7: close-out
- `workspace/direct-messages.md`, `-screen.md`, `-workspace-off.md` as built; the `ui/chat-window-*.md` files as the frame and the page are; `workspace/workspace-module-decisions.md` and `workspace/workspace-menu-list.md` (the two sections); `ui/chat-entry-drawing.md` says what was built.
- The PR says in one paragraph how a person starts a direct message and where a visitor's talk is answered (`workflow/user-docs-pages.md`).
- Deleted: this plan's eight files.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/plans/chat-direct-messages-steps-5.md
