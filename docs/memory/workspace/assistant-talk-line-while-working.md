---
name: assistant-talk-line-while-working
description: A line a person writes in a talk while the assistant works opens no second request: the running request takes it in at its next step, in order and once; a late line becomes the next question
module: assistant_panel
---

## What happens to a line written while the assistant works?
- It joins the talk's open request (`ws_talk_added_join()`, `includes/workspace/assistant_talk_added.php`) and `ws_ai_step()` tells it at the next step as written while the assistant was working, in order, each once (#21634). Before, it was a second request that waited with no word, and its run knew nothing of what had been asked.
- For Pinegrap AI, the model assistants the site runs and Claude, who fetches the lines between its steps by a route of its request (`claude-talk-added-lines.md`). In a channel the asker's own reply does the same, for an application agent too: `assistant-channel-line-while-working.md`.
- Only the asker's own lines, read with their rights at that moment; a line gives no right, tool or reach. A taken line ends the leave given for the job, as a new question does; so does one still waiting when the changes are applied, and it keeps a change allowed for good on its card (`ws_talk_added_unread()`).
- Under the mark of the first three lines stands a short answer (`assistant-talk-short-answer.md`).
- With the day's allowance spent the line still joins; it is one more line of a request already paid for.

## Where does it stand which lines were taken?
- No column. The waiting and taken lines are the key `added` of the request's work file (`data/assistant_talk/request-<id>.json`); the lines the conversation holds are `taken` in `ws_ai_requests.ai_state`, saved with the conversation. So a run cut between reading and answering tells each line once.
- At most 20 lines a request (`WS_TALK_ADDED_MOST`); the next one asks on its own.

## What of a line that came too late, or a Stop?
- Written after the last step began: when the request closes, `ws_talk_added_settle()` asks it as an ordinary question, answered next, and its mark goes. Any open session carries the queue, so nothing there may read the asker's `$_SESSION`.
- Stop ends the request and asks nothing of a waiting line; the line stays in the talk with no mark.
- A card or an asked question ends the request, so a line written then is an ordinary question.

## What does the person see?
- Stop beside Send, the hint "The assistant is working. What you write is taken into the work." (while it waits, by `ws_request_waits_line()` or an edit: "Your question waits. What you write is taken into it.", #21975), and under the line "Waiting for the next step", then "Taken into the work". The same in every window of the talk's script and in the Studio's Assistant tab; the sample stands on Design examples, "Assistant talk".
- In the Studio one `ai_status` call carries several steps (up to `WS_AI_BUDGET` seconds), so while a line waits a second call with `look` reads the marks and carries nothing (`watchLines()`). A line whose request closed as it came, or was asked in another window, makes the tab read the talk again; before, "Waiting for the next step" stayed until a reload.

## Which lines still ask on their own?
- In the Studio: one with an attachment, "Fix what is found", "Go on", and one asked of Claude for "Whole design" (the open request may be for the page alone).

## What does a joined line not carry?
- "Think deeply" chosen for it, and "Read my plans" turned on only for it: the running request keeps what it was asked with.
- A line edited after it was taken is not told again.

## How is it tested?
- `tests/workspace_assistant_talk_added_test.php` (the order, once, the cut run, late, Stop, a waiting proposal), `tests/assistant_panel_test.php`, `tests/designer_ai_tab_list_test.php`.

Related: docs/memory/workspace/assistant-talk-line-earlier-question.md, docs/memory/workspace/assistant-talk-ask.md, docs/memory/workspace/claude-talk-added-lines.md
