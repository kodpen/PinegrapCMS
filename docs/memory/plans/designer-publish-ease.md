---
name: designer-publish-ease
description: Plan (owner 2026-12-12): the visual designer's Publish sheet made easier: changed pages only, one main button, suggestions put right in the window, View page after publishing; steps PE1-PE5
priority: 6
---

## What is asked?
- Owner (2026-12-12, `workflow/decisions-made-product-219.md`): the Publish sheet strains. A finding such as a missing H1 took minutes to put right on a first try, and a person who came to edit one page cannot easily see it on the site after saving.
- The sheet as it is today: `designer/designer-publish-sheet.md`, `designer/designer-publish-overview.md`.

## What does it never do?
- Change which pages open ticked, what "Publish" writes, the hold of an unticked changed page, the blocking table, "Publish anyway" and its reason, a held row, or a request the save sends.
- Add a table, a column, an endpoint or a button on a bar. The check still runs only in the sheet (`designer/designer-light-and-simple.md`).

## Which steps? (claim as `[plan:designer-publish-ease] <step>`)
One after another: they share `assets/js/pg_designer_publish.js` and the sheet's markup in `includes/designer_screen.php`. What each builds: `designer-publish-ease-steps.md`; how it looks: the drawing, `designer/designer-publish-ease-drawing.md`.

- PE1 (M) The pick view: pages going on the site first, unchanged pages folded, one main button and a "More" menu. Screen step.
- PE2 (S) After publishing: "View page" and "Copy link". Screen step, after PE1.
- PE3 (M) Suggestions as the window's second view, each with how to put it right; a one-press fix for a missing H1. Screen step, after PE2.
- PE4 (S) "Show me": a card over the canvas that walks through the findings. Screen step, after PE3.
- PE5 (S) Close-out, after the four.

## What does every step keep?
- The sheet's and the check's tests green (`tests/designer_publish_sheet_test.php`, `tests/designer_publish_check_test.php`, `tests/designer_publish_findings_test.php`); a changed sentence changes its test in the same PR.
- Texts through `lang()` in the hidden `data-sdp-text` spans for `pg_designer_publish.js`, `_sdT()` in the part; Turkish with `tools/tr_add.php`.
- Opened on a sandbox with a design of forty pages and one of two, a page with a blocking finding, a held row and a new version; at 1440 and 390 px; keyboard only once; "Screen check" filled.
- What the sheet costs at opening is measured before and after and written into the PR.

## What is left out?
- Marking the changed words inside a changed line of Compare's Code tab. Its window leaving the screen is bug issue #15261.
- "View page" for a page that shows a record: it has no address of its own.
- Component field leftovers and `unreached`, still not asked by the sheet (`designer/designer-publish-check-results.md`).

Related: docs/memory/designer/designer-publish-ease-drawing.md, docs/memory/workflow/decisions-made-product-219.md, docs/memory/plans/designer-publish-ease-steps.md, docs/memory/designer/designer-publish-sheet.md
