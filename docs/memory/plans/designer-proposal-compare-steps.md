---
name: designer-proposal-compare-steps
description: Steps AC1 to AC5 of the plan designer-proposal-compare: the tree a proposal would give, Compare's given side, the card's Compare and the window's Apply, the link from a channel, the close-out
---

## Which steps?
- AC1 (`free`). The After tree. Panel actions beside `ai_apply` and `ai_apply_page`: the same apply, asked not to write, answering the tree and the details it would give or the refusal Apply would give; the proposal stays as it was. One function for both, so a preview can never differ from the apply; `POST /design/proposals/{id}/apply` keeps its dry run on it. Tests red first: same tree as the apply, no row and no file written, each refusal.
- AC2 (`free`). Compare's given side. `_sdCompareOpen(opts)` takes a side that is a tree handed to it, with its name and second line, its widgets and, for the foot, a sentence and one action button; the choosers and "Load this revision" stay away for such a pair. The reader and the pictures are untouched. Node tests in `tests/designer_compare_look_test.php`. Screen step.
- AC3. The card and the window. "Compare" on the card (a page on the canvas, another page of a set, a held one); the window's Apply runs the card's Apply; the details rows; the two states (cannot be applied, changes nothing). Labels through `_sdT()`. Screen step at 1440 and 390 px, with a proposal that changes words, one that changes the look and one that changes details.
- AC4. From a channel. The line an agent's proposal leaves in a Workspace channel gets "Compare in the designer": the Studio opens on that page with the Assistant tab on that card and the window open. A page somebody else has open follows the held card's rule. Screen step.
- AC5. Close-out: `designer/designer-proposal-compare.md` and the Assistant's and Compare's overview lines; the agent guide's designer topic names the window in one line; the plan's files are deleted.

## What order, and what size?
- AC1 and AC2 side by side (server, and the `compare` part); AC3 after both; AC4 after AC3; AC5 last. `designer_ai.js` is held by AC3 and AC4 in turn.
- Each step is one PR of about 1,000 product lines at most; AC3 is cut in two (the button and Apply, then the details rows and the states) if it grows past that.

## What is not built?
- No picture of the change in the channel itself, and no apply from the channel: the window lives in the Studio.
- No second look for a set: each card compares its own page; Apply all stays as it is.
- Comparing an applied proposal with the page before it: History and "Compare with the live page" already do that.
