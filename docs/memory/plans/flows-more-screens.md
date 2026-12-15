---
name: flows-more-screens
description: Plan flows-more, its screens in words and the rules of each part: the top to bottom layout, opens and clicks in Counts, a split's winner, flow variables, the counted return arrow
---

## How is the top to bottom layout put together? (FX1)
- The canvas tools get a segmented control of two icons, "Left to right" and "Top to bottom", beside Tidy up. The choice is a key of the graph JSON, so a version keeps its own.
- Switching asks once "Lay the boxes out again?" and runs Tidy up; without it only the arrows' ends move. Top to bottom: an arrow leaves a box's foot and enters the next one's head, outcomes spread along the foot, a For each body's frame grows downwards.
- The List view, the phone forms and the mini window do not change.

## Where are an e-mail's opens and clicks shown? (FX2)
- In the Counts view, on a Send an e-mail box: a second line under the box's count, "Opened {n} · Clicked {n}", each a share of what was sent on hover. Its drawer lists the links by clicks.
- Read from what the mail log already counts; a box whose mail is not tracked shows no second line.

## How does a split pick its winner? (FX3)
- The Split card gets "Pick the winner" (off at first): what counts (the next e-mail's clicks, or the run reaching a chosen box) and after how many runs an arm (50 to 5,000).
- The winner is the arm with the best share among the first runs of each arm, so the answer never changes once it is reached. From then every run takes the winner's arm; the percents stay as typed.
- The box then shows a "Winner" tag on that arm and the shares in Counts.

## What is a flow variable? (FX4, FX5)
- A named value kept on the flow between runs: a number or a text of up to 255 characters, twenty a flow at most, declared with a start value.
- The flow's card gets a "Variables" group: one row a variable (name, kind, value now, when and by whom it last changed), "Add a variable", and a pencil that lets a flow editor correct the value; each correction is a line of the flow's history. State a person can see and correct is what the earlier refusal asked for.
- A "Set a variable" box: the variable, then "Set to", "Add" or "Subtract" and a value. Add and Subtract are one UPDATE, so two runs at once both count.
- Every box is offered each variable beside the run's values; it is read when the box runs. Try reads the values and writes none. A new version keeps the value of a variable with the same name and kind.

## What is a return arrow? (FX6, FX7)
- An arrow drawn to a box before it. Dropping it opens a small form on the arrow: "At most {n} times" (1 to 50, required). The arrow is drawn dashed around the boxes it returns over, with a "↺ {n}" pill.
- The boxes between its ends run again at the next pass, as a For each body's do. After the last return the arrow is not taken and the box's other arrows go on, so a return arrow always sits on an outcome beside one that leaves.
- Refused by the graph check: a loop with no counted arrow, two return arrows over the same boxes, a return that cuts through a For each body.
- The run view shows a returned box with its pass ("2 of 5"); the List view prints "then back to {box}, at most {n} times".
