---
name: assistant-answers-others-hunt
description: Bug hunt over an assistant's answers in a channel, on a task and in a long talk: lists cut in silence, states of proposals, its own work (#22846)
---

## Which area was hunted?
- What the site hands Pinegrap AI for an answer in a channel and on a task (`assistant-answer-readers.md`), what is kept of a long talk (`assistant-talk-told-hunt.md`), and what an assistant is told of its own work. The first look, over a person's own talk: `assistant-answers-true-hunt.md` (#22697).

## What is the rule that came out of it?
- A list handed to a model says when it was cut, and that its length is not the number asked for. One row more than is told is read to know it; only rows the reader sees count, so nothing hints at hidden ones (`assistant-answer-readers.md`).

## What was fixed?
- The channel's brief and `read_channel` gave 15 or 30 tasks under "Open tasks of the channel:". Symptom: "how many open tasks are there?" was answered 15 with 37 open (`ws_ai_channel_context()`).
- The same reading said "14 earlier messages are left out", counted within the 30 it had read, or nothing at all. It now says that there are earlier ones whenever the conversation has them.
- A task was told with its latest 10 notes and no word of the others (`WS_AI_TASK_NOTES`, `notes_left_out`); an earlier answer on it was cut at 1,200 characters without "…".
- `read_module` of `task_parts` gave 20 time entries and 20 notes. Symptom: the hours of a task with 25 entries added up too low. Over 20 it says so and gives `time_minutes`, the total of all.
- What became of a proposal was told in the asker's own talk alone: in a channel, and in a task's earlier answers, one that waits, was dismissed or failed read the same. `ws_ai_answers_cards_told()` gives the number in each state, with no value and no record's name.
- `list_waiting` stopped at its limit in silence, and said "Nothing waits" without saying that unread direct messages are not looked at.
- A shortened turn of a talk named three cards of five, and a card told whole 6 of its rows, without a word. Both now count the rest.
- Asked "what did you do today?", an assistant had this talk alone and did not know it: the brief now says that work asked for in a channel, on a task or in a note is not in it.
- Who is in a channel was told nowhere; "People in the workspace" is the whole team (#22854). `ws_ai_channel_people_told()`: the number and up to 30 names, a discussion's from its channel, only for a reader who may open it; where a guest reads, the number alone.
- A card made yesterday and applied today was not known as today's work (#22855): its state says when, "applied on 2026-12-28 09:12" (`ws_talk_card_when()`), in the brief and in `read_card`.

## What read clean?
- `search_records` and `search_messages`: "Cut: shown is how many are listed here, not how many there are".
- `read_module` of `time_entries` where others read: refused with the reason. A channel's `read_record` says that it does not hold everything the record keeps.
- An applied proposal also writes its own line in the channel.
- The Compress mark and the oldest turns left out are counted (`ws_talk_told_compose()`).

## What is left?
- Not tried with a real model.

Tests: `tests/workspace_answers_others_read_test.php`.
