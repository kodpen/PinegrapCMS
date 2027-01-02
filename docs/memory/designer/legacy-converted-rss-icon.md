---
name: legacy-converted-rss-icon
description: The RSS icon under a page converted by the move's types step: its elements, the page fact __page_feed, the feed link in the head, the box around a list or calendar
module: page_feed_icon, page_facts, legacy_to_designer_run
---

## Where does the icon of a converted page come from?
- The types step writes it as elements right behind the widget (`pg_page_feed_icon_nodes()`): a `div` with the class `software_rss_link`, in it a link, in it the picture. A designer can move them or take them away. No palette element was made for it.
- The box has the condition `show_if` `__page_feed` not empty, the link `_bindings.href` `__page_feed`. Only these elements ask for the feed: a page built in the designer has none of them, so it gets no icon.

## When is it shown?
- When the classic page shows its icon: a form list (with an RSS field), calendar, order form, catalog, or a catalog detail at a product group's address, open to everyone. Not with the shop off, at an item that is gone, or on search results.
- One function answers for both: `pg_page_type_feed_address()` (`includes/fn/page_feed_icon.php`), asked by the System region in `get_page_content.php` and, through `pg_page_own_feed_address()`, by the fact. A new rule for the icon goes there.
- Search results: a classic catalog reads its own term; a converted one asks its Catalog widget (search on and `?query=` given, or the classic `<page id>_query`). A classic page with its own layout file ignores the general `?query=`, its widget searches for it: the icon is then gone with the list.
- With a second list on the page the icon stays at the page's own feed, `?rss=true`; the second list has its address in `page-list-feeds.md`.

## What is the page fact __page_feed?
- The drawn page's own feed address, '' for none; `get_page_content.php` gives it to `pg_page_facts_apply()`. A drawing that gives none (a converted common region, a designed pop-up) hides the element. Kept in the body as `{pg-ru:__page_feed}` (`page-record-values.md`); in the editor "Page has an RSS feed".

## And the feed link in the head?
- It was lost with the icon on every converted page of these types (#24349): the head's feed comes from the System region, or from a widget on a `standard` page, and a converted page keeps its type. The page announces the feed while it holds the elements; taking the icon away takes the link with it.

## Why does a list or calendar widget stand in a box?
- Themes space the icon by the classic box before it (`.software_calendar_view ~ .software_rss_link`, 48 px for 6.5 on both starting sites). `pg_page_type_box()` puts the widget of a form list or calendar page in a `div` of that class.

## What is not covered?
- "Convert to design elements" in the editor, by hand: it puts the widget alone.
- The icon's title is a text of the page: another language shows it once it is translated, the classic page took it from the software's words.
- Social networking buttons: the classic page puts the icon inside them. A converted page loses the buttons altogether, and the icon stands alone under the content. When the buttons come back, the icon belongs in them.

Tests: `tests/page_feed_icon_test.php`.

Related: docs/memory/designer/legacy-types-step.md, docs/memory/designer/catalog-rss-structured-data.md, docs/memory/designer/page-conditions.md, docs/memory/commerce/shop-off-order-form-feed.md
