---
name: assistant-card-redraw
description: Plan (owner 2027-01-01): the dashboard's Assistant card drawn again for every assistant of a site, not Claude alone: its states, one writing box, a job to any of them, the foot; steps ASC1-ASC4
priority: 6
---

## What is it for?
- Owner (2027-01-01): the card was built on Claude; a site now has other assistants too. "asistan kartını baştan çiz ve sun yetenekleri yazılımın son haline uysun." And: "hiç bir yapay zeka bağlı değilse tüm seçenekleri sunsun".
- His yes to the drawing: "çizimleri gördüm onaylıyorum görsellerle bir plan hazırla ki işçiler doğru yapsın" (`workflow/decisions-made-product-500.md`).
- The drawing: `ui/dashboard-v2-ai-card-drawing/card.html`, with `card-dark.jpg` and `card-light.jpg`; its boards and pins: `ui/dashboard-v2-ai-card-drawing.md`.
- Priority 6: the owner's own request; it does not hold the release, so no 7.

## What holds for every step?
- No schema change, no new permission, no endpoint that writes: the card reads, and sends through the Workspace's own actions.
- The sheet wins over words. A step builds the parts of its pins with the classes and measures of board 6 and moves their rules from the drawing's `drawing.css` into the "Assistant card" section of `pg_dash.src.css`, tokens only.
- A step opens the dashboard on its own sandbox and holds the card against the drawing's picture in both themes, at the card's wide and narrow widths and at 360 px, before `ready`. The PR's "Screen check" ticks each pin of the step by its number.
- Texts: English in `lang()`; the Turkish is the sheet's, letter for letter, added with `php tools/tr_add.php`; the other three languages in the same PR.
- What stays: the digest's states (`ui/dashboard-v2-ai-card-digest.md`), what the field asks (`ui/dashboard-v2-ai-card-ask.md`), the card of a person whose "May use assistants" is off (the digest and what waits, no box, the note), which proposals count, who sees the card.
- Pure functions first, their tests in `tests/dashboard_v2_ai_test.php`, red first where behaviour changes.
- In words: `assistant-card-redraw-screens.md` (ASC1, ASC3), `assistant-card-redraw-job.md` (ASC2).

## Which steps?
Claimed as `[plan:assistant-card-redraw] ASC1 — …`. The plan's holder marks lines `free`; a line without the word waits. One card, one file: each waits for the one before it.

- ASC1 (M) `free` The card's shape hangs on "an assistant is ready", not on Claude: the header chip, the digest under any writer, the "Claude is not connected" notice and the pitch gone, the state with four tiles while no assistant works, "Sizi bekleyenler" as one list. Boards 1, 2, 4, 5; pins 1-3, 5-8, 18-21, 24, 25.
- ASC2 (M) `free` after ASC1: the one writing box with "Sor / İş ver" and the assistant picker; a job to any ready assistant or agent. Boards 1, 2, 3, 5; pins 4, 9-11, 15-17, 22.
- ASC3 (S) `free` after ASC2: the foot: faces, who works, the Pinegrap AI allowance left, "Asistanlar ve ajanlar"; the gallery's text. Boards 2, 5; pins 12-14, 23.
- ASC4 (S) after all, by the architect: `ui/dashboard-v2-ai-card.md` and its `-claude-off`, `-ask`, `-digest` files written anew, the drawing's folder and this plan's files deleted.

## In which order?
- As numbered: all three change `cards/ai.php`, `pg_dash_cards_assistant.js` and the card's CSS section.
- Every decision of the owner is made; no step waits for an answer.

## What is left out?
- Site Settings › Assistants and agents, the docked Assistant column and the Workspace are not drawn again.
- A job is still a message in a channel: the card starts no work of its own and approves nothing.
- The note on agents while no application agent is active stays (`workflow/decisions-made-panel-13.md`), above the foot; the four tiles' state leaves it out, its Agent tile says the same.

Related: docs/memory/plans/assistant-card-redraw-screens.md, docs/memory/plans/assistant-card-redraw-job.md, docs/memory/ui/dashboard-v2-ai-card-drawing.md, docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/workflow/decisions-made-product-500.md
