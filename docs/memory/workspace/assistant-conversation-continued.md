---
name: assistant-conversation-continued
description: A past conversation with an assistant goes on, with the same assistant or another: what Continue writes, what is told and read of the parts before, what stays closed, what counts as read
---

## What does Continue write?
- `ws_conversation_continue()` (`assistant_talk_continue.php`) puts the talk's conversation of now away as New conversation does, then `ws_talk_begin()` sets `ws_channels.era_continues` to the kept part and moves the floor, so an open screen sees that the talk is another one. The Compress mark goes back to 0.
- The next New conversation writes the link to the row (`ws_talk_link()`: `continues_id`), with the name (an empty one too) and the pin of the part before: a conversation keeps both. Pressed with nothing written, New conversation lets the earlier one go again.
- Another assistant: the part is made in that assistant's talk, once the person said yes to whose service reads it (`ws_talk_continue_ask()`; until then nothing is written): Anthropic, "your Pinegrap AI service", or the model assistant's provider. Asked once for a conversation and an assistant, never at a line or when it goes on later.
- A sentence more says when a private plan or the person's own memory was read in it, by the marks of its requests (`ws_ai_own_marks()`), not by searching text; read since that assistant's last part, it is asked again. A private note or channel leaves no such mark and is not named.
- Pressed twice it is the same one. One that goes on elsewhere is not continued a second time from its middle.

## What is an assistant told and given of the parts before?
- `ws_talk_whole($viewer, $channel, $request)` gives the talk its `parts` through the gate of `ws_conversation_talks()`; `ws_talk_lines()` and everything over it (the told block, `read_talk`, Claude's talk route, Compress, the Context figure) follows them. Without it a reader has the part of now alone, so a new reader must ask for it.
- Told as the asker may see it that day: a record by its tag, a card's values only of a record they still open. What an old answer wrote out in words (a name, an amount) is told on, also of a record they lost since. Coordinator (2026-12-27): it stays so, as the person reads the same words on their screen, and holding it back would mean searching text for names.
- A turn of another assistant's part carries its name in brackets; its cards have title and state and no handle, so they are neither read back nor replaced. Its files are told by name and not opened.
- A handle an answer writes out ("c12") is replaced by the card's name for every part of the same talk (`ws_answer_inner_said()`).
- A part of the same talk keeps its card handles, and `read_file` opens its files (`ws_talk_holds()`); a picture is not shown to it again by itself (`ws_ai_image_can_open()` is asked without the request).

## What stays closed?
- A part held with an assistant that is switched off since, or that the person may not use any more: its talk is closed, so the walk ends there and nothing of it is told or drawn.
- A request asked in a channel ("Remember"): the part of now alone.
- "Read my plans": a plan read in any part, whichever assistant held it, keeps the whole conversation from writing into a channel (`ws_talk_parts_all()`, which asks nobody's right and is for holding back only).

## What counts as read?
- Nothing of the parts before: each request starts with an empty record of what it read, and the told text says so.

## On screen?
- `pgAssistantConversations.above()` draws the conversation read only over the talk's first line, then "Continued · Today 15:20"; the talk's own lines follow. The panel's column, the Artifact Canvas and the Studio's tab.
- The Studio reads the talk as the assistants' viewer; the parts are asked with `ws_viewer()` of the signed-in person, or they come empty.

Tests: `tests/assistant_conversations_test.php`. Related: docs/memory/workspace/assistant-conversations-readers.md, docs/memory/ui/assistant-conversations-list.md, docs/memory/workspace/assistant-talk-told.md
