---
name: screen-step-fixes-what-it-meets
description: Working rule (owner 2026-11-29): a step that changes an old screen fixes what it meets on it in the same PR, a part not yet in the look or a fault; what does not fit is named, never passed in silence
---

## What did the owner say?
- Owner (2026-11-29, in the architect's window): "eski sayfalarda değişiklik yapan ajan eski bir arayüz öğesine veya bozulmaya denk gelirse onu da düzeltsin. yani bir şey eklerken başka birşeyi atlayarak düzeltme yapmasın."
- It widens his decision of 2026-11-27 (`decisions-made-product-118.md`: a screen a feature adds a part to is brought to the look in the same work) from the look to faults, and from a feature to any change, a fix included.

## What is the rule?
- A step that changes what a screen shows looks at the whole screen when it opens it (`screen-step-opens-screen.md`) and fixes in its own PR what it meets there.
- A part not yet in the panel's look: an old button or field class, a table drawn by hand, an inline style, a jQuery dialog. It takes the recipe of the Design examples screen (`ui/screen-composition-rules.md`).
- A fault: a PHP warning or notice in the page, an error in the browser's console, a control that does nothing, a text not translated, a layout broken at 390 px, a state drawn wrong (nothing at all, all done).
- The screen keeps its fields, its rights and what it saves.
- Each is a line under the PR's "Side changes in the same flow".

## What when it does not fit the PR?
- Past the size of a small PR (Working mode 5): inside a plan the architect is asked for a step of its own, before the feature's part; outside a plan the worker opens a `bug` issue (the screen, the fault, how to see it) and names it in the PR.
- A fault whose fix is a decision (what the screen should do, a schema change): asked of the architect (Working mode 10).
- A part in a file another open PR holds is left to that PR and named (`claim-work.md`).
- Never passed in silence: what was met and left is a line of the PR with its reason.

## What are the architect's readings, not his words?
- "Old page" is any screen the step changes, not only one from before the look: a fault is fixed on a new screen too.
- "Meets" is what shows on the screen in the states the step opened, not a hunt through the code behind it or through other screens (`bug-hunt.md` gives those out).
- An old part is one the Design examples screen has a recipe for; one it lacks is asked of the architect as a design example (`screen-described-in-plan.md`).

## Why was the decision of 2026-11-27 not enough?
- It stood only in the decisions list. No worker's brief, `CLAUDE.md` or the PR template named it, so a step read it only when its plan repeated it (one plan did, `sales-channels-global`).

Related: docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workflow/decisions-made-product-118.md, docs/memory/ui/screen-composition-rules.md, docs/memory/workflow/merge-review.md
