---
name: assistant-plans-think-hunt
description: Bug hunt of "Read my plans" and "Think deeply" (#17607): plan words leaving by a later line or a task note, lists cut unsaid, the pill in Claude's talk; what read clean
module: assistant_panel
---

## What was fixed (#17607)?
- Only the request that read a plan was kept from proposing into a channel. The next line of the same conversation, told that answer, could. Now every later request is marked until New conversation.
- After a plan was read, `add_task_note` still wrote on a task at once, with no card. Now refused; a `task_note` proposal is offered instead.
- A daily plan over a quarter told 31 times and nothing of the rest; read by id a repeating plan had `times: []`. Now `more_times`, and the coming year's times by id.
- A long list was cut in the middle of a plan at 12,000 characters, with no count. Now whole plans that fit, then `more`.
- The switch turned on in another tab put "Reading my plans" into Claude's talk, when the column had shown Pinegrap AI's talk before.
- How each works now: `assistant-own-plans.md`.

## What read clean?
- The switch turned off while an answer is written: the tool is gone at the next step and a call is refused.
- Another person's plan (opened to the team too) and an unknown id answer the same sentence. A skipped day stays out; a time changed alone is a plan of its own.
- Quotes, HTML, line breaks and `<<<` in a plan stay data. The channel, note, task, flow job, digest and MCP paths refuse the tool, written as text too.
- Somebody off the team has no talk, so no switch. Signing out, or in as another user, ends the session and the switch.
- Think deeply: the header is sent on every call of a marked request and on no other; an edited line keeps its request and so both marks; the foot "Thought deeply" shows.
- Screens: column and Workspace talk, 1440 and 390 px, light and dark, in Turkish: no sideways scroll, no console error.

## What was left?
- `propose_flow` and `propose_scheduled_action` stay allowed after a plan was read: a draft the person opens and publishes.
- "Off" pressed in the moment a line is being sent can be passed by that line: its request is marked from the session it opened with.
- A request still open at sign-out keeps its mark until it is answered.
- "Think deeply" is kept by the browser, not the person: the next user of the same browser finds it as it was left.

Tests: `tests/assistant_own_plans_test.php`. Related: assistant-own-plans.md, assistant-talk-think-deeply.md
