---
name: designer-check-for-issues
description: The Studio's "Check for issues" window (#15612): every page's Publish check findings in one window, its six groups, a row's Show, Check again, where it opens and who gets it
---

## Where does it open, and for whom?
- The top bar's clipboard button `#sd-issues-btn` (left of Publish) and "Check for issues" in the command list (`act_issues`). Both call `_sdIssuesOpen()`; it waits with a toast while shared components load, as Publish does.
- Part `issues` (`includes/designer_parts/issues.php`: `pg_design_issues.js`, `style_designer_issues.js`), handed on the condition `publishcheck`: full access, drafts ready, not a component alone. The button is printed on the same condition (`designer_screen.php`).

## What does it check?
- Every page of the design (`K.pages` with a tree), each by the Publish check part (`publishcheck` `check()` then `state()`): the same audit, links' map read, `seo_check` render (search engines, accessibility, weight) and starters' samples. Nothing is run twice or reworded; the answer is kept per page until the page changes (`designer-publish-check-results.md`). Ignored findings stay out, as in the sheet.
- The pages take their turn in the Publish check's queue, four at a time; closing the window or "Check again" drops the waiting ones (`designer-publish-check-queue.md`).
- A row's words come from the part's `words(key, finding)`: the sheet's sentence, the element's path ("Main › Hero › Button") and its how-to line.

## Which groups?
- `PgDesignIssues.groups()`: Accessibility and HTML (`a11y`), Links (`links`), Search engines (`seo`), Before publishing (`weight` and `content`), Classes, Inline styles (the window's own, read from each page's tree; added to a page's findings only when its Publish check ran).
- `gather(pages)`: rows by group, blocking first, then the pages' order; counts per group; a check that failed named per group as "This check could not run on: …", not counted; a page whose check could not run listed as "Could not be checked: …".
- `pick(sum, want)`: the group kept across "Check again" when it still has something, else the first with findings.

## What does a row do?
- Red mark "Blocks publishing" or amber "To look at", the sentence, page › element path, how-to line, "Show": the window closes, then `publishcheck.go()` opens the page and selects the element (`_sdSelectFound`), or opens Page settings for a finding of the page; a toast when the element is gone. No walk card.
- "Check again" (`publishcheck.forget(keys)`) drops the kept answers and checks every page again. Empty: "Nothing was found".

The window's own Classes and Inline styles checks and their buttons: `designer-check-for-issues-own.md`.

Test: `tests/designer_issues_test.php`.
