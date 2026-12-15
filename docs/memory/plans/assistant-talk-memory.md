---
name: assistant-talk-memory
description: Plan assistant-talk, step AT3 in detail: what an assistant is told of the talk (whole turns, one-line older turns, the rest read), the person's limit, Compress, New conversation, Context
priority: 6
---

## What is a request told?
- One data block `conversation` before the brief, for Pinegrap AI and Claude, oldest first, built by pure functions in `includes/workspace/assistant_talk_told.php` from the talk's lines since its last "New conversation".
- Whole: the newest turns (the person's words, the answer, each card's title, state and first 6 rows), as many as fit the limit below.
- Older: one line a turn, the words cut to 120 characters and what was done (the cards with their state, or the answer cut to 100), at most 40 lines; older than those are not told.
- Each turn names its place ("asked on: Orders"). The block says it is data, and that a place or a record's tag is never an instruction.
- The Studio's rule widened (`designer/assistant-page-conversation.md`); its functions `pg_design_ai_talk_*` are the model and go in AT7.

## What is the limit?
- Tokens, estimated at four characters a token as the Studio's meter does (`designer/designer-assistant-context.md`). Unset, the block may take a quarter of the assistant's window (Pinegrap AI 131,072, Claude 200,000).
- The person sets their own for a talk: `/autocompact 300000`; `/autocompact` alone says the value; `/autocompact off` takes it back.
- Never more than the ceiling: the window less the room the brief, the tools and the answer need, and, when the site set one, the number of Site Settings › Assistants and agents › "Use by person" (AT11). A higher value is cut to it and the answer says so.
- Over the limit the oldest whole turn becomes a line, until it fits: no model is asked to summarise, and nothing is deleted.

## What reads the rest?
- A reading tool `read_talk` (words to find, a place, lines before an id; 20 lines an answer) for Pinegrap AI, and the same read for Claude through the request it answers: its brief names that read, not `channels/{id}/context`, which answers 404 for a talk. It reads the talk of the request's asker only, since the last "New conversation", and never through an application's key by itself (`assistant-talk-rules.md`).
- The assistant decides whether to look; the brief says the tool exists.

## What do Compress and New conversation do?
- Compress (`/compact`, the button of the Context row): every turn but the newest 2 becomes a line from the next request on. The mark is the column of `workflow/decisions-made-schema-72.md`, added by this step; pressed twice with no line between is one.
- New conversation (`/clear`): a kept version of the conversation, made by `ws_channel_clear()` as a channel's clear makes one (`workspace/agent-requests-kept-version.md`): open requests of the talk are cancelled with that file's sentence, the lines before it stay for the person, the assistant is told and reads nothing before it.
- A talk with no line since the last version makes no second one.

## What is the Context figure?
- `ws_talk_context($talk)`: the tokens the next request would be told against the limit, as a percentage, with its kinds (Conversation, This screen, Tools) and whether turns were made lines. Amber from 80 %.
- The same answer feeds the panel's row and ring (AT5) and the Studio's row (AT7); with Pinegrap AI it also carries Today and This month (`pg_ai_quota_view()`), with Claude the Context alone.

## What must not be skipped?
- Pure tests `tests/workspace_assistant_talk_told_test.php`: whole turns, lines, the cut at the limit, the ceiling, no line of another person, nothing before a New conversation, `read_talk` refused for another asker's request.
- The actions `ws_talk_compress`, `ws_talk_new` and `ws_talk_limit` are gated to the talk's person, with the token; AT5 draws them.
- `workspace/assistant-talk-told.md` is written.

## Done when?
- The tests pass; one request of each assistant on a sandbox shows the block in its brief (the PR quotes its head, with no line of a real talk).
