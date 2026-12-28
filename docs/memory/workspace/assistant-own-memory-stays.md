---
name: assistant-own-memory-stays
description: A person's memory is never read for an answer in a channel: what of the asker's own talk a channel request is not given after "Remember", by a mark, a title or a kind
---

## What is the rule?
- Owner (2026-12-26, `workflow/decisions-made-product-405.md`): a person's memory is read in that person's private windows alone, never for an answer in a channel. It holds for the talk an assistant may read there after "Remember" (`assistant-talk-channel-consent.md`) as well.
- One file says what stays in the talk, for plans and memory alike: `includes/workspace/assistant_talk_kept.php`, loaded by who reads. The person's own lines are always given.

## What is left out?
- From the line whose request first read a record of the person's memory (by its number or by words), every answer until New conversation, and every card.
- An answer or a card that holds a title of the person's records word for word. That line alone.
- A line or a card that shows a record of the memory, by its kind (`ws_talk_kept_kind()`): a message's `kind`, a card's kind or the record a change is about begins with `memory`. A new kind of line that shows a record's text gets such a name and needs nothing else.

## How is a read marked?
- `own_memory_read` in the request's work file, beside the plans' `own_plans_read` (`ws_ai_own_marks()`), set where the record is given: `ws_assistant_memory_own_read()`, for `read_memory`, `read_module` and Claude's route. Requests waiting in the talk, later ones and "Go on" in the Studio take it as they take the plans' mark.
- "Use my memory" turned off changes nothing about lines written before: the mark stays, and titles are looked for all the same.
- With the mark nothing is written at once where others read (`assistant-writes-at-once.md`). An answer that writes a record of the person's own takes it too.

## Which titles are looked for?
- Compared without case (İ, I, ı, i as one letter), emphasis marks and doubled spaces, spaces and marks at the ends ignored.
- From 8 characters with two words or more, from 12 for a single word: "Address" or "Phones" stands in any answer and would empty the talk; a long single word (a medicine's name) tells something and is rare.
- Expired records count, as they are kept 30 days more.

## What of a record deleted or renamed?
- Its title goes with it, so just before a person's record is deleted, renamed or swept, the first answer of each of their talks holding the title has its request marked as if it had read the record (`ws_talk_kept_before()`). More is left out than that line, until New conversation; the title itself is kept nowhere.

## Who reads the talk from outside it?
- Pinegrap AI's `read_talk` and `read_card`, Claude's `/talk` and `/talk/cards/{handle}`: `ws_talk_read_lines()` with `$away`, `ws_ai_card_read_for()`. A new caller of `ws_talk_channel_read()` fails the test until it does the same.
- Nobody else reaches it: a task's, a note's, a flow job's and an MCP alias's request (`ws_talk_request_assistant()`, `assistant-answer-readers.md`), an application's key, an OAuth connection and MCP (`ws_talk_can_read()`). The side read (`assistant-side-read.md`) has neither tool (confirmed 1, 2026-12-27).

## What is the person told?
- Beside the choice, on the card and under Channel info's switch: "Your history may hold things from "My memory"."

Tests: `tests/assistant_own_memory_stays_test.php`.

Related: assistant-writes-at-once.md, assistant-memory-digest.md, assistant-own-plans.md, assistant-talk-cards-read.md
