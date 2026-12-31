---
name: site-run-check
description: The check of a "Describe it" run before "Site is ready" (SC7): sample buttons and renamed links fixed, every made page through the Publish check, what is left named on the last line
module: output
---

## When does the check run?
- After the site kit (`site-kit-run.md`), or after the last plan page when the plan has no kit: `review()` in `style_designer_siterun.js`, line "Checking the pages before they are ready". Only once a run; Stop during it ends the run as made ("Your site is made").
- A host without `review` (the tests' stand-ins, an older core) skips it.

## What does it fix before checking?
- Sample buttons: a Button (`componentType: 'btn'`) with "#" or no address on a plan page leads to the page standing for the kit's contact page (`kit.stands.contact`), else the plan's first page, else its second, never the page itself (`buttonTarget()`, `buttonLinks()`). Shared components are not touched. #17329 found every starter button on "#".
- Renamed pages: a plan page whose draft tab took another name than the plan's address; links and buttons on the plan pages and in the run's header and footer to the old address take the new one (`renames()`, `relink()`).

## How are the pages checked?
- Every made page, the plan's tabs and the kit's (`keys` the kit's answer adds; its e-mail pages left out, their links are filled when the mail is sent), goes through the Publish sheet's check, one page after another: the part `publishcheck` (`check()`, `state()`), host `review` = `_sdSiteRunReview()` in `style_designer.src.js`. Drafts are not saved, so the server's render (search engines, weight) is not asked; the links' map read is.
- A missing H1 is fixed as the sheet's "Fix" does (the first heading made the H1, one undo step of the page).
- What is left is counted by `left()`: `link_broken` and `link_empty` (links that lead nowhere), `form_no_action`, `h1_missing` not fixed.

## What does the last line say?
- "Check before you publish: About: 2 links lead nowhere, a form sends nothing, no H1." (`reviewLine()`), a plan page by the run's own name; a page already named for its form (`sketch-form-band.md`) is not named again for it.
- A check stopped, failed or that answered no page: "The pages were not checked: run the Publish check before you publish." It read as a clean check before.
- A page a check got no answer for (503, 403, a broken connection, a check that gave up): "2 pages could not be checked: run the Publish check before you publish." (`unreadLine()`), after what the other pages have left. It read as a page without findings before.
- Architect (2026-12-31): no answer is not clean. `_sdSiteRunReview()` gives each row `unread` from the part's `state().sum`, the `summary()` the Publish sheet reads (`designer-publish-check-results.md`); a page closed meanwhile is not counted.
- Stopped or refused once every plan page is made (the kit failed): "6 pages are made.", not "the others wait as sketches".
- Then "Legal pages left for later: Cookie Policy." for the plan's "Later" rows (`site-plan-legal.md`).

## What else came with it?
- "Write the texts" writes a Button's label too (asked as a link's, at most four words; `_saItems()` in `style_designer_sketchai.js`). #17329 found the starter buttons left as "Learn More".
- A free photo's size on its picture (`site-photos.md`).

## Tests?
- `tests/site_run_test.php`: the pure parts, a Node run with a stand-in review (order after the kit, buttons, the line, the later rows), the wiring. `tests/sketch_ai_test.php`: a button's label in the items.
