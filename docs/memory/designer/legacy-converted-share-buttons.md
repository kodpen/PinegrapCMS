---
name: legacy-converted-share-buttons
description: Share buttons (Social networking) of classic and converted pages: the one function, the element in the tree, what is read at draw time, the RSS icon inside them
module: page_share_buttons, page_facts, legacy_to_designer_run
---

## Where do the share buttons of a page come from?
- `pg_page_share_buttons_html()` (`includes/fn/page_share_buttons.php`), for the classic page and for a converted one. The condition is there too: `pg_page_share_may()` (twelve page types, the design's position not "disabled", type simple with a service on, or advanced), a public page, never in an e-mail or edit mode. A new rule or service goes there.
- The classic page prints them above or under its primary System region. A page whose System region became a widget holds one element in that place (`pg_page_share_node()`), which the types step and "Convert to design elements" in the editor write. A designer can move it or take it away; a page built in the designer has none and gets none.

## What is the element?
- A Custom HTML element with `_bindings.html` and the condition `show_if` on `__page_share`. Its stored HTML is a picture of three buttons for the canvas, never printed on the site.
- The stored body keeps `{pg-rh:__page_share}`. `get_page_content.php` decides it with the page facts and prints the buttons where the System regions are printed, so the site's own code takes the same road on both pages and passes no step it did not pass before.
- The site's own code is never in the tree: who may edit a page but not open the site settings would read it there.

## What is read when?
- On every request: the site's switch, the type, the services, the own code, and of the design's position "disabled" and the side (left, right). Switching off or on, or changing the code, works on a converted page at once. The element is written with the setting off too, showing nothing.
- At the move: above or under. From then on it is where the element stands; changing the design's position from top to bottom does not move it, the designer moves the element. The position is read from the design the page is in, which may differ from the classic style's where a set holds several (`legacy-set-run.md`).

## And the RSS icon?
- While the page shows the buttons the icon stands in them, as on the classic page: the icon's own box has the second condition `__page_share` empty ([[legacy-converted-rss-icon]]). The icon in the buttons needs that box in the tree: with the box taken away the page has no feed.

## Which pages keep their System region and so their buttons?
- Standard, custom form and form view directory pages: no widget takes their region in the move.

## In the editor?
- `_design.classicAround` (`pg_page_type_arounds()`) holds, by page, what stands around the widget; `_sdClassicKeepAround()` puts it there in the same undo step: buttons, icon, and the box of a list or calendar.

## What was measured? (2027-01-01)
- Both starting sites, 1,440 and 390 px, the types let through on a sandbox, folders opened: place, size, links and markup equal the classic page's in all four positions, simple and own code, with and without a feed; nothing with "disabled" or the switch off. Signed in with the folders as shipped too.
- The distance to the content above is classic's 13 px and the last element's own margin, which is the widget's.
- Different for other reasons: a record page opened with no record or one the visitor may not see (the classic page is an error page there).
- A product page opened at a product group's address answers 404 once converted, classic 200.

Tests: `tests/page_share_buttons_test.php`.

Related: docs/memory/designer/legacy-converted-rss-icon.md, docs/memory/designer/legacy-types-step.md, docs/memory/designer/page-record-values.md
