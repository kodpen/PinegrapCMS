---
name: designer-publish-overview
description: Start file of the visual designer's Publish sheet and its Publish check: what they are, the decisions that bind them (made easier 2026-12-12), their parts by label, which file holds each part
---

## What is it?
- Publish in the visual designer opens the Publish sheet: the pages going on the site first as cards, the unchanged pages folded into one row, one main button "Publish {n} pages" and a "More" menu; the ticked pages go on the site in one save (`designer-publish-sheet.md`). A held row (an experiment's variant, a bundle's draft, a draft waiting for approval) goes only with "Publish anyway" and a reason (`designer-publish-sheet-held-row.md`).
- The Publish check (#11518, #11528, #11537, #11577, #11607) gives each ticked page a result, "Ready to publish" with "{n} suggestions", or "{n} blocking", and its findings in five groups: Links, Accessibility, Search engines, Weight, Content.
- Made easier in plan `designer-publish-ease` (PE1 #15266, PE2 #15269, PE3 #15271, PE4 #15277): the pick view, "View page" after publishing, the suggestions view with the H1 fix, the "Show me" card.

## What binds it?
- Owner (2026-11-24): the check goes in, no new bar button, defaults need no choice, parts load on first use (`designer-light-and-simple.md`). No table or column: what a page keeps (an ignored finding's reason) lives in its tree.
- Owner (2026-12-12): the sheet strained (a missing H1 took minutes, a page was hard to see on the site after saving); it was redrawn for ease and the drawing approved (`workflow/decisions-made-product-219.md`). A finding that blocks nothing is a suggestion, shown quietly; only a blocking one is red.
- Kept by that redraw: which pages open ticked, what Publish writes, the hold of an unticked changed page, the blocking table, "Publish anyway" and its reason, held rows, the one save and its requests. No table, column, endpoint or bar button was added.
- No existing check is rewritten: each is read into one finding shape. A check that cannot run says so and blocks nothing; four pages are checked at a time (`designer-publish-check-queue.md`). Weight never blocks.

## Which file holds what?
- Pick view (head's count, cards, unchanged row, More, phone sheet): `designer-publish-sheet-pick-view.md`. After publishing ("View page", "Copy link", "View"): `designer-publish-sheet-view-page.md`.
- Pages checked, a card's result, a path that selects the element, a blocking page: `designer-publish-check-results.md`. The suggestions view and "Make it the H1": `designer-publish-sheet-suggestions.md`. The card over the canvas: `designer-publish-show-me-card.md`.
- The finding shape, the blocking table, a failed check: `designer-publish-findings.md`. "Fix", "Show me", "Ignore on this page", the Weight bars and unused rules: `designer-publish-check-fix-ignore.md`.
- The weight measure and budget: `designer-publish-weight.md`; what `seo_check` answers: `designer-publish-weight-seo-check.md`. The Content group: `designer-publish-content.md`.
- The drawings, their values and the owner's words on them: `designer-publish-check-drawing.md`.
- "Check for issues" by the top bar's Publish gathers every page's Publish check findings in one window (#15612): `designer-check-for-issues.md`.

## What is still open?
- Component field leftovers and `unreached`: built in the reader, but the sheet never asks (`designer-publish-check-results.md`).
- "View page" for a page that shows one record: it has no address of its own. Marking the changed words inside a changed line of Compare's Code tab: not built.

## How is a new check added?
- Its answer read into the finding shape in `pg_publish_findings.js` (one reader, a group, a code; blocking only through the fixed table), asked in `style_designer_publishcheck.js` `_pcRun()`, its words through `_sdT()`, a how-to line in `_pcHow()`; a fix through `_pcFixer()` and `_sdPageEdit()`.
