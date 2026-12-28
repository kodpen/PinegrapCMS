---
name: assistant-line-while-working-hunt
description: Bug hunt over a line written while an assistant works (talk, Studio, channel, Claude, an application): what was looked at, what was fixed, what was left
module: assistant_panel
---

## What did the hunt of a line written while the assistant works look at?
- The join, the step that takes a line in, the late line, Stop, the short answer, the marks, the channel's replies, Claude's and an application's routes, the leave of a job and the permission for good; the panel's column, the Workspace and the Studio's tab.

## What was fixed?
- A line written after the last step began ("no, don't") did not stop the changes a leave "For this job" applied as the answer was stored. The leave ends before the next change (`ws_talk_leave_apply()`).
- The same under "Allow for good": the change stays on its card (`ws_standing_run()`).
- Studio: a line sent as the request closed kept "Waiting for the next step", and the request it became was neither shown nor carried until a reload (`ask()` in `designer_ai.js`).

## What was left?
- A line whose reply was lost on the way is sent a second time by "Try again" and told twice: neither `assistant_talk_send` nor `ws_send` knows a repeat (#22577).
- The canvas outline, the screen's text and its picture are kept just after the join: a step in that instant tells the line without them.
- A request that fails after its lines were told and before its state is saved: the lines go on only with "Ask again".

## What was read clean?
- Late lines settled by a timeout or a watchdog, a talk healed on reading (`ws_talk_added_heal()`), Stop, the channel's rights and threads, the short answer's count, the marks after a reload.

Related: docs/memory/workspace/assistant-talk-line-while-working.md, docs/memory/workspace/assistant-channel-line-while-working.md
