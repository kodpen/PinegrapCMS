---
name: page-list-hunt
description: Bug hunt of the Pages list screen (2026-12-19, view_pages.php, includes/fn/page_list.php): two faults fixed, what read clean on the sandbox, what was left
module: page_list
---

## What was the area?
- Pages (`view_pages.php`) on the list table driver: views, filters, sort, paging, folder access in SQL, inherited styles, bulk actions by selection (`ui/page-list-paging.md`). Modify Selected (`page-bulk-edit-hunt.md`), the driver and quick edit had their own hunts.

## What was fixed?
- Tools › Refresh SEO Scores and Analyze HTML Structure, started from the Missing H1 Heading view (`?filter=seo_no_h1`, linked from the SEO strip), came back to All My Pages. The return check took `[a-z_]` only, and the view's name holds a digit. `view_pages.php` and `audit_run.php` now take `/^[a-z0-9_]+$/`; the list still checks the name against its views.
- A failed first read printed "Query failed." untranslated; now `lang()`.
- Tests: `tests/page_list_hunt_test.php` reads every view name from `page_list.php` and runs it through both files' checks.

## What read clean?
- Rights: a role 3 user with edit rights to one folder sees only its pages (and its subfolders') in every view, the count, search, export and a whole-view selection; the SEO strip is hidden from them; the SEO refresh needs role < 3 and a token; an anonymous request goes to sign-in.
- All 34 views open without a fault, as manager and as role 3; the count matches the rows (100 printed, the rest by scroll); an empty view says "Kayıt bulunamadı."; the RSS view's joins count each page once.
- Recycle Bin: a page in the bin, or in a public folder carried into it, is out of every live and access-type view and in All My Archived Pages, as `core/recycle-bin-offline.md` says.
- Inherited style: a page without its own style shows "Default: <the nearest folder's>", desktop and mobile, as `get_activated_style()` picks it; names with `<`, `&`, `"` and Turkish letters print escaped once (name, folder, style).
- 1,440 and 390 px, light and dark: the list turns into cards on the phone; the selection bar's buttons scroll sideways inside the bar (driver, as on Products).

## What was left, and why?
- Sorting by the style column orders by the page's own style only; pages that inherit theirs ("Default: …") sort together as empty. On the mobile view nearly every row inherits. Sorting by the inherited name needs the folder chain in SQL; not a fault of one row.
- A page whose own style row no longer exists shows "Default: <folder's style>", while the site draws it blank (200, empty body). Delete Styles keeps a style any page or folder holds, so only an import or a direct database change leaves one.
- The folder cell shows the folder's own access mark: a public folder carried into the Recycle Bin keeps its "public" mark in the archive view, though visitors get 410.
- At 390 px the toolbar's view picker runs past the screen edge; Products does the same (shared toolbar).

Related: docs/memory/ui/page-list-paging.md, docs/memory/ui/page-bulk-edit-hunt.md, docs/memory/workflow/bug-hunt.md
