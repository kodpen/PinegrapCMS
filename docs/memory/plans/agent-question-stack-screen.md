---
name: agent-question-stack-screen
description: Plan agent-question-stack, how the stack is put together: where it stands, the layers (four at most), the open card, the answer's line, the keyboard
---

## Where does it stand, and for whom?
- In `.ws-composer-wrap`, right above the message box, at its left edge, `--ws-flow-col` (34rem, a poll's width) wide at most and never wider than the box, in every conversation that has one. Only for a person a waiting question asks (`can_answer`): its mentions, else the channel's owners. A reader who is not asked gets no stack and sees the question as today, in its box; with none waiting nothing is drawn.
- It holds the channel's and its discussions' questions, oldest first.

## How are the layers drawn?
- The open question is the card on top. Under its lower edge one thin layer shows for each further waiting question: each 4 px lower, 8 px narrower a side and a shade darker than the one above it (3 px and 6 px under 576 px).
- Layers = waiting questions, four at most, the front card counted: six waiting draw four, three draw three, the last one is a card alone. Motion, 180 ms, none with reduced motion: the answer's line drops into the conversation, the next card rises 6 px as it fades in, the layers close up by one.
- The front card: `--pg-surface-1`, hairline, `--pg-shadow-float`; at most half the pane high: the option rows scroll.

## What does the open card hold, top to bottom?
- Head, as `cardHead()`: the round tile (`bi-robot`, amber) and "Agent question" with the amber "Waiting for you" pill (`plans/agent-question-stack-phone.md`), the quiet line "<agent> asks you · <time>" (a discussion's: "Discussion: <name>"; "Multiple choice" with several answers). At its end the pager "1 / 6" between two round icon buttons ("Previous question", "Next question", off at the ends, not drawn for one question), then the fold button (chevron down, "Fold the questions").
- The question, its own picture as a thumbnail at its left (104 px wide, 76 px under 576 px) that opens the viewer.
- The option rows as the box draws them, each with a small number mark in front.
- "Other": the "Write your own answer" field with Send (the one filled button) beside it; Send also for several answers.
- Foot under a hairline: the box's sentence and the quiet button "Open in the conversation" (jumps to the message; a discussion's opens the discussion).

## What happens on an answer?
- Nothing answered stays on the stack (`workflow/decisions-made-workspace-93.md`): the card leaves and the next question comes to the front at the same place in the order; with none left waiting the stack is gone.
- The answer is the new line at the end of the conversation (`-rules.md`): a teal round check, "<name> answered", the question quiet on one line, the answer strong at its end, on a faint teal ground; a press opens the question.
- The line ends in a chevron ("Show the question and the answer"): a press opens it in place to the whole question, the answer with its description, who asked, and "Open in the conversation". Read only: no row can be pressed, nothing is answered again; anybody who reads the line may open it. The line's own data carries these words, so opening asks no server.
- A refusal (answered meanwhile, taken back) shows as a line of the stack and the question leaves.
- A look adds a new question at the end, never changing the card in front or opening a folded stack. One answered elsewhere, taken back or deleted leaves.

## The keyboard?
- Tab reaches the stack before the message box; in it Left and Right change the question, 1 to 9 press that row (never while the words field has the focus), Escape folds and focuses the message box. A live region says "Question 2 of 6".

## Which Design examples parts?
- Channel card head and foot, poll rows, round icon buttons; the layers and the answer's line are the new "Question stack" pattern (AQS2).

Related: docs/memory/plans/agent-question-stack.md, docs/memory/plans/agent-question-stack-phone.md, docs/memory/workspace/workspace-channel-cards.md
