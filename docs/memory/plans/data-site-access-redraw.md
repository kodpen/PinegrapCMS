---
name: data-site-access-redraw
description: Plan (owner 2026-12-18): a Data table's Site access tab drawn anew: a summary sentence, ready set-ups, an access grid of reach scales (a new part), one column list, an unsaved foot; steps DSA1-DSA4
priority: 6
---

## What is it for?
- Owner (2026-12-18, poll of channel message 3409 in the discussion "veri tablosu geliştirme"): `workflow/decisions-made-workspace-81.md`. His word on the first drawing: "daha iyisini yap kullanıcı deneyimini artır. gerekirse yeni modern bileşen üret."
- The drawing: `workspace/data-site-access-drawing/` (`workspace/data-site-access-drawing.md`). The same in words: `plans/data-site-access-redraw-grid.md` (DSA1) and `plans/data-site-access-redraw-parts.md` (DSA2, DSA3). Where they differ the drawing wins.

## What holds for every step?
- The tab is `pg_data_site_access_pane()` in `includes/fn/data_site.php`, drawn in the Share drawer of `workspace_wtables.php`, whose inline script turns its rows (`workspace/data-site-access-tab.md`, `-tab-save.md`, `data-site-access-people.md`, `data-site-captcha.md` first).
- Nothing stored or posted changes: the field names (`site_level[]`, `site_people[][]`, `site_columns[]`, `site_write[]`, `site_fixed[]`, `site_check[]`, `site_limit[]`, `site_captcha`), `site_save` and its checks, the levels' meaning and their sentences (`pg_data_site_price()`), who may name people, the captcha's rule, the inside of the Advanced rows, the Team tab, the drawer's width (32rem). No schema.
- `data_site.php` (2,900 lines) takes no new part: the tab's drawing goes into a module of its own, `includes/fn/data_site_tab.php`, and its script into a file of its own, `assets/js/pg_data_site_tab.js`, in place of the inline lines.
- A rule the page and the script both need (the summary sentence, which set-up the four levels are, what is missing) is written once in PHP with its twin in the script and a test that holds the two equal.
- The new rules are in the drawing's `board.css` under "The tab's new rules"; a step moves the rules of its part into `backend.src.css`. Each value is a token of the look.
- Texts through `lang()`, Turkish by `tools/tr_add.php` in the drawing's words. Where an English key already has another Turkish, the key is worded otherwise and the drawing's Turkish kept.
- A step opens its boards first and ticks their numbers in its "Screen check": both themes, 1440 and 390 px, a closed table, one open by a set-up, one set by hand with something missing, a manager who may not search the site's users.

## The steps (claim as `[plan:data-site-access-redraw] DSA1 — …`)
A `free` line that names a condition is given out once it holds. One screen: the steps go one after the other.

- DSA1 (M) `free`: the access grid and the reach scale; the scale joins the Design examples screen. Lines 3, 7, 8, 16, 17, 19, 22 and 24 to 28. Tests: the screen's field names and values as before.
- DSA2 (M) `free` after DSA1: the summary card, the ready set-ups, what is missing. Lines 1, 2, 6, 14, 15 and 21. Tests, red first: the sentence over every mix of levels, the set-up read from the levels, PHP and script equal.
- DSA3 (M) `free` after DSA2: the one column list, the Advanced rows' sub-lines, "To use on the site", the foot and the question on closing. Lines 4, 5, 9 to 13, 18, 20 and 23.
- DSA4 (S) after DSA3: close-out. `workspace/data-site-access-tab.md` and `-tab-save.md` corrected, the drawing's folder deleted and its commit named in `workspace/data-site-access-drawing.md`, this plan's three files deleted. No `[NEW]` line.

Related: docs/memory/plans/data-site-access-redraw-grid.md, docs/memory/plans/data-site-access-redraw-parts.md, docs/memory/workspace/data-site-access-drawing.md, docs/memory/workflow/decisions-made-workspace-81.md
