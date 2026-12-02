---
name: bug-hunt-areas-direct-messages
description: Bug hunt of Workspace direct messages (2026-12-02, plan chat-direct-messages CD1-CD6, FU1): five faults fixed, what was read clean, the screens opened on a sandbox with the Workspace on and off
---

## What was the area?
- Direct messages as plan chat-direct-messages landed them: the pair rule and the read, post and manage gates, the action classes, the Workspace-off gates, the list's "Direct messages" and "Site visitors", New direct message with "Other accounts", the talk's head, lines, composer, `/` list and bell menu, the person card, the chat move (CD5).

## What did it fix?
- A direct message's composer showed the "Send later" clock beside Send; every choice ended in "A direct message takes messages only.", because `ws_scheduled_message_save` is classed `item`. The clock is left out there.
- With the Workspace off, a talk's composer offered the "#" button, the "#" list and "Pull" in its "+" menu; their searches (`ws_ref_search`, `ws_block_search`) answer "The workspace is not switched on.", so the "#" list stayed loading. All three are left out while `CFG.talks`.
- With the Workspace off, opening a talk swapped the page heading to "Channels" (`screenHeading()` reads `CFG.headings`) and the phone's way back read "Channels". `ws_talks_headings()` gives every view "Chat"; the way back reads "Chat" (`dm_back`).
- The person card opened from a direct message's head offered "Message" to the same person, which only reloaded the open talk; it is left out there.
- The list's 1.25rem faces ("Direct messages", "Site visitors") kept Bootstrap's .75rem presence dot with a 2px ring, which covered the letters; `.ws-side-face` takes a .5rem dot and smaller letters.

## What read clean?
- The gates: `ws_can_read_channel()` for kind `direct` (members only, no inspection, no application key), the post gate after the other person leaves, the request refusals by `channel_id` and `message_id`, the Workspace-off switch and `ws_talk_request_refusal()`, the person card's gate.
- The palette's and the record drawer's message reads, the customer history and the watching channels, the file verdict, the inbox place, all filter a direct message by `ws_can_read_channel()` or by kind.
- On a sandbox (two staff accounts, an account outside the team, a site visitor's chat), 1,440 and 390 px, light and dark, the Workspace on and off: the list, the talk, the `/` list, the bell menu, New direct message with "Other accounts", `?chat=N` for a visitor and for an account, no script error.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/direct-messages-screen.md, docs/memory/workspace/direct-messages-workspace-off.md
