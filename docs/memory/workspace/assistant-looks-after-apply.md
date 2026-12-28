---
name: assistant-looks-after-apply
description: After an assistant's card is applied its kind's check runs on what now stands: "Applied · 2 things to look at", "Fix what is found", a job's two mending rounds
---

## What happens after a card is applied?
- `includes/workspace/change_after_look.php` looks at what now stands. `ws_after_look_change()` is called by `changes.php` once the card is written; it picks the kind's check and keeps the result in the request's work file under `after`. No table or column holds it.
- The card reads "Applied · 2 things to look at" with the list under it; a clean one reads "Applied" alone. A check that throws is logged and the card stays "Applied".
- It adds about 1 ms for a post, a product or a page, 2 to 8 ms for a canvas of 60 layers (sandbox, 2026-12-26).

## Which check runs for which kind?
- Page: the Studio's own two (links and targets; the card's CSS), only for what the card brought. Canvas: `ws_canvas_check()` and the frames nothing fills.
- Post: its links, files that are gone and required fields left empty. An edit is looked at only where it wrote, a new post whole. An answer with HTML tags in a plain text field is told as code (`field_code`).
- Product: only what is plainly missing or broken, such as a picture that is gone or an empty price where the shop needs one.
- A new kind is a `ws_after_look_<kind>()` that returns `faults` and `more`; never a second copy of a check that exists.

## Who sees the findings and who can press "Fix what is found"?
- Whoever sees the card sees its findings. The check runs with the rights of the person who applied the card and names nothing that person could not open.
- The button starts nothing by itself: pressed, it writes the person's line "Fix what is found" into the same talk and the findings go with that request in a `findings` block. It works once a card; the server refuses a second press.
- It stands in the panel's column, the Studio's Assistant tab and a channel (`ws_ai_found_fix`). A redraw of a card must pass `mend` on, or the button is lost until a reload.

## What about a card that is a step of a chain?
- Each step is looked at as it is applied and says what was found on it (`found` in `ws_change_chain_card()` and on the older cards); a finding never stops the chain.
- "Fix what is found" and a job's own mending wait until no step is left to apply (`ws_after_look_chain_waits()`), a stopped one too: an answer is taken up once, so an early press would lose what later steps show.
- An assistant reads a chain's steps before it answers, as it reads single cards.

## When does an assistant go on by itself?
- Only in a job that holds "For this job": it mends inside the job's own limit (`WS_TALK_JOB_MOST`) and at most two rounds a card (`WS_AFTER_LOOK_ROUNDS`).

## How does an assistant know its own cards?
- A proposal is answered with `card`, what the card writes (`workspace/workspace-change-field-labels.md`). An answer written in the same turn as its proposals is held back once, until those are read (`ws_own_cards_note()`). Claude reads the same as `cards` in a dry run of its answer.

## What is not looked at?
- Page details, the CSS of the whole page, shared components, bulk changes, deletes, changes made through MCP tools and a flow's job.
- A task's cards show the list without the button. An answer taken up before its card was applied shows the findings without the button.
- "Apply in the editor" in the Studio keeps the Studio's own check.

Related: docs/memory/workspace/assistant-chain-card.md
