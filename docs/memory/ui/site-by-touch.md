---
name: site-by-touch
description: The public site under a finger (#18388): a classic Pop-up menu's first tap opens the sub-items, fields an iPhone does not zoom in on, a pop-up's close button, pinch zoom on sign-in screens
---

Script: `pinegrap/frontend.src.js` and the hand-patched `frontend.min.js`.

## How does a classic Pop-up menu open by touch?
- `software.open_sub_items_by_touch()`, called by `init_menu()`: the first tap on an item whose sub-items are closed opens them, the second follows its link, a touch outside closes them. Before, the first tap left for the parent's page (#18280).
- Hover, focus and the keyboard are as before: Enter follows the link, Tab opens the sub-items. The Accordion effect is not touched.
- It listens in the capture phase. The starter design's `scripts.js` stops a menu item's click at its `<li>`, so a listener on the menu that waits for the bubbling click hears nothing.
- A browser reports the pointer gone (`mouseleave`) up to 100 ms after a tap: `pg_opened_by_touch` on the `<li>` keeps the sub-items open.

## Why do fields grow on an iPhone?
- Safari zooms the page in on a field drawn under 16px and leaves it zoomed (#18281). `software.keep_fields_from_zooming()` draws such a field at 16px on an iPhone or iPad only, and at 16 over `initial-scale` where the viewport starts below 1 (starter site: 0.9, so 17.8px).
- A page with no `device-width` viewport keeps its sizes: it is drawn small, and the zoom makes its fields readable.
- The size is an inline style without `!important`. A site's own CSS wins with `!important`, or with 16px or more, media queries included: a turned phone is measured again. A plain smaller size does not win, for the starter theme's own small sizes look the same to the script.
- Fields are measured with their transitions off; one under `transition: all` gave the size it was leaving.
- A field added later grows when the finger lands on it.

## How large is a pop-up's close button?
- Drawn 20px; where a finger may press (`any-pointer: coarse`) an `::after` takes the press on 44px, cut at the window's edge (39 × 44 measured) (#18282). With a mouse alone it is 20px.

## Can the sign-in screens be zoomed?
- Yes: `output_header_secure()` and the one column mobile layout (`get_system_style_code()`) no longer forbid it (#18284). Chrome on Android obeys `user-scalable=no` and `maximum-scale`, iOS does not.
- A mobile style saved before keeps the old tag in its stored code until it is saved again. The panel's own header (`output_header()`) does not forbid it either (`panel-zoom-and-landmarks.md`).
- The sign-in fields are 16px, so no zoom on focus comes with it.

## What was not seen?
- A real iPhone or WebKit: sizes were read in Chromium with an iPhone's user agent.

Tests: `tests/visitor_phone_test.php`.

Related: docs/memory/ui/visitor-phone-hunt.md, docs/memory/ui/site-menus-hunt.md, docs/memory/platform/auto-dialog-browser-dialog.md
