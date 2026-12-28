---
name: assistant-channel-made-cards
description: A picture, video or document an assistant makes in a channel: the folder it is saved in, whose rights each button follows, who may draw again, what a waiting video says
---

## Where is the file of a picture or a video asked for in a channel kept?
- Architect (2026-12-25): in the channel's own folder (`ws_channels.folder_id`; a discussion's is its channel's), after the asker's upload right there is checked. The answer says where it lies.
- Without that right nothing is saved anywhere else in silence: the answer says so and what can be done instead (a document, or the same request in the asker's own talk with the assistant).

## What is the card, and who reads it?
- The talk's own card (`assistant-picture-card.md`, `assistant-talk-overview.md`), under the answer. Everybody who may read the channel reads it.
- A press runs as the person who presses. "Edit in Artifact Canvas" follows that person's rights on the file; who lacks them reads a sentence and gets no button.
- "Draw again" is the asker's alone, and the server checks it.

## What does a video the server cannot make say?
- The asker's open tab draws it. Everybody else reads that it is being drawn by the asker's screen and appears here when that is done; the asker reads to keep a panel tab open.
- A request whose only thing so far is a waiting video has no work file: `ws_ai_made_map()` reads the asker's list of pieces too. A deleted answer, a lost right or a closed channel ends the piece at the keep (`ws_ai_made_may_keep()`), and nothing is saved. The card then says "Not kept: the channel was archived, or the person who asked can no longer write in it." (row `piece_shut_*`); it said no panel tab was open, though the asker's had drawn it (#22812).

## Where is it in the code?
- `includes/workspace/assistant_channel_cards.php`, loaded by `ws_ai_cards_load()` before a call, not with the module; the message carries `made`, `messageNode()` draws it with `pgAssistantCards.made()`. `ws_ai_made_script()` prints the script for readers who may not use the assistants: the panel's header does not.
- The asker's tab asks `assistant_channel_sync` while something waits, and `assistant_channel_again` starts "Draw again" (one request on a double press).

## Who else reads it?
- A guest of the channel, on the guest page: the files through the page's own address (`?file=<message>&made=<file>`), a document as a box that unfolds, no button. A picture that was never drawn is a line with its name and why, and its blank is not sent.
- The Site API's workspace message: `made` (kind, file_id, name, url, text, pending, failed: a picture that was never drawn, whose file is a blank).
- Not the channel's Files tab, which lists messages with an attached file: the files are in the channel's folder in Files. A notice and an e-mail carry the answer's words alone.
- "Send to channel" is left out for a picture and a video; a document keeps it. Claude makes no video anywhere (`../api/api-makes-media.md`).

## What does the next request in the channel hear of it?
- `ws_ai_channel_context()` (the briefing and `read_channel`, Pinegrap AI and Claude) tells under each answer what it made (`ws_ai_answers_made_told()`): pictures and videos by name and file id, a document with its words, cut as the messages are; `read_channel` gives the newest document up to 8,000 characters.
- Symptom before: "make it shorter" under a written document got "I see no document".

Related: assistant-windows-list.md, assistant-picture-card.md, assistant-background-pieces.md, ../plans/assistant-windows-same-tools.md
