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

Related: assistant-windows-list.md, assistant-picture-card.md, assistant-background-pieces.md, ../plans/assistant-windows-same-tools.md
