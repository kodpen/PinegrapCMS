---
name: assistant-asks-alike
description: Plan (owner 2026-12-26): everything an assistant asks a person in a talk looks alike, and Pinegrap AI asks questions before a job as a stack of cards like the channel's agent questions; AS1-AS6
priority: 7
---

## What is asked?
- Owner (2026-12-26, `workflow/decisions-made-product-390.md`): the windows in which Pinegrap AI asks for a yes are made alike, so nobody is confused; and before it does a job it asks the person, like an agent's question in a channel, in the same stack, also with several answers.
- Today a talk asks in at least eight shapes: a proposal's card (Apply, Compare, Dismiss, Undo), the row "Apply all" and "Dismiss all", the card of a job's leave ("For this job", "This time", "No"), "Permission needed", a page design's card (Apply, Open in the Studio, Dismiss, Take back), a site settings card, a drafted flow's card, a task's card. A question's choices are no buttons there yet (`workspace/assistant-job-leave.md`).

## What does every asking card look like?
- One builder draws them all (`pgAssistantCards`), in one order: an icon and the title that says what is asked; one sentence on what a yes does; the facts as rows; the buttons: the yes filled and first, the other ways quiet, the no last. A card that cannot be undone says so in its sentence.
- A decided card folds to one quiet line that says what was chosen and by whom, with an arrow that opens it again to read; it is never answered twice.
- The words of the buttons are the same wherever they mean the same: Apply, Dismiss, Undo; "Give the permission"; "For this job", "This time", "No".
- Copied from Design examples (cards, value rows, button ranks); a difference a card has for no reason is mended in the same step. What a card decides and who may press do not change.

## How does an assistant ask before a job?
- Above the talk's field stands the stack of question cards, the channel's own (`workspace/agent-question-stack-cards.md`): at most four layers in sight, the front one answered first; a phone gets the line and the sheet. The code is shared with the channel, not copied.
- Owner (2026-12-26): "asistana sor dakinde hepsi giridikten sonra gönder olmalı ... yoksa defalarca gereksiz uyanır". In a channel each answer goes at once and the agent sees it; in a talk nothing goes until every question is answered or passed over: a choice only brings the next card forward and can be changed, and one "Send" after the last sends them all in one call, so the assistant is woken once.
- A question has two to four choices and "Other", may mark one as recommended, may take several answers, and may carry a picture as a channel's question may. An answered question is a line of the talk with the answer, which opens to show question and answer.
- The job waits while questions stand and goes on by itself at that one Send. "Go on without answering" sends what is answered and lets it go on with its best reading; it still helps. Answers not yet sent are kept over a reload.
- When to ask is the assistant's judgment, by its brief: only when the answer changes what it would do and can be read neither from the site nor from the talk; one round a job; never for what a permission or a leave already asks.
- Kept as agent questions of the talk's own channel, read by `question_stack`: no schema is expected. If one is needed the worker asks first.
- Only in a person's own talk. A flow's job keeps its own `ask_question`.

## What rides on the stack?
- The question "may I watch your screen" of `workflow/decisions-made-product-389.md` is a question of this stack whose yes turns the switch on (AS4).

## Steps
- `assistant-asks-alike-steps.md`.
