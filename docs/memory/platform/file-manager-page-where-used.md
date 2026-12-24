---
name: file-manager-page-where-used
description: The File Manager's "Where used" for a page (explorer_page_usage): menu items, short links, links in content, page settings, products/offers/events and site settings that point at it
---

## What does "Where used" list for a page?
- `pg_explorer_handle_page_usage()` in `includes/explorer/handle_page_usage.php` (the `explorer_page_usage` case), on demand from the panel button or the page's context menu (`loadFileUsage()` sends `page_id` for a page). The page's folder must be visible to the person.
- By id (deleting the page breaks them): menu items (`link_page_id`, or a typed `link_url` that is the page's address, also one stored without its start), short links (`short_links.page_id`),
  page settings (every `<x>_page_id` column, the cart's `next_page_id_with_shipping` and `next_page_id_without_shipping` too, of `page` and of each `<type>_pages` table, found with `SHOW TABLES` / `SHOW COLUMNS`, named by the owning page with its type), products (`send_to_page`, `email_page`, `*_page_id`), offers (`upsell_action_page_id`), calendar events (`next_page_id`), and four config settings (retrieve-order next page, reward program e-mail, KVKK notice, membership expiration e-mail).
- By address (renaming or moving under another name breaks them): page regions, pages, common regions, styles, shared components, calendar events, e-mail campaign bodies, with commerce products and product groups, and with ads the ads. Which columns: the file's list, `pg_explorer_file_usage_text_columns()` (`file-manager-where-used-texts.md`); no second list.
- Before (#19514) a page linked only in a product's Order Receipt, Out of Stock, Add Comment or gift card text read as not used, and product groups were asked for a `description` column they do not have.

## Which ways of writing the link count?
- `/<name>` (a site path or a full address), `{path}<name>` and `href="<name>"`. The rich text editor stores a site link as `{path}<name>` (`ui/rich-text-path-placeholder.md`), with no slash before the name: before #19514 only `/<name>` was searched, so no link made in the editor was found, in any text.
- `pg_explorer_page_link_likes()` gives the LIKEs that narrow the rows; `pg_explorer_page_link_found()` keeps an address that ends after the name (quote, `?`, `#`, space, `\`, end, or the full stop of a sentence), so `/about-us`, `/about/team` and `/about.html` do not count for `about`.
- The LIKE rows (and menu items) are read 200 a window in id order until 40 pass, up to 5,000 rows (`pg_explorer_page_usage_take_paged()`); rows left unread mark the answer partial. Before (PR #14536) only the first 200 were read, so a short name (`/en` matches `/engine`) answered "not used" on a large site.
- A record found by id and by address (a product) is listed once in one group. A page in the Recycle Bin is searched by its own name, not its parked one (`pg_explorer_usage_search_name()`).

## Which texts are not searched for a page yet?
- Login regions, dynamic regions, form fields, the settings texts of form, checkout and form view pages, campaign profiles, auto dialogs, short links to a URL, themes and the texts of the site settings: a file's search reads them, a page's does not.

## When does a hit link?
- Like files (`file-manager-where-used.md`): pages by `check_edit_access()` of their folder, menu items for role <= 2 or a role-3 menu in `get_items_user_can_edit('menus')`, short links role <= 2, classic styles and regions role <= 1, products and offers with the commerce right, events and e-mail campaigns as for files; ads for role < 3 or an ad of a region in `get_items_user_can_edit('ad_regions')`; config settings and shared components never.

## Why?
- #5220: a page had no "Where used", so deleting or renaming one broke menus, links and settings silently.

## Tests?
- `tests/explorer_page_usage_test.php`.
