---
name: structured-data-feeds-hunt
description: Bug hunt of structured data and list feeds (2026-12-11, #15044): four feed faults fixed, what read clean, what is left
module: widgets
---

## What was the area?
- What a published page tells search engines and feed readers: the JSON-LD of a page and its lists, a page with several lists announcing each list's feed, the RSS feed of a list, full text by the RSS role Content (`get_page.php`, `get_page_content.php`, `includes/fn/seo.php`, `includes/fn/widgets.php`, `includes/fn/widgets_catalog.php`).
- The Google product feeds are out of it (`commerce/product-feeds-hunt.md`).

## What was fixed? ("[iş] Bug hunt — Structured data and list feeds", #15044)
- One control byte in a record text (a vertical tab pasted from Word) made the whole `?rss=true` answer invalid XML, and readers dropped every item. The document now passes `pg_feed_xml_clean()`: bytes XML 1.0 cannot carry are left out, broken UTF-8 becomes U+FFFD. Every builder, classic and designed, goes through it.
- A classic list, calendar or catalog page without a browser title or description named its feed "[No Web Browser Title property found for …]" in readers and in the alternate link of every page holding it (a new site's home page announced two). `pg_feed_channel_names()`: the browser title, else the page name; the description, else the title.
- Two regions showing one widget page announced its feed twice, and the alternate links went before every `</head>` in the page. `pg_feed_alternate_links_html()` writes each address once; the splice takes the first `</head>`.
- A designed page whose first form list is not public (members, viewer filter) announced no feed although its public list answered at `?list=<id>&rss=true`. Each public list is now announced there (`pg_sw_list_feed_links()` with a first of id 0); the page's own `?rss=true` answers as before (`workflow/decisions-made-product-138.md`).
- Tests: `tests/form_feed_items_test.php` (`feed_xml_clean`, `feed_channel_names`, `feed_alternate_links`), `tests/list_feeds_test.php` (`without_a_page_feed`).

## What was read and found clean?
- On a sandbox: the classic blog, staff, video, catalog and calendar feeds; a designed page with two form lists and a catalog list (`?rss=true`, `?list=`, self links, names); a record page, a classic pretty-address record and the home page's JSON-LD, parsed as JSON with a right-to-left title holding quotes, `&` and `</script>`.
- Full text: rich text sanitized as the record page prints it, root-relative and relative addresses made absolute, `]]>` split; categories by reference label.
- Broken UTF-8 cannot reach a JSON-LD block from stored text: the tables are strict utf8mb4 and refuse it.

## What is left?
- A Catalog widget's ItemList was not seen on the sandbox: the hand-made widget drew no products, which by rule writes none (`designer/list-page-itemlist-jsonld.md`).

## Which host does a feed's title name? (#23124)
- The site's Hostname setting, at whichever name the page was asked: "shop.example.test - Blog". `get_page_content.php` builds it at four places (the page's own feed, a drilled catalog group's, a page's several lists', a classic page's) with `HOSTNAME_SETTING`.
- They took the request's host, so with the old name of a moved site still answering, a reader that found the feed there kept the old name as its title. The feed's links, `atom:link` self address and pictures already named the setting; `tests/mail_link_hostname_test.php` pins both.

Related: docs/memory/designer/catalog-rss-structured-data.md, docs/memory/designer/page-list-feeds.md, docs/memory/platform/structured-data-additions-rules.md, docs/memory/workflow/bug-hunt.md
