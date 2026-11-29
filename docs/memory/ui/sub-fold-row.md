---
name: sub-fold-row
description: The folded sub-row, a part inside an opened row folded under its name with its state and a chevron in an edge: pg_sub_fold(), its CSS, its Design examples section, who uses it
module: sub_fold
---

## What is the folded sub-row?
- A part inside an opened row (a code field, a rarely changed group) drawn closed as one edged line: its name, its state in a few words ("Empty", "2 lines"), a chevron at the end; it opens under the line. Added for Site Settings › SEO › Search engines after board C (#12397, `settings-last-panes-drawing.md`).
- Helper: `pg_sub_fold($name, $state, $body, $id = '', $open = false)` in `includes/fn/sub_fold.php`, pure but for `h()`; `$name` and `$state` are plain text, `$body` HTML. Test: `tests/sub_fold_test.php`.
- A native `details`/`summary`: it opens without a script, and `pgSettingsFoldReveal()` opens a closed `details` around a field it reveals (a search hit, a refused field).
- Style: the "Folded sub-row" block of `backend.src.css`, after the folded rows' block (`.pg-sub-fold`, `-head`, `-name`, `-state`, `-chevron`, `-body`); the state is one line, cut with an ellipsis.
- Example: the Design examples screen's pattern "Folded sub-row" (`pattern-sub-fold`, after "Settings pane").

## Who uses it?
- SEO › Search engines: Additional sitemap.xml Content and Additional robots.txt Content through `pg_seo_settings_code_fold()` (`settings-seo-open-rows.md`); the details keep the ids `<id>_fold` that Block All Search Engines opens.
- A new folded part inside a settings row takes this helper, not its own `details` markup (Languages after board B is the next user, #12398).

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/look-design-examples.md, docs/memory/ui/settings-seo-open-rows.md
