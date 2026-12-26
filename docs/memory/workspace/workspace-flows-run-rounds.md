---
name: workspace-flows-run-rounds
description: The rounds of a loop in the run view of the Flows canvas: how a box run more than once is counted, how an earlier round is picked, what follows the pick and which round Try again and Skip act on
---

## How does the run panel show a box a loop ran more than once?
- The panel's answer lists a row for every pass of a box (`steps[].pass`), so the rounds are picked in the browser alone (`assets/js/workspace_flow.js`). Before, only the last row could be seen.
- A box with more than one row carries "Round 2 of 5" on its card and in the outline; its panel has a line with the count, "Previous round" and "Next round".
- One pick holds for every box of the same loop (`roundKey()`: the For each box, or the box itself on an arrow that leads back), so the values a box received are those of the round shown.

## Which round is shown first?
- The last one, as before, and it goes on following the run while nothing is picked. Picking the last round lets go of the pick.
- The pick is kept while the run is read again and goes when the run is closed or another is opened.

## What do Try again and Skip act on?
- The server mends the box's last failed row, so both buttons show only on the last round.

## What is not there?
- The filled title of a box a loop ran more than once: the answer gives one title a box ([[workspace-flows-run-starter]]).

Related: [[workspace-flows-run-view]], [[workspace-flows-for-each-canvas]], [[workspace-flows-return-arrows]]
