---
name: designer-files-speed-census
description: Speed census of the visual designer and Files (2026-12-25): queries, CPU, time and bytes of each screen with 1 row and with 40 or more, what grows with the rows and the cut for each
---

## Which screens cost too much, worst first?
- Sandbox, MariaDB 10.11 on the same machine, headless Chromium. q = queries of the named request.

| Screen | Few / many | CPU, time | Excess and cut (expected) |
|---|---|---|---|
| Publish a new template, `add_system_style.php` | 38 pages: 3,088 q | 0.36 s, 0.86 s | 81 q a page: `seo_link` a row a link (398; one INSERT: -360), names checked 3 times |
| "Use This Template", `template_prepare` | 38 / 61 pages: 313 / 901 q | 0.08 s, 0.19 s | 3 q a widget and a page name; names and markers in one read (-290) |
| Publish box | 38 pages: 38 requests, 953 q | 0.3 s | `prototype_map` asked once a page; one request for all (-925) |
| Publish one changed page, `edit_system_style.php` | design of 1 / 38 pages: 136 / 353 q; large page 403 | 0.07 / 0.24 s | 117 are the drafts folder, 38 the other pages' trees (-150); large: 183 `seo_link` rows (-180) |
| Restore from the bin, `handle_recycle.php` | 1 / 50 files: 59 / 990 q; 40 pages 714 | 33 ms, 0.14 s | 19 a file: `pg_explorer_direct_folders_hidden()` each time, the file 7 times (-300) |
| To the bin | 1 / 50 files: 50 / 485 q; 40 pages 588 | 21 ms, 80 ms | 9 a file, 14 a page; read all rows first (-150) |
| Open a design | 1 / 38 pages: 146 / 340 q | 0.26 s, 0.33 s | 5 a page, named in `editor-open-server-cost.md` (-190) |
| Designs list, `view_system_styles.php` | 1 / 63 designs: 108 / 241 q | 0.75 / 0.86 s | drafts folder 102, `style_template` a design in `pg_design_leftovers_plan()` (-160); CPU: all 57 template files read by `pg_design_templates_light()` |
| Folder of pages, `explorer_list` | 81 pages: 126 q | 23 ms | 81 are the drafts folder (-80) |

## Which one line cuts most?
- `pg_page_draft_folder_id()` (`includes/fn/designer.php`) keeps only an id above 0, so a site with no Drafts folder asks `config` at every call: 80 to 117 q on five rows above. Keep the 0 too, dropped when the folder is made. With one: designs list 134 q, 38-page design 266.

## Where is the browser the larger part?
- A large page (3,649 canvas blocks, 32 lists) blocks the browser 11.6 s on opening and 5.6 s for one duplicated block; a page of 317 blocks 0.5 s. `_sdFxLoopArea()`, called by `_sdCanvasFidelityPass()`, reads styles after writing the list before. Reading all first, tried on the built script: 11.6 to 4.6 s. Next: `findParent()`, 1.5 s, walks the tree when no drag runs.
- Sent on each opening, before gzip / after: a design 1.88 MB / 570 KB (1.1 MB is `sdDesign.i18n`), the File Manager 1.2 MB / 295 KB (0.83 MB its own script, inline). Files the browser keeps would take both off.

## What waits inside one query?
- A page's drawing (preview, designs list cards, the site) waited 235 ms of 280 in `pg_speculation_rules_inject()`'s read (`includes/fn/speculation.php`): two LIKEs over the page trees for each widget that signs in, sells or shows an account. 0.85 ms a LIKE, 282 here (template openings left widgets behind). Cut: read the trees of the named pages and look for the ids in PHP.

## Which are fine?
- None a row: File Manager list 42 q for 1 or 500 files (then 45 for the screen, 26 for each open tree folder), Files view 38 for 900 rows (722 KB, no paging), its search (in the browser), bin 43, upload 37, picker 25, image editor and canvas 48 (script 1.2 MB), design files 51, page styles 43, themes 42, a preview 55.

## Questions for the architect
- No key on `files.folder` or `page.page_style`: EXPLAIN type ALL. 20,000 files: 5.9 ms to 0.4 with a key; 2,000 pages: 8.2 to 0.5.
- `pg_db_keeping()` (#20835) round the publish, the opening of a design and the restore?

Held: `handle_recycle.php` #20839; `designer.php`, `designer_screen.php` #20789 (draft).

Related: docs/memory/designer/editor-open-server-cost.md, docs/memory/designer/designer-performance.md, docs/memory/platform/database-answers-slowly.md
