---
name: assistant-made-where-asked-hunt
description: Bug hunt of what an assistant makes in a channel, on a task and in a note (2026-12-28), with a voice message in the own talk: what was fixed (#22543), what read clean, what was left
---

## What was the area?
- A picture, a video, a document, a canvas and a live page asked for in a channel, on a task or in a note; a voice message in a person's own talk. Skipped: the own talk's cards, the Studio, the Artifact Canvas's assistant, the Workspace's voice messages (hunted before).

## What did it fix (#22543)?
- What is drawn for an answer (`draw_picture`'s file, `make_video`'s canvas) uses only files that answer may tell of (`ws_ai_made_from_open()`, `workspace-file-by-number.md`).
- A fifth picture in one answer took the first one's card away in silence; the assistant is now told its name and that the file is kept (`ws_talk_pictures_left_told()`).
- A picture nobody drew was sent to a guest as a finished file, and the API could not tell it from one: a line for the guest, `failed` in the API's `made`.
- A channel's export left out the documents, pictures and videos of an answer (`workspace-channel-export.md`).
- "Make it shorter" in a channel, on a task or in a note: the next request was not told of the document written before (`ws_ai_answers_made_told()`, `ws_ai_earlier_documents()`).
- "Can I get a voice message?" was refused as if nobody had asked.

## What read clean?
- Files: the channel's folder and its readers, a person who leaves, direct messages and discussions, a file moved, renamed or deleted, the guest's address, a task's files for somebody outside its channel, a note's things in the asker's own talk.
- Pieces: a deleted answer or task, a lost right, a closed channel, two tabs on one piece, "Draw again" pressed twice. A change card on a note changed meanwhile is refused and the hand's words stay; nobody but the asker may press it.
- Text in Turkish, Arabic and emoji in documents. The channel, the task drawer and the guest page at 1440 and 390 px, light and dark, German and Turkish: no overflow, no script error.

## What was left?
- A basic member cannot draw over a picture they posted in the channel: the picker's right is asked. As built, not judged.
- A forwarded answer carries its words alone, not its document.
- Newer sentences of the cards stand in English on a German panel until that language file is filled.
- Not tried: a real model or drawing service, a server with Imagick, a microphone (recorder and empty text only read in code), the daily allowance reached halfway, a flow that reads a made file.
