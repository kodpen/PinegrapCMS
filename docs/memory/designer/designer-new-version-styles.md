---
name: designer-new-version-styles
description: What saving a new version, a variant or a bundle's copy puts on the site at once: the design's styles, not the layout; the texts that say it, when, and how a real change is told (#19196)
---

## What goes on the site when a draft of a live design is saved?
- The layout waits. The design's styles and settings (User Styles, theme, fonts, colours, scripts) are one row for all its pages (`save_system_style()`), so a change to them is on every live page with the save, and "Discard" or "Take it back" does not bring the old ones back.
- A running experiment's variant is drawn from its draft: its layout is seen by its visitors at once too, and its Save says so.
- Architect (2026-12-24): the screen says it; the draft keeps no User Styles of its own and changed elements get no classes of their own.

## Where is it said?
- After a Save on a draft's tab, in the toast, only when something the site loads changed: `_pgDraftSavedText()`. No window to close.
- Quietly, always: the Save button's tip (`_pgDraftSaveTip()`, the toolbar's and the settings window's) while the design has a page on the site, the line under "Save as a new version", the toast of its start, the Bundles screen's description and its notice for an added copy, the help under "Variant B".

## How is a real change told?
- `_pgStylesGoLive(now, saved, offSite)` compares two `_pgStyleJSON()` texts through `_pgStylesOnSite()`: the design's name, a file switched off or empty, a file kept to drafts and a draft named beside a page in `pages` do not count.
- `saved` is `_pgLeaveStart.style` until the first save: opening a design adds rows (jQuery, User Styles) after `_styleBaseline` was taken, and compared with the baseline a plain Save said the styles had changed.

## How can a style be tried without the site seeing it?
- A stylesheet kept to the draft's page (its `pages`); it loads on the live page once the draft is published (`pg_page_copy_design_files()`).

Tests: `tests/designer_versions_test.php`.

Related: docs/memory/designer/designer-new-version.md, docs/memory/designer/design-asset-records.md
