---
name: design-work-session
description: Who draws a screen's sheet or drawing (owner 2026-11-30: the session the owner assigns, on Fable 5.2 or stronger); which sheets are drawn, what a designer sheet shows, the cost
---

## Who draws a screen's design?
- Owner (2026-11-30): designs, a plan's sheets and drawings, are drawn by the session the owner assigns, and that session runs Fable 5.2 or a stronger model. No other session draws one on its own.
- Nobody approves a sheet. A designer plan's screen step waits for its sheet's drawing to land (`decisions-made-product-106.md`, `designer-sheet-rules.md`); everywhere else a screen is described in words in its plan and no step waits for a drawing (`screen-described-in-plan.md`).
- A part with no model on the Design examples screen: `architect-draws-new-part.md`.

## Which sheets are drawn, and how is a new one claimed?
- Every sheet named so far is drawn: DD1 to DD11 of the designer plans, DD12 to DD21 of the levelled features, DD22 to DD26 of the Options census (`designer/options-panel-census.md`), the home, the editor's frame and the Sketch tool (#11903, the last). The plan that listed them is closed.
- A new designer plan's screens are drawn before its steps: one sheet, one docs-only PR, claimed under its own plan; a green one lands alone. A sheet that holds the most waiting steps comes first. What a sheet holds and what waits for it: [[designer-sheet-rules]].

## What does a designer feature's sheet show besides its screen?
- By `designer/designer-light-and-simple.md`: the menu row the feature is opened from, drawn in its menu as it is today; the start with no choice made; the second level behind "More" where the plan has one; the first-use line with "Got it"; the designer's frame around the new part as it is today; the narrow width.
- A sheet that would need a new button in the page bar, the canvas bar or a panel's head stops there: the architect decides.

## How is the cost kept down?
- Every call of a session reads its whole context again, and a picture stays in that context until the next compaction: the architect's session stood at 322,600 tokens of its 400,000 window on 2026-11-23 (`quota-use-measured.md`).
- So a sheet is written as HTML from a committed sheet as the model, rendered by a script, and looked at once per theme at device scale 1; no picture is opened again to answer a question, and none is sent to the owner unless he asks.

Related: docs/memory/workflow/designer-sheet-rules.md, docs/memory/workflow/screen-described-in-plan.md
