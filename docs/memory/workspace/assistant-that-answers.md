---
name: assistant-that-answers
description: What follows the assistant that answers, a model assistant too: whose permission is asked again, "Think deeply", its duty text, the database after a long answer, the model beside its name
module: assistant_panel
---

## Whose permission is asked, and who is asked again?
- The card "Permission needed" (`assistant-permission-card.md`) is kept with the tag of the assistant whose application lacks the permission: `ai`, `claude` or `model:<id>` (`by`). `pg_assistant_permission_app($tag)` is that one's application; a model assistant without one has none, never another's.
- The request is asked again of the assistant that was asked (`ws_ai_permission_agent_ready()`, `ws_ai_permission_agent_allowed()`), with its "Think deeply", open canvas and plans. One that cannot be asked now is not replaced by another.
- A flow's Pinegrap AI boxes run through Pinegrap AI's application, so a flow a model assistant proposes asks for Pinegrap AI's permission.
- Two assistants may share one application: a permission given to it is then both's. Give each its own application to keep them apart.

## Which model wrote an answer? (#21332)
- `ws_answer_model_keep()` (`includes/workspace/assistant_answer_model.php`) writes the model at each step into `data/assistant_talk/request-<id>.json`, key `model`; no column. A talk shows it after the name ("Anna · beta-small"), a channel beside the sender. A model changed later leaves old answers as they were; an answer from before this names none.
- A page of answers costs one query by `reply_message_id` (its index is used) and one small file for each model assistant's answer.

## What does a model assistant read of itself?
- The tools' texts, the standing instruction and a refusal are written for Pinegrap AI; `ws_model_own_words()` turns the sentences about its application, its settings row and its permissions into the running assistant's. A new such sentence is added to that map.
- What the person wrote is never changed. A rule about a tool it was not given is left out: own plans, feedback drafts, searching records.
- Left: the texts of `propose_change` and `propose_bulk_change` name a few reading tools also where they are not offered, for Pinegrap AI too.

## What happens when the database drops the connection during a long answer?
- `ws_ai_http()` waits for the database after every chat call, so the answer is saved over a new connection.
- MySQL's named lock dies with the connection. Every poll then took the running request for an abandoned one, asked the API again and failed it after three tries. So a run also holds a file lock, `data/assistant_talk/<lock name>.lock` (`includes/workspace/run_lock.php`): taken first, let go by the system when the process ends. Pinegrap AI's run has it too.
- Where the folder cannot be written or the disk has no file locks, the database's lock works alone, as before.
- Tried with `wait_timeout` 3 s and an answer of 9 s: three calls and a failed request without the file, one call and one saved answer with it (confirmed 1, 2026-12-26).

- How many web requests wait at once: `assistants-waited-for-at-once.md`.

## When is the top bar's button there?
- When the column has somebody to list: `ui/assistant-panel-screen.md`.

Tests: `tests/assistant_answer_model_test.php`.

Related: docs/memory/workspace/talk-assistants-list.md, docs/memory/workspace/model-assistants.md, docs/memory/workspace/assistant-talk-think-deeply.md
