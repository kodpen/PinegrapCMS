---
name: page-rename-follow
description: What takes a renamed page's new name (pg_page_rename_follow()): widget settings by page name, promoted search results, Cookie Policy Address, Canonical Address; what does not
module: rename_follow
---

## What does a page rename change beside the page?
- `pg_short_link_page_renamed()`, which every rename calls (designer, Edit Page, File Manager, Mass Edit, Pages list, assistant), first calls `pg_page_rename_follow($old, $new)` (`includes/fn/rename_follow.php`), with or without a 301.
- Widget settings that keep a page's name in `shared_components.system_region_config`: `search_page_name` (Tag Cloud), `catalog_listing_page_name`, the older `source_page`.
- Promoted results of the site search (`config_text` `search_promoted`): the name before `/`, `?` or `#`.
- Cookie Policy Address (`config.cookie_consent_policy_url`) and every page's Canonical Address (`page.canonical_url`): a path of this site or a full address on its host, whose first part is the name. A path of the policy may lack the site's folder.
- Symptoms fixed: an empty tag cloud, catalog links and a promoted result to a page that is gone, a 404 behind the cookie notice, a canonical link to the old address.

## How is the name matched?
- Whole and without case, as the page table finds it; an address part is decoded first and the new name written encoded. A language prefix (`/en/old`) is not recognised.
- Page names are unique at every moment, so renames in a row (a swap in Mass Edit, back to the first name) are followed one by one. `search_promoted` is read past `pg_config_text()`, which keeps its first answer for the request.

## What is not followed?
- Links typed into content, a menu item's typed address, classic tags that place by name (`decisions-made-product-222.md`): the 301 serves those where one was made.
- A designer tab left open through the rename still holds the old Canonical Address and widget settings, and a later save there writes them back.

Tests: `tests/page_rename_follow_test.php`. Related: docs/memory/platform/page-rename-redirect.md, docs/memory/platform/renamed-records-hunt.md
