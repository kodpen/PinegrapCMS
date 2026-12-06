---
name: site-datetime-popup-in-modal
description: On a site page the date popup of a field in a Bootstrap 5 modal or offcanvas goes into that modal or offcanvas, because their focus trap made a popup under <body> lose its day click and its hour box
module: site_datetime
---

## Where does a site date popup hang?
- Under `<body>`, as the library puts it, unless the field sits in a Bootstrap 5 `.modal` or `.offcanvas` (designed pages offer both): then inside that element, placed under the field (or above it) by `placeInHost()`. `trapOf()` in `assets/js/pg_datetime.js` finds it when the caller's `host` gives none; the panel's `pgUI.overlayHost()` still comes first.
- Both are `position: fixed`, so the popup is placed in their box with their scroll; `pg_datetime_site.css` keeps its `z-index: 1070`.

## Why?
- Bootstrap 5's modal and offcanvas take focus back from anything outside them. A popup under `<body>` lost focus on the press: a day click never reached the field, and the hour and minute boxes of the time row could not be typed in (bug hunt of the date-and-time control, checked in Chromium with Bootstrap 5.3.8).

## Where is it tested?
- `tests/pg_fields_test.php`, `test_pg_fields_site_popup_inside_a_focus_trap`.

Related: docs/memory/ui/site-datetime-loader.md, docs/memory/ui/pg-datepicker.md
