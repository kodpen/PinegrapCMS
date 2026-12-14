---
name: assistant-talk-channel
description: Plan assistant-talk, step AT9 in detail: a channel's first naming of an assistant, the card only the asker sees, the request held until the choice, Channel info's group, what is told
priority: 6
---

## What happens the first time a person names an assistant in a channel?
- Sheet 3, board C. Owner (2026-12-14, `workflow/decisions-made-product-233.md`): the assistant keeps to the channel unless the asker lets it remember.
- When a person who has a talk with that assistant names it in a channel where they have not chosen yet, the message is sent as always and a card only they see stands under it: "May Pinegrap AI remember your history with it in this channel?", the sentence "Its answer is written to everyone who reads this channel.", the buttons "Remember" (filled) and "Do not remember" (quiet), and the small line "Asked once for this channel."
- The request waits for the choice and is queued with it; the card says "The assistant starts when you choose." No timer: a card never answered leaves that one message unasked, and the next naming shows the card again.
- A person with no talk with that assistant is not asked: there is nothing to remember. A direct message, a thread and a discussion follow their channel's choice.
- The choice is a row of AT1's small table (channel, person, assistant). Nobody else sees the card or the choice.

## Where is the choice changed, and what is told?
- Board D: Channel info gains a group "Assistants and my history": one row an assistant the channel can ask, with a switch "May remember my history" and the line "Only your own history; nobody else's is ever read." Drawn for each member for themselves.
- Board E is the rule: a channel request is told the channel's lines as today (`ws_ai_channel_context()`); with "Remember" it is also told that the asker's talk exists and may read it with `read_talk` (AT3), deciding itself whether to look. Its `conversation` block is not put into a channel request.
- Another person's talk is never told or read, whatever anybody chose; `read_talk` checks the request's asker.

## What must not be skipped?
- The only-you card uses the Workspace's existing way of showing a line to one person; if the Workspace has none, ask the architect before building one.
- The card holds back only its own message's request, never another person's or a later message's of a channel already chosen, and never queues two requests for one message.
- An application agent, a model assistant and an MCP agent named in a channel are not asked and remember nothing: the first version's talks are Pinegrap AI's and Claude's.
- `tests/workspace_assistant_talk_channel_test.php`: asked once a channel; not asked without a talk; the request held until the choice; the switch; a second member's request never reads the first's talk; the group's read gated to its person.
- `workspace/assistant-talk-channel-consent.md` is written.

## Screen check?
- Light and dark at 1440 and 390 px: the card waiting; each choice made; a naming in a channel already chosen (no card); Channel info's group with the switch on and off.
