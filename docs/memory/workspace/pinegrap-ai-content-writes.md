---
name: pinegrap-ai-content-writes
description: Change kinds menu_item, short_link and folder of ai_content_kinds.php (PP4b): who may propose and apply them, how Pinegrap AI finds their ids, what a leave applies
---

## What do they add?
- Three kinds of `ws_change_types()`, added by `ws_ai_content_kinds()` in `includes/workspace/ai_content_kinds.php`, loaded at the end of `ai_store_kinds.php` (ai.php was held when it was written).
- `menu_item` (create, update, delete): name, page_id or url (not both), new_window, parent_id; a new one names menu_id. A new or moved item goes last at its level. A delete takes the items under it, as the menu item screen does.
- A menu no page draws: `assistant-menu-drawn-nowhere.md`.
- `short_link` (create, update, delete): a permanent link under a name; destination_type with page_id, product_group_id, product_id, url or file_id; tracking_code. Checked by the file manager's helpers (`pg_short_link_read_request()`, `check_name_availability()`, `pg_short_link_redirect_columns()`). A delete goes to the Recycle Bin where the site has one. One-time and timed links stay on that screen. A value the type does not use is refused.
- `folder` (create, update, delete): a new folder under parent_id inherits its access; update renames it; delete only an empty one (no folder, page, file, or draft published back into it). The top folder, the bin and the drafts folder are refused. Moving a folder or changing its access stays in the file manager.

## Who may propose and apply one?
- Pinegrap AI through `propose_change` only while its application holds pages:read and pages:write: `ws_ai_store_scope_refusal()` asks `ws_ai_content_scopes()` too. Claude and an application through `workspace.changes.propose` (scope key pages:read); their direct routes stay `menus.*`, `short_links.*`, `folders.*`.
- A guest's way into the Workspace (`destination_type` workspace_guest) is no short link here, as on the short links screen and the Site API: search_records leaves it out and a change of one is refused as not found.
- Applying: a menu item, a manager or a user the menu is given to; a short link, a manager (role 2) or above; a folder, whoever may edit it and its parent (`pg_folder_edit_access()`). Asked by `ws_ai_content_allowed()` from `ws_change_allowed()` and again in `ws_ai_content_check()`.

## How does Pinegrap AI find their ids?
- `propose_change` takes only ids a tool marked read. `read_site` (ai_reads.php) marks none, so the three kinds are also `search_records` / `read_record` kinds of record_ai_site.php (`ws_ai_content_read_kinds()`), which mark each id with `ws_ai_seen_record()`.
- The newest 25 the person may change: the reach is in the query (`ws_ai_content_menu_reach_sql()`, `ws_ai_content_folder_reach_sql()`, folders below a given one too), not applied after its limit (#17546).
- Only roles 0 to 2 get that far: the kinds ask pages:read, which `api_owner_scopes()` keeps from the user role.

## What does a leave apply at once?
- All three are classed may in `ws_talk_leave_kinds()`. A delete is tier 3 (always asked). A short link's name and destination fields are tier 3 (visitors' links, as a page's address); its tracking code is not.
- A menu item and a short link mark the page cache dirty (`pg_page_cache_ws_change_dirties()`); a folder does not.

## What is left?
- A comment deleted, a submission made or deleted, calendars and bookings: `pinegrap-ai-agenda-writes.md` (PP4c). Campaigns, contact groups, event locations: `pinegrap-ai-campaign-writes.md` (PP4e); the design routes check: `designer/studio-assistant-design-routes.md`; glossary terms, translation updates and a group's members: `pinegrap-ai-translation-writes.md` (PP4f); the design writes: `pinegrap-ai-design-writes.md`. The store's rest: PP4d.
- Pages and files were already kinds of changes.php (page update/delete, file update/delete/create from a canvas); a file upload is not proposed (it needs the bytes).

Related: pinegrap-ai-store-writes.md, workspace-record-changes.md, assistant-job-leave.md, docs/memory/plans/pinegrap-ai-claude-parity.md
