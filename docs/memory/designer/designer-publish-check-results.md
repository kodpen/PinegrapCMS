---
name: designer-publish-check-results
description: The Publish check in the Publish sheet (PC4): pages checked, a row's result, the five groups, a path that selects the element, a blocking page, its part
---

## Where does it run?
- The part `publishcheck` (`assets/js/style_designer_publishcheck.js`, bundle with `pg_publish_findings.js` and `pg_publish_content.js`), handed with the Publish sheet (full access, drafts ready, not a component alone). `_pgPublishSheet()` gives the sheet `bridge.check(keys, done)` and `bridge.findings(key, retry)`. No bar button; nothing runs while editing.
- Built in #11577; Fix and Ignore in #11607.

## Which pages are checked, and when?
- The ticked pages when the sheet opens, a page when it is ticked, all with "Select all". An unticked page has no result.
- Per page: `validateTree()` of its tree, one `prototype_map` read of its links (`PGProtoHotspots`), `seo_check` with `_sdSeoCheckBody(p, t)` (the audit panel's body, any tab) plus `weight: 1` for a saved page only, and `PgPublishContent` with the starters' samples (components' `defaultProps` and every block family's built tree, built once).
- The answer is kept per page until its tree, name, title, description, keywords or search settings change (`_pcSig()`); reopening the sheet gives it at once.

## What does a row show?
- `PgDesignerPublish.result()`, on the row's second line: "Checking…", then green "Ready to publish" and a quiet "{n} suggestions" for level `look`; red "{n} blocking:" with the first blocking finding's sentence and its button (the listing's own "Fix" or "Show me"); "Not checked" when the part could not run. The foot says "Checking {n} pages…"; Publish stays off while a ticked page is checked (`plan().waiting`).
- "{n} suggestions", "See them" and "Not checked" open the page's findings as the sheet's second view (`designer-publish-sheet-suggestions.md`).

## How are the findings shown?
- A segmented row of "All" and the five groups in `PgPublishFindings.groups()` order with their counts; a group with nothing is dimmed (`designer-publish-sheet-suggestions.md`). A failed check: a note naming its group, "This check could not run. It blocks nothing." and "Try again" (forgets the kept answer, checks again).
- A page not saved yet: Accessibility and Search engines say "The rest of this check runs once the page is saved."
- A card (`designer-publish-sheet-suggestions.md`) names the element by its path from the page's top ("Main › Hero › Button", a shared component's name first). Its buttons: `designer-publish-check-fix-ignore.md`.

## What does a press on a path do?
- The sheet closes (`PgDesignerPublish.close()`), `_sdSelectFound(key, node, shared)` opens the page's tab and selects the element; one line at the bottom over the canvas repeats the sentence with "Back to Publish", which reopens the sheet with that row open (`bridge.reopen`). It goes with Escape or the next press elsewhere.

## How is a blocking page published?
- Its box is off and empty, the name dimmed; "Publish anyway" ticks it and asks "Why is it published with a blocking finding? The reason goes to the Site Log." (500 characters). Left out, a changed live page is held out of the save, a draft stays a draft.
- `plan()` gives the reasons as `checks` (apart from the approval `reasons`); the editor sends `publish_check_reason` with the page; the save writes it to the Site Log when the page ends on the site (`pg_designer_publish_check_reason()`). Anyone who may publish may do it.

## What is not wired yet?
- Component field leftovers: `read()` takes `sources.leftovers`, blocks on them and Fix exists, but the sheet never asks; source `PGComponentOverrides.leftovers` (`component-overrides-model.md`).
- `unreached` (no link leads to the page): no editor source gives it.

## What does it cost?
- At opening: core +0.9 KB, `pg_designer_publish.js` +8.4 KB (+2 KB gzip), +6.9 KB (+1.5 KB gzip) more with the pick view; the part, 19 KB (7 KB gzip), at the first check.

Tests: `tests/designer_publish_sheet_test.php`, `tests/designer_publish_check_test.php`.
