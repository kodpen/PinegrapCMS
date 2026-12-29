---
name: draft-view-access
description: Who views a draft and the records of a draft's form: the folder the draft is published to decides; the functions a page gate, a list, a named person and a picker ask.
module: designer, designer_preview_render, picker
---

## Who views a draft?
1. A manager and above.
2. Whoever may edit the folder it will be published to.
3. Whoever has the view right on Drafts and may view the folder it will be published to.

Nobody else, and never a visitor who is not signed in, also where a site has opened its Drafts folder. A draft without a publish folder, or with one that is gone or in the Recycle Bin: the top folder judges it (`ui/pages-list-draft-folder.md`), and while a person must choose its folder (`draft-publish-folder.md`) line 3 does not open it. A page that is not a draft follows its folder, `check_view_access()`. Preview links (`_proto`) have their own right.

## Which function does a gate ask?
All in `includes/fn/designer.php`; a new gate of a page never calls `check_view_access($page_folder)`:
- `pg_page_view_access($page_id, $page_folder, $always_grant)`: the visitor, one page.
- `pg_page_view_checker($always_grant)`: gives a function for a list; each folder is asked once, the drafts' folders are read once, at the first draft.
- `pg_page_person_view_access($page_id, $page_folder, $person)`: a named person (mail to watchers).
- `pg_page_draft_view_access()`: the three lines themselves.
- `pg_preview_as_page_view_access()` where "Preview as" counts (`designer_preview_render.php`).
- The picker of pages to view (`page_view`): `pg_picker_where_for()`, with `pg_picker_draft_folders()` for line 2 and 3 in SQL.
- The advanced site search leaves the Drafts folder's pages out of the folder list and adds the ids of the drafts the person may view.

## Who works on the records of a draft's form?
Whoever may edit the folder the draft is published to: submitted forms (list, record, quick edit, import, delete), comments, application programs, the Workspace's form search and record cards, a record's SEO detail, the external API's folder scope. The gate is `pg_page_edit_access()`, a list's `pg_page_judged_folder_sql()`.

A live page sent back to Drafts (`pg_page_draft_move()`) keeps in `page_drafts` the folder it left, so the people who worked on its records go on doing so.

## What does it cost?
A page that is not a draft: no query more. A list: the drafts' folders in one read, whatever the number of drafts.

## Which test holds it?
`tests/page_draft_view_access_test.php`: ten people on five pages, every kind of record, a page sent back, the reads.
