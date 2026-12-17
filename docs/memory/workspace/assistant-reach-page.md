---
name: assistant-reach-page
description: A page's address, folder, nofollow, canonical address, noarchive, snippet length and styles as fields of the page proposal kind (change_page.php): checks, tiers, the redirect, the access rule
---

## Which page fields does a proposal change beyond its details?
- `address` (page_name), `folder_id`, `nofollow`, `canonical_url`, `noarchive`, `max_snippet`, `style` (page_style), `mobile_style` (mobile_style_id), in the `page` kind of `ws_change_types()`. Read, checked, shown and written by `includes/workspace/change_page.php` (`ws_page_reach_*()`), hooked into `changes.php`.
- Not taken: page type and its properties, layout type, home page, the comment texts and mails.
- nofollow where `pg_page_noindex_ready()`; canonical, noarchive and snippet length where `pg_page_seo_extras_ready()`.

## How is each one checked and written?
- Address: field kind `page_address`, cleaned by `pg_page_form_clean_name()`; the page's type rule (no slash in a catalog page) and `check_name_availability()` in the check. The old address is always kept as a redirect (`pg_short_link_page_renamed()` with redirect on): a proposal has no box to untick.
- Folder: `pg_page_form_folder_errors()`, the destination's edit right, then the external API's page update rule: the move keeps or narrows who may open the page (`api_folder_access_widens()`, `api_folder_viewers_widen()`; `api/api-folder-access-widening.md`), with the API's own refusal sentences. A draft keeps the Drafts folder: its folder is where Publish puts it (`page_drafts`, `pg_page_form_folder_write()`); the field reads `__page_folder`, the publish folder of a draft.
- Styles: a manager or above, never on a page of a visual design (its look is the Studio's), checked by `pg_page_form_style_errors()`; 0 is the folder's style.
- nofollow only with noindex after the change; canonical by `pg_page_canonical_url_check()`; snippet length `decimal` -1 to 10000 or empty (NULL), by `pg_page_max_snippet_check()`.
- A page in the Recycle Bin is refused for these fields: its address is parked there.

## What does the card show?
- A folder as its name and who may open a page in it ("Members · Only members and the folder's editors may open it"), from `ws_page_reach_access_text()`; a style by its name.

## Which tier?
- Address and folder 3 (visitors' links, who may open the page), by the kind's `tier3` list read in `ws_change_tier()` and in `ws_assist_change_tier()`; the others 2. Until #15900 an assistant's job read them as 2, so a box set to apply page information moved or renamed a page without asking.
- Tests: `tests/workspace_change_page_test.php`, `tests/workspace_change_limits_test.php`.

Related: docs/memory/workspace/assistant-reach-census-page.md, docs/memory/workspace/workspace-change-proposals.md, docs/memory/plans/assistant-reach-records.md
