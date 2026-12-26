---
name: assistant-looks-back-steps
description: Steps ALB1-ALB6 of the assistant looks back plan, and what an assistant sees of its own work today: the Studio as text and in the browser, the canvas, after a card is applied
priority: 7
---

Plan: `plans/assistant-looks-back.md`. Functions named here: found in code 2026-12-26, read again before use.

## What does an assistant see of its work today?
- Studio: a page tool answers "ok" and warnings; `read_page` reads `pg_design_ai_base_tree()`, without the request's own operations. Two checks at the answer (`ws_ai_finish_answer()`), each sent back once. The browser's check (`PgAiCheck`) runs after the request; Pinegrap AI never reads it.
- Canvas: `read_canvas` reads a posted canvas; the server's picture (`ws_canvas_draw_now()`) is not shown to the model; `change_canvas` is applied by the browser after the answer. Only `draw_3d` shows its draft and mends twice.
- Elsewhere a request ends when it answers (`ws_ai_deliver()`); a card is applied later and nothing looks after it.
- 8 model calls a request (`WS_AI_MAX_STEPS`), two kept back. Pictures reach Pinegrap AI through `images_asked`; a model assistant takes none.

## ALB1, the Studio as text?
- `read_page` gives the page with the operations of this request, and says so; the saved page on demand.
- A tool `check_design`: the two checks of the answer step, run when the assistant asks, on the tree with its operations. Their findings as today's text.
- The rounds: two looks with mending a request, counted in the request's state apart from its calls; the answer step's own sending back counts as one. After them the card's line carries what is left, as today.
- An assistant job's own number of calls is read, not the constant.

## ALB2, the browser's check inside the request?
- With the Studio open on that page, the check the browser runs after an answer runs before it: a second kind of the wait the Console tool uses (`pg_design_ai_wait_hold()`), no question to the person, 30 seconds at most.
- The browser draws the tree with the operations and answers what `PgAiCheck` finds: Console errors, loads that failed, what is wider than a phone, menus and tabs that do nothing. As text.
- No Studio open on the page: the tool says so, and the check runs after the answer as today.

## ALB3, "Watch my screen" in the Studio and the Workspace?
- The switch, `look_at_screen` and "Also as a picture" of the panel's column, where the parity plan left them out. In the Studio the text is the canvas's own outline and the selected element, not the Studio's panels.
- With it an assistant that sees gets a frame of what the person looks at, after a change too. By the person's switch only.

## ALB4 and ALB5, the canvas?
- ALB4: after `draw_canvas` and `edit_canvas`, where the server drew the picture, it is shown to an assistant that sees on its next call. For every assistant a check of the drawing as text: a layer outside the artboard, words wider than their box, a layer wholly covered, an empty one. Two rounds.
- ALB5: `change_canvas` on the canvas a person has open is applied by the browser inside the request, through the same wait: it answers which operations it refused and why, and sends the picture after them.

## ALB6, after a card is applied?
- No request starts by itself. When a card that made or changed a page, a post, a product or a canvas is applied, the kind's own check runs on what now stands (the Studio's check for a page; links, files and empty fields for a post).
- Findings: the card reads "Applied · 2 things to look at" with "Fix what is found", which asks again with the findings, as the Studio's button does. Clean: "Applied" alone.
- A job that holds "For this job" goes on by itself to mend, inside the job's own limit (`WS_TALK_JOB_MOST`) and two rounds a card.
- In any window an assistant reads its own cards of the same request before it answers.
