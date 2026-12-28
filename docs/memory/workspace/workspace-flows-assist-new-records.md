---
name: workspace-flows-assist-new-records
description: Filter "New since the flow was published" (kind new) of an assistant box's list: which records it takes, why "Translate and announce a new post" uses it, what it cannot see
---

## Which records does it take?
Records of a form (never pages) that the box never looked at, that the site shows now, and that came on the site after the flow's first publication: sent after it, or held back by the record page's date field until after it. "Shows now" is Complete plus the filters of the form's open record page (`pg_ap_record_page()`, `pg_sw_record_view_filters()`), so a draft, a post with another status and one dated ahead wait for their turn. A form without such a page: Complete ones.

## Why does "Translate and announce a new post" use it?
It filtered by "Changed since the last look", which every record never looked at passes: the first run translated the archive and wrote "New on the blog: ..." over old titles, and did so again for an old post somebody edited, or for one dated ahead.

## Why the first publication and not the last one?
Publishing an edit would otherwise leave out a post that came since the last run. A flow not published yet has no new record, so its Preview and Try find none.

## What can it not see?
A record sent before the flow was published and set live later by its status alone: `forms` keeps no such moment (`workspace-flows-records-window.md`).

## Where is it?
`ws_assist_new_facts()`, `ws_assist_new_sql()` in `includes/workspace/assist_list.php`; tests `tests/workspace_flow_assist_list_test.php`.
