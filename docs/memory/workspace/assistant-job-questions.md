---
name: assistant-job-questions
description: An assistant asks its person one to four questions before a job, in a talk: the tool, where a round is kept, the one call that takes all answers and wakes it once, what is refused
---

## How does an assistant ask before a job?
- Tool `ask_person`, in a person's own talk with Pinegrap AI; Claude asks the same through its route (`claude-job-questions.md`): one to four questions, two to four choices each and "Other" (the server's row), one or several answers, one recommended, a picture of the talk. Never in a channel, a note, a task, a flow's job, the Studio or the Canvas (#21167).
- The rule of when to ask stands in the tool's description, not in the brief: the brief's stable start stays as it was for the prompt cache.
- One round a job, and only before the request made something: one rule for every assistant, `ws_talk_questions_begun()`, reads the plans and the work file, so a document, a voice message or a picture already sent refuses for Pinegrap AI as for Claude (#21956). The question about the screen is no round (`assistant-screen-question.md`). While a round stands in the talk no other job asks.

## Is it on?
- Yes, since the talk draws the questions (`assistant-question-stack.md`, #21377). `WS_TALK_QUESTIONS` in `assistant_talk_ask.php` set to false closes it: the tool is not offered and the panel's action answers nothing.

## Where is a round kept?
- No schema: agent questions (`ws_polls.agent_question`) of the talk's channel, read by the channels' stack (`ws_question_stack()`), and the asking request's work file: `asked` = polls, state (open, sent), at. `asked_round` in the file of the job's first request says the job has asked.
- The asking request ends as answered with its last question's line, so nothing runs while the person thinks.

## How do the answers go back?
- `assistant_talk_answers` (panel action) → `ws_talk_questions_send()`: every answer in one call, all checked before any is written, the round claimed under the work file's lock, so a second Send or another tab wakes nothing.
- `skip` is "Go on without answering": what is answered is sent, the rest taken back and told as passed over.
- One new request on the line the job was asked with carries questions and answers in `ai_state.asked_round`; it is one more request of the same job, so the job's leave, "Think deeply", the plans and the screen it was asked with go on.
- A Send the assistant cannot take (switched off, allowance spent) is refused before anything is written. (confirmed 2, 2026-12-26)

## What is refused?
- Another person, another talk, a choice of another question, "Other" without words, one question left out without `skip`.
- One answer alone: `ws_poll_vote_check()` refuses a vote on a talk's question, as it would wake the assistant by itself. A channel's questions still go one by one.
- Stop takes the round back; a new conversation, a deleted line or deleted questions leave nothing to answer. None of them wakes the assistant. (confirmed 2, 2026-12-26)

## What does it cost?
- Off: nothing. On: 939 bytes in a tool list of 160 KB, no byte of the brief; a talk without questions reads 3 queries more as it opens and 3 at each sync, with one line as with thirty, a request 1. (measured 2026-12-26)

## What does the talk show?
- An answered question's line carries `answer` (question, answer, by, answered_at), the card a channel's line opens to. A round rings nowhere and is not in the Workspace's list of waiting questions.
