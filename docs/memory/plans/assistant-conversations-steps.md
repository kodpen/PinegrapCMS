---
name: assistant-conversations-steps
description: Steps ACH1-ACH6 of plans/assistant-conversations.md: the readers, the list, continuing a past conversation, deleting one for good, the assistant's search in past conversations
---

## ACH1: what do the readers give?
- The schema step, run twice. One reader lists a person's conversations over all their talks, newest first, 30 a page: one row a conversation (the newest part of a continued one), pinned first.
- One function gives a conversation's parts as spans (talk, first and last line), oldest first; every reader of lines takes its span from it.
- The name: `ws_talk_new()` passes the first words of the person's first line (80 characters). An older row without a name reads its first line the same way. A continued conversation carries its newest name.

## ACH2: what changes on screen?
- By the screen file: no folded row above a new conversation, the list, a past conversation opened to read, Rename, Pin, the search field, "Save as note" (a private note: the person's words, the answers, cards by title).
- The search reads names and lines of the person's own conversations by the search box's rule; a hit opens its conversation at the line.

## ACH3: how is one continued?
- Continue puts the conversation of now away as New conversation does, then starts a part with `era_continues` set; the next New conversation writes it to the row.
- The told block, `read_talk`, Claude's talk route, the cards and the own plans read the whole conversation through ACH1's spans; the sentence "nothing before it is yours to read" names the conversation. The limit fits it as today: the newest turns whole, older ones as lines; the Compress mark counts inside the conversation.
- Another assistant: the part is made in that assistant's talk. Earlier parts are told as data; a card of another assistant's part is told by title and state, never by handle. Requests the New conversation cancelled stay cancelled.
- The Context figure shows the continued conversation before the first line is sent.

## ACH4: what does deleting remove?
- One function for a conversation's spans, modelled on `ws_threads_purge()`: the lines and what hangs on them, the cards not applied, the work files and notes under `data/assistant_talk/`, the files its person sent in it that nothing else uses (as `ws_voice_message_deleted()` asks), the rows of `ws_channel_eras`. Edges: `assistant-conversations-delete.md`.
- Kept: files saved to Files or Artifacts, applied changes and their Site Log lines, and the token counts of its requests: the allowance and the use figures read the same before and after (a test).
- The PR lists every table that names a message or a request and says for each "cannot arise in a talk", "deleted" or "kept, why"; nothing names a deleted line afterwards.
- An account's deletion and an erasure delete the person's talks whole with it (today the rows stay, read by nobody); talks left by earlier deletions go once in the general job. The privacy export lists the conversations: name, dates, the person's words, the answers.

## ACH5: how does the assistant look in the past?
- A reading tool for Pinegrap AI and a route for Claude, in the tool group a request's words call for: words and dates over the asker's own past conversations, at most 10 hits, each with its conversation's name and day. Only on a request of the person's own talk.
- A switch in the column's menu, "Look in my past conversations", on by default, kept with the person's other Workspace preferences; a column for it is asked of the architect first.
- No other road: `search_messages` and a reply's parent line keep to the conversation of now in a talk; a request asked in a channel reaches no talk, with Remember only the conversation of now. Tried over HTTP as two people.

## ACH6: what does the close-out write?
- `ui/assistant-panel-context.md`, `workspace/assistant-talk-told.md` and `designer/assistant-page-conversation.md` corrected, a file for the list, a product part with the owner's sentence and six answers, the schema part, the plan's files deleted.
