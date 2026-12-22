---
name: designer-region-lists-refresh
description: The designer's lists of ad regions, menus, other regions and folders are read again on return to the window and for a chosen name they lack, so a region made meanwhile is not "(not found)"
---

## When are the lists read?
- With the page (`regionData`, `get_style_designer_regions_as_json()`), then again by `shared_component` / `list_regions` (the same function, open to whoever may open the editor):
  - when the browser window or the tab is returned to. Going between the canvas frame and the panels is no return (`document.hasFocus()`);
  - when the Options panel draws a chosen name the lists lack (ad region, menu, the Tag Cloud's page, a classic region's name), once a name until the next return.
- The panel is drawn again only when a list changed. A refused or failed request leaves the lists.
- The Photo Gallery and Search Results folder list (`_fetchFolders()`) is read again on return when it was read before.

## Which symptom was it?
- An ad region made on Design › Ad Regions in another tab, or by the opening of a design template, read "… (not found)" in the Ad Region widget until the designer was loaded again (#17675).

## Where is the code?
- `style_designer.src.js`, block "The region lists, read again": `_sdRegionsRefresh()`, `_sdRegionsMissing()` (called at the end of `renderProperties()`), `_sdWindowBack()`.
- A new setting that names a region or a menu: its key goes into `_sdRegionsMissing()`.

## What is not read again?
- Calendars, product groups, forms and pages of the widget panels: read when a panel first needs them, kept until the designer is loaded again.

## Where is it tested?
- `tests/designer_region_lists_test.php`.

Related: docs/memory/designer/ad-region-widget.md
