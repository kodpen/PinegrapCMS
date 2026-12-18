---
name: page-clicks-hunt
description: Bug hunt of Visitors › Clicks and scrolling (2026-12-18, #16504): section, Turn on button, script, page_clicks.php, the API route; what was fixed, read clean, left
module: page_clicks
---

## Which area and files?
- `includes/visitors/clicks.php`, `visitors_clicks_switch.php`, `assets/js/pg_clicks.src.js`, `includes/fn/page_clicks.php`, `includes/api/resources/page_clicks.php`; hunted in #16504 on a sandbox, with real beacons from a browser.

## What was fixed?
- A page's elements table ran past a phone's width: an element with no label is named by its address, one word with no space, and the "Share of views" column was cut off at 390 px. The name and the page name in the list now break (`text-break`).
- Such an element printed its address twice, as its name and again in the quiet line; the line now leaves it out (`ui/visitors-clicks-section.md`).

## What read clean?
- Off state and "Turn on": the two lines, the button only for role up to 2, the post back to the period; nothing counted while off (server gate).
- Gates: a headless or crawler agent, a signed-in person, a visitor who refused statistics (no clicks fields sent, the server refuses too); the beacon with and without the speed beacon; mobile, tablet, desktop by width.
- Depth: clamped 0-10 in the script, over 10 refused by the server; half depth and the bars; a page shorter than the window counts as read to the end.
- A deleted page: left out of the list, "This page is no longer there." in its view, 404 from the API. A short link draws the page itself, so it counts under that page.
- Period, custom range and device filter kept by every link; empty states; Turkish numbers and percent ("%22,5"); light and dark at 1440 and 390 px.
- API: `device` and `limit` are checked by the route's schema (enum, 1-200).

## What was left?
- An SVG `<a>` element (inside an `<svg>`) gives its `href` as an object: its address is lost and, with no text, the click is dropped. Rare on site templates.
- "Elements clicked" counts the elements listed, at most 200 (`PG_PAGE_CLICKS_ELEMENTS`) over the period; a long period of a page with more distinct elements shows 200.
- A contact link is named by its kind as kept ("tel:", "mailto:"), not in words.
