---
name: popover-orphaned-control
description: A hover popover or tooltip whose control is redrawn or removed while it shows is disposed at once by pgDropOrphanedTitlePopovers() in backend.src.js
---

## What happened?
- A list row's SEO bar (Pages list, the products list) carries a hover popover. A click on it loads the SEO analysis into the details panel, and its fresh bar replaces the hovered bar's markup (`pg_seo_apply_fresh()` in seo.php).
- The popover's control left the page while it showed: the pointer could not leave it, the box lost its anchor and stood at the top-left corner over the screen heading until the next touch (`pgTouchHidesTitlePopovers()`), with a mouse forever.

## What does the panel do now?
- `pgDropOrphanedTitlePopovers()` in `assets/js/backend.src.js` is a MutationObserver on the whole document. While a `.popover.show` or `.tooltip.show` exists, a removed element (not one moved elsewhere) that is or holds a control whose `aria-describedby` names such a box has its instance disposed through `pgUI.popover.dispose()` / `pgUI.tooltip.dispose()`; Bootstrap's dispose removes the box. A box left without an instance is removed by hand.
- With nothing shown it returns at once, so the observer costs one selector query a batch of changes.
- Any screen that redraws markup under a hovered title is covered; a caller does not dispose before `innerHTML` / `.html()` for this.

## And on a touch screen?
- `pgTouchHidesTitlePopovers()` stays: a tap shows a hover popover with no pointer to leave, and a touch elsewhere hides it. Its "box with no control is removed" branch is now a fallback.

Related: docs/memory/visitors/seo-structure-hunt.md, docs/memory/ui/pg-ui-adapter.md
