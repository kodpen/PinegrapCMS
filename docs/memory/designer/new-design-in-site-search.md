---
name: new-design-in-site-search
description: The site search finds a published design template's pages and articles within seconds: pages without an index line are noted, the editor or the installer asks for a run for them alone (#21017)
module: site_search_new_pages
---

## What happens to the search when a template is published?
- The save (`pg_designer_screen_post()`) notes the pages it wrote that are in the site search, not drafts and without any line in the index (`pg_search_new_pages_note()`, the setting `search_pages_due` in `config_text`) and answers `search_new`. The editor then posts `update_search_index.php` with `new_pages=1` and the form token, with `keepalive`: the first save moves to the design's address 400 ms later.
- That run is a delta of the noted pages and of the records without a line that a list shows everybody on one of them (`pg_search_new_pages_targets()`). It takes the job's lock, sweeps nothing, leaves the place of a full pass under way, works 60 s and answers in JSON. Out of time: the pages still without a line are noted again, the job is due in a minute.
- Products are read live from the catalog and need no line.

## And at an installation?
- `pg_design_template_install()` notes the pages after its last way out that takes them back, so one that fails leaves no note. The template's answer carries a key (`search`), good once and for an hour (`includes/install_search_index_note.php`); the installer's screen posts it to `install/index.php?install_action=search_index` and does not wait.
- A third request because the template may switch the shop on, which `init.php` reads once.

## What if nobody asks for the run?
- The next hourly delta reads the note too: the window was closed, the job's lock was held, or a content editor (role 3) published a page, for whom the run is not open.

## What did it cost? (2026-12-25, sandbox)
- Largest template (Sports Club, 82 pages): the save 2.4 to 2.6 s, before 2.6 to 3.0 s; its 54 lines about 8 s after the answer. Cafe (54 pages): 19 lines, 2.6 s.
- The lines are those a full pass writes; only the sum a form's spam question asks differs.

## What does deleting the design do to its lines?
- They are not found from that moment (`pg_search_items_live_sql()`), and go with the next full pass's sweep; the Recycle Bin is an archived folder, so the pass does not read its pages.

## What did it fix?
- Fixed (#21017): Publish in the editor asked for no index at all, so a new design was found only after the daily full pass, and never without a scheduled task.

Tests: `tests/site_search_new_pages_test.php`.

Related: docs/memory/designer/search-index-resumable-pass.md, docs/memory/designer/site-search-query-and-freshness.md, docs/memory/platform/design-template-install-at-setup.md
