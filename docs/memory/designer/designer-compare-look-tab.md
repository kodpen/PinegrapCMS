---
name: designer-compare-look-tab
description: Compare's Look tab (part compare, CL2): its sides, what Load this revision loads, the pictures drawn by compare_render, the slider, Side by side, the width, the states, History's choosers
module: seo_draft
---

## Where does the Compare window live?
- Designer part `compare` (`includes/designer_parts/compare.php`, `when` always): `pg_compare_changes.js` (the reader), `pg_compare_look.js` (`window.PgCompareLook`, the pure rules) and `style_designer_compare.js` (the window). The core keeps `_sdCompareOpen(opts)` and `_sdRevisionOpenCompare(pageId, no, done)`, History's row button.
- `opts`: `pageId`; `left` / `right` as `now`, `live` or `rev:<no>` (default `live`, `now`); `history` (the revision whose row opened it: head, choosers, "Load this revision"); `done`. The Activity tab (`designer-activity-tab.md`) opens it with `left: 'rev:<n-1>', right: 'rev:<n>', history: n`.
- A side handed as a tree: `designer-compare-given-side.md`; a proposal's After: `designer-proposal-compare.md`.

## What does "Load this revision" load?
- The side holding `rev:<history>`, the revision whose row opened Compare: the left from History's row, the right from an Activity row (the version before it is left); when the choosers moved it off both sides, the left side if it is a revision, else the button is off (`PgCompareLook.loadSide()`).

## What is the page on the site?
- The tab's stored tree: `PgCompareLook.liveTree(p.baseline)` (tree JSON, `|`, settings). For a page not open in a tab, the newest revision. A draft page (`page_draft` with drafts ready) or one never saved has none: the reader's `new`.
- A stored side not read (a deleted revision) is unreadable, never `new` (`PgCompareLook.readable()`, #17094); its picture: "… could not be drawn."
- "since …" is the newest revision's time from `revisions_list`, fetched when the window opens.

## How is a picture drawn?
- Panel action `designer/compare_render` (`page_id`, `tree_json`, `widgets`; clean in `pg_page_cache_panel_sub_actions()`): `pg_seo_check_draft_render()`, the stored title, the session lent empty, `data-pg-node` on each element. Nothing written, no visit counted. `html: ''` when it cannot draw (view mode, a refused tree): the editor draws it (`_sdPreviewDocHtml()`).
- The draft side sends the editor's system widgets (`_sdSeoCheckBody()`), as the Preview; every other side shows the stored ones.
- The frame is `sandbox="allow-same-origin"` (never `allow-scripts`) with `srcdoc` and a `<base>` (`withBase()`), so the window reads the page's height. The left picture first, the right once the left loaded or failed; 12 s without `load`: "… could not be drawn." and "Try again" (that picture only).

## How do the slider and Side by side work?
- Both pictures are the whole page, one over the other in one scroll box, scaled down (never up); the right one is clipped with `clip-path: inset(0 0 0 <pos>%)`. The handle starts at 50; drag, a click on a picture, arrows (2, Shift 10), Home and End. Not kept.
- Side by side: the two next to each other, each under its name, in the same scroll box. Width: Desktop 1280 px or Phone 390 px. The form and width chosen last are kept in localStorage `sd-compare-look`. A switch scrolls to the chosen row's element again, else keeps the same share of the page (`keepScroll()`, #17094).
- `new`: the draft alone with "This page is not on the site yet. This is the draft alone.", no handle, no Side by side. `same`: the left picture alone, no handle. Under 768 px the window fills the screen and shows the slider alone at phone width.

## What does the foot say, and what is the Code tab?
- The count of the reader's rows: "7 changes between the page on the site and the draft." (live against now), else "… between the two versions."; "Nothing has changed.", "The whole page is new.", or the unreadable sentence. The list beside the pictures: `designer-compare-what-changed.md`.
- "Code": the line diff of the two sides' markup, drawn when first shown (`designer-compare-code-tab.md`).

Tests: `tests/designer_compare_look_test.php` (Node).
