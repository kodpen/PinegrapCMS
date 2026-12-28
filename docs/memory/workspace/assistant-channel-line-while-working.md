---
name: assistant-channel-line-while-working
description: In a channel the asker's own reply under a question an assistant is working on is taken into the running work; whose reply is not, where the mark and the short answer stand, who reads them
---

## What happens to a reply written while an assistant works on a channel's question?
- The asker's own reply under their question joins the running request, as a line in a talk does (`assistant-talk-line-while-working.md`): same functions, order, each once, same mark and short answer (#22163). Before, it was read only when the assistant was asked again.
- `includes/workspace/assistant_channel_added.php` holds what only a channel needs: which request a reply joins, whose reply it is, the marks under the replies. The rest is `assistant_talk_added.php` and `assistant_talk_short.php`.

## Which replies join?
- A reply to the question itself, or to the asker's own reply that joined before, written after the request was claimed and before it ended. While the request still waits in the queue nothing changes: its brief reads the channel's latest messages.
- With several assistants asked by one question, each one still working takes the reply.

## Which replies do not?
- Another member's, a guest's, a bot's, an agent's, and one an application wrote in the person's name. They stay what they were.
- The asker's own reply that tags another assistant or everyone: it is that agent's request. One that tags the working assistant alone joins.
- A line that joined and is edited to tag another assistant leaves the work; one edited to tag the assistant it waits for asks nothing more. The step reads a line as it stands then; a deleted one is not read.
- Who else may steer a running work is not decided; only the asker does.

## A reply that came too late?
- When the request ends, `ws_talk_added_settle()` asks it as an ordinary question of the same assistant, answered next; several late lines are a question each, and a person's five open requests are the limit there as everywhere. A stopped request asks nobody.
- An end whose process was cut is finished by the writer's own screen when it draws the message.

## A reply written while a late one is being answered?
- It joins the request of the late reply, though it stands beside it under the first question; a second and a third late one after the other stay one conversation (`ws_channel_added_open()`, #22234). Before, it got no mark and no answer.
- With several assistants asked, each late request takes only what its own assistant works on; no line is taken twice.
- Written before the late question's request is claimed, it gets no mark: that request's brief reads it with the channel's latest messages, as the first question's does. When nothing runs any more a plain reply asks nobody.
- A reply with nothing running costs one query, however deep it stands.

## Who reads the short answer?
- Everyone who reads the channel, so its call carries the rule of answers others read (`ws_ai_answer_readers_rule()`) and contact values not in the asker's own words are drawn as "…" (`ws_contact_values_refusal()`). The writer's window alone asks for it (`ws_added_short`).

## Claude and an answering application?
- Claude calls the same route as in a talk (`claude-talk-added-lines.md`); an application calls `POST /workspace/agent-requests/{id}/added`. Both get the asker's lines alone, and no short answer: there is no model of the site to ask.

## How is it tested?
- `tests/workspace_channel_added_test.php`.

Related: docs/memory/workspace/assistant-talk-line-while-working.md, docs/memory/workspace/assistant-talk-short-answer.md, docs/memory/workspace/assistant-answer-readers.md
