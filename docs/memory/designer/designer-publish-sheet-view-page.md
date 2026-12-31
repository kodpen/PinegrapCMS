---
name: designer-publish-sheet-view-page
description: The Publish sheet after publishing: one page's green tile with its address, "Copy link" and "View page"; "View" on each row now on the site; "View page" in the save's toast; the address helper
---

## What does the result show for one page?
- When the save put exactly one page on the site and nothing stayed a draft or unsaved: a 44 px green tile, "{page} is on the site", "Published just now", the address without its scheme in a 34 px row with "Copy link" (reads "Copied" for two seconds), then "Done" (quiet) and "View page" (the main button, focused, so Enter opens it). The foot is hidden (`.is-one`).
- A page with no address (one that shows a record) gets the tile without the address row, and "Done" as the main button.

## What does it show for several pages?
- A running experiment's variant has its own group, "Visitors who get the variant see it now", without "View". The three groups keep their names ("On the site now", "Stayed drafts, off the site", "Not saved: the changes stay in the editor"), as rows; each page now on the site gets "View" at its row's end. The head says "{n} pages are on the site" (`data-sdp-result-count`). "Done" stays the main button in the foot.

## Which pages does the result leave out?
- A page on the site that did not change: the reply names every page, the unchanged ones (sent as `unchanged`, written nowhere) with `draft: 0` too, and `outcome()` skips a row that is not `going()`. Before #15299 one changed page of forty listed all forty and never got the one-page view.

## What about the first publish of a new design?
- Its save answers `redirect_url` and the editor moves to `edit_system_style.php` 400 ms later: the sheet is not reported to (it keeps "Publishing…"); the success line with "View page" is carried in `sessionStorage` (`_sdCarrySaveMessages(warnings, notes, ok)`) and shown by the editor it opens (#15299).

## Where does the address come from?
- `_pgPageViewUrl(p)` in `style_designer.src.js`, the helper the page settings' address and the Preview menu's "Open on the site" use: `OUTPUT_PATH` + the saved name, each part encoded. The sheet asks it through `bridge.view(key, id)`; `PgDesignerPublish.outcome()` returns `views` beside `live` (the row's key before the save, the id the reply gave a new page; a version's is its live page's key).
- A link opens in a new tab with `rel="noopener"`.

## Which pages get no "View"?
- A draft, and a page that shows one record (`_pgShowsRecord()`: page type catalog detail, form item view or calendar event view, or a tree with a `catalog_item_view`, `form_item_view` or `calendar_event_view` widget): its address alone shows nothing.

## What does the toast get?
- The success toast of a save made without the sheet open (Ctrl+S on a page on the site) gets a "View page" link for the active page when the reply shows it written on the site (`_pgSavedViewUrl()`); the toast then stays 6 seconds. One function draws it: `_sdSavedToast(text, view, ms)`.

## Why does the editor report the save after the tabs took the reply in?
- `saveAjax()` calls `opts.reportSaved` and the toast after `_pgTabsAfterSave()`: before it a new page has no id and a renamed page's `savedName` is still the old name, so the address would be missing or wrong.

Built in #15269 (plan `designer-publish-ease` step PE2, board D); what did not change: `designer-publish-sheet.md`.
