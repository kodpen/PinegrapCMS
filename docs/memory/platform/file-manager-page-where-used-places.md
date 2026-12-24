---
name: file-manager-page-where-used-places
description: Every place a page's "Where is it used?" reads (explorer_page_usage): the texts shared with a file's search, the records that keep the page's id, what is left out, how long it takes
---

## Which texts are read for a page?
- Every text a file's search reads. Both walk `pg_explorer_usage_text_sources()` (where a table's rows come from, label, name, link rule) with the columns of `pg_explorer_file_usage_text_columns()`, in `includes/explorer/handle_file_usage.php`: a table added to both lists is found by both searches. Page type settings and the site settings are read beside them, from the same column list.
- For a page alone: other pages' Canonical Address, and translated texts whose link the translator chose (one line a language; a link that came with the source text is the source's).
- Before (#19728) login regions, form texts, themes and others were read for a file only, so a page linked there read as not used.

## Which records are found by the page's id?
- Any `<x>_page_id` column of `page`, a `<type>_pages` table, products, offers and calendar events, found with `SHOW COLUMNS`; the tables of `pg_explorer_page_usage_id_columns()`: menu items, short links (only while their destination is a page or catalog item), reference fields, campaigns and profiles, form view directories, courses and lessons, application and volunteer programmes, experiments (page, draft, goal), a user's start page.
- Texts that hold ids (`pg_explorer_page_usage_json_columns()`): widget settings, links kept by page id in a design, flows.
- Settings: four `config` ids, and in `config_text` the lead score's pages, the New Post form, promoted search results.
- By name: a dialog's page (the whole name), a widget's `search_page_name` and the like, matched as a rename follows them (`page-rename-follow.md`).
- A profile that waits for the form (`action_item_id`), a contact group's "Sent a form" condition.

## Who sees what?
- Content and records are named to everyone who may ask, linked where their screen opens: a file's rule (`file-manager-where-used.md`).
- People and Workspace items are left out, row and count, unless the viewer may open them: Users (role < 3, only a lower role), Flows (`ws_flow_access()`).

## What is left out?
- What belongs to the page (its records, comments, drafts, revisions), working records about it (release bundles, prototype links, proposals), counts, history and indexes.
- `test_explorer_page_usage_knows_every_page_id_column()` lists each such column: a new column with a page's id fails it until it is read or left out there.

## How long does it take?
- 20,000 pages on one machine: 0.8 s with a 6 KB region each; 17 s when each is a 62 KB design (1.25 GB of trees, 53 s before), nearly all in one query on `page`. No index helps a LIKE inside a text.
- Kept down by asking the bare name first and the six ways of a link only in rows that hold it, one pattern for ids, and windows that start after the last key. A new condition on `page_tree_json` or `page_tree_code` costs a full read of the trees (about 5 s there).
- `REGEXP` is not used: MySQL 8 may stop it on a long text (`regexp_time_limit`), which would read as "not used".

Tests: `tests/explorer_page_usage_places_test.php`.
