---
name: legacy-own-files
description: A classic style's own stylesheets and scripts move with it to the Page Design Studio, smart_cache() addresses included; the dry run's band names a file the design will not load
module: legacy_own_files, legacy_to_designer, legacy_to_designer_plan
---

## Which files of a classic head move with the style?
- An `href` or `src` written as a cache helper call, `<?=smart_cache('x.css')?>` or `<?php echo smart_cache("x.css"); ?>` (either quote, spaces, semicolon), is read as the file's plain address before the importer sees the code: `pg_legacy_own_files_code()`, pure, in `includes/fn/legacy_own_files.php`.
- One function answers for the move, the report, a set's shared rows, the theme check, the editor's `classic=1` open and designer regions (there only CSS and JS: an image keeps its helper call, as only CSS and JS get a version added).
- A call whose argument is not plain text is left alone and named by the band.
- `/x.css`, `x.css` and `/pinegrap/pinegrap.min.css` are kept as well: `pg_di_kept_address()` asks `$ctx->site_address`, set only for a classic style.
- A style moved alone gets its rows too (`pg_ltd_run_design()` writes `style_custom_css`, `style_custom_js`, `style_custom_fonts`).

## Is the file still loaded fresh after a change?
- Yes. `pg_version_assets()` adds `?v=<file time>` to every local `.css` and `.js` address of a page, so the row holds the plain address.

## What changes in the order?
- Nothing among stylesheets, nor among scripts. A design prints its scripts before `</body>`, so a head script runs later than on the classic page.

## What does the dry run say about a lost file?
- `pg_legacy_own_files_lost()` compares the classic code with the rows the design gets; `pg_ltd_plan_lost_html()` draws the band under the name of the set or style, each entry with its styles. Convert stays possible.
- Lost: a link or script tag whose file is not in the rows, by its address as written: icons, manifests, data scripts (by their tag) and scripts held for consent (`type="text/plain"`) too.
- PHP that may load more, by its line: only a block between tags that holds an output or an include. A block that only branches or sets a value gets no line.
- Loaded only under a condition today, on every page in the design: a tag between a PHP block's branches, a `media` other than `all` or `screen`, `rel="alternate stylesheet"` (a design row carries no media).
- Not named: Google Fonts links (kept as fonts) and hints (preconnect, preload).
- The code is read as text and none of its PHP runs: it is the owner's own and may write, send or redirect. The dry run asks the site for no page either.

## Which symptoms did it fix (#21731)?
- "is not in the archive and was left out" only in the folded list, and a moved site without its own look; "Needs review" on every style that used the helper.
- A set moved before this: send it back to classic and move it again. A style moved alone before this has no Back to classic (it was changed in place): add its files to the design by hand; its classic code still stands in `style_code`.

## Tests?
- `tests/legacy_own_files_test.php`. Sandbox: 38 styles, 127 pages: same files in the same order before and after; Back to classic left every style as it was.
