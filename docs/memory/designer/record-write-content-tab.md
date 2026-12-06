---
name: record-write-content-tab
description: The Pages window's "Content" tab (RW1 of record-write-on-page): the read content_records, its groups, rights, search and "N more", a row opening the record in the Preview with "Edit content here" on
module: record_content
---

## What is it?
- Board W1 of `record-write-on-page-drawing.md`: the Pages window has two tabs, "Pages" (unchanged) and "Content". "Content" lists one group per collection whose record page is a page of the open design, with its records, latest change first.
- The tab is remembered per browser (`localStorage` `pg_sd_pw_tab`).

## Which read, and what does it answer?
- Designer sub action `content_records` (`includes/panel/designer.php`, open to the content roles): body `{style_id, form?, offset?, q?}`. `pg_rec_content_read()` in `includes/fn/record_content.php` answers `groups` (form_page_id, name, blog, count, page_id, sid, rows, more) and `without`.
- Without `form`: every group with its count and first 8 rows (`PG_REC_CONTENT_FIRST`). With `form` and `offset` ("N more"): that group's next 50 rows (`PG_REC_CONTENT_PAGE`). With `q`: only groups with a match, up to 50 rows each.
- A row: id, title (the first field whose RSS role is the title, tags removed, else the reference code), address (`address_name`, else the reference code; a record with neither shows no address line), `live`, `changed` (the later of submitted and last modified). Records saved for later are listed too, not live (RW2, `record-write-new-post.md`).
- `blog`: the form is `pg_blog_form_page_id()` (the read loads `fn/blog_form.php`); its head reads "Blog · 12 posts" and its button "New post", the others "… records" and "New record". The first group's button is the primary pill.
- `content_records` writes nothing: it is in the page cache's clean list (`pg_page_cache_panel_sub_actions()`).

## What is a record page here?
- The first page of the design (page order, not in the bin, not hidden from the person by `pg_designer_page_access()`) with a form item view of the collection. `sid` is that widget's shared component.
- A collection with none is not listed; `without` counts them and the tab says so under the groups with "New collection with pages".

## Who sees a collection?
- The rights of Edit Submitted Form (`pg_rec_edit_may()`): a Manager or above, or a user with Manage Forms who may edit the form page's folder. Anyone else's read leaves the form out, not counted in `without` either.

## When is a record live?
- Complete, with a reference code, and passing the record page's view filters (`pg_sw_record_filter_clause()`, strict). Not live: the row's "Draft" pill.

## What does a row do?
- The host's `openRecord()` (`_pgPagesHost()` in `style_designer.src.js`): switches to the record page's tab, keeps the record as the widget's "Preview as" choice (`_sdPvAsChoose(c, true)`), opens the Preview and sets `_sdRecEdit.want` with the record's id, so the part `recordedit` turns "Edit content here" on once its read of that record answers without `waits`; a record the page's view filters leave out is not drawn, and the switch stays off for the default record drawn instead.
- The open record's row (the active page's kept choice for that widget) carries " · open".
- "New post" / "New record" opens the window of `record-write-new-post.md`.

## Which test guards it?
- `tests/record_content_test.php`: groups and order, rights, rows, "N more", search; `tests/designer_pages_window_test.php`: the head line, "N more" merged once, the tab kept, the host's wiring.

## What did RW1 leave for later steps?
- Warnings (RW5). Publish: `record-write-publish.md`; a published row loses its "Draft" pill when the tab is read again (the window opened).
- A record page is found in the design's saved trees (`pg_sw_page_widgets()`): a form item view added and not yet saved is not seen until the page is saved.
