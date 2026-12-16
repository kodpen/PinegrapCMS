---
name: reply-box
description: Plan (owner 2026-12-16): a reply's answered message drawn as a small box hooked to the reply, in a channel and in a talk with an assistant; the talk's line gets a bar and a menu; steps RB1-RB3
priority: 6
---

## What is it for?
- Owner (2026-12-16, agent channel message 2799, with a picture): a reply shows the message it answers as a small bordered box above it, hooked to the reply. "bizde sohbet sağlı sollu değil tek yönlü (asistan sohbetleri böyle ama orada benzer olabilir)".
- And: "asistan sohbetlerinde sağ tık menüsü yok beğenme, kopyalama, düzenleme (düzenleme kanaldaki gibi olur ajan yanıt vermeyi erteler) yanıtlama. bunları da plana ekleyelim."
- Today a channel's reply carries one grey line (`.ws-msg-quote`); a line of a talk with an assistant has no bar and no menu (`pg_assistant_talk.js`).

## How is the box put together?
- A box in the look's border and small radius, small text in the second text colour: the sender's name, then the answered words, two lines at most, cut with "…". As wide as its words, never wider than the column.
- A hook, one thin line in the border colour, runs from the box's lower edge down into the reply.
- In a channel all starts at the message's text edge: the box, the hook under its left end, the reply. In a talk with an assistant the person's reply is a bubble at the right: the box ends at the bubble's right edge and the hook runs from its lower right into the bubble's top.
- It stays a button: a click brings the answered message into view; its tooltip holds the whole words; a deleted one reads "An earlier message". A reply to several stacks a box for each.
- The Decisions tab, the discussion panel and the guest page draw the same box; in the 320 px panel it follows the column (`workspace/message-parts-narrow-column.md`).

## What does a line of the talk get?
- A short bar on hover, on focus and under a tapped line on a phone: the reaction picker, "Reply", "Copy", and on the person's own line "Edit". The same entries as a menu on right click, a long press and the menu key, the emoji row on top, as a channel's message (`workspace/workspace-context-menu.md`). An answer gets no "Edit". No "Delete", "Copy as reference", task or discussion entry.
- Reply: a row above the writing box, "Replying to" and the line's first words, with a close button; the sent line carries the answered line and is drawn with the box. The assistant is told the answered line's words whole, however old the line is. Its answer stays the talk's next line.
- Edit: the line becomes the writing box with Save and Cancel, and is marked "edited" after. While its request waits or runs it is held as a channel's is (`workspace/agent-edit-hold.md`): the talk says the assistant is waiting, and the answer is to the saved words. An edit of a line already answered asks nobody.
- A reaction asks nobody; it is kept and drawn as a channel's.
- The server already answers these for a talk (`ws_assistant_talk_action_classes()`: send, edit, the edit hold, a reply, a reaction); the panel's actions go through `ws_handle_action()`. No table, no column, no setting.

## The steps (claim as `[plan:reply-box] RB1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- RB1 (S) `free` The box in a channel: `workspace.js`, `backend.src.css`, the guest page's sheet. Screen check: a reply, one to several, a deleted one, a long one, the discussion panel, a phone's width.
- RB2 (M) `free` after RB1 and AT15, which change the same files: the talk's bar and menu, Copy, the reaction, Reply with its row and the box. Tests of what the assistant is told for a reply, red first. Screen check: the panel, the Workspace, a phone's width.
- RB3 (M) after RB2: Edit in the talk with the hold. Where the site's own runner or Claude's routes do not keep a held request, they are made to. Tests, red first. Memory of the three steps in `workspace/` and `ui/`; the architect deletes this plan after it.

Related: docs/memory/workspace/workspace-channel-messages.md
