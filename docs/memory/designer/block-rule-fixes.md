---
name: block-rule-fixes
description: Saved designs get a corrected designer block rule through pg_designer_block_rule_fixes(), the list of old rule texts, and an upgrade step; a PR that changes a block's rule adds its old text there
module: designer_block_rule_fixes
---

## Why does a saved design need this?
- A block's rule is copied into the design's User Styles when the block is dropped or a template is installed. `_sdEnsureBlockStyles()` and `pg_designer_block_css()` leave a rule whose class is already there, so an operator's edit is kept, and a corrected rule never reached a saved design: the Museum numbers stayed dark in dark mode after the update (#17455).

## What does a PR that corrects a block's rule add?
- A row in `pg_designer_block_rule_fixes()` (`includes/fn/designer_block_rule_fixes.php`): the selector and the old rule text as development had it, one line, byte for byte. The rule corrected a second time gets one more entry in `old`.
- Not the new text: the runner reads today's rule from the block's source, so an old text goes straight to the last one.
- A step in the open version's migration file with its own label: two lines, `require_once` of the module and `pg_designer_block_rule_fixes_run()`. A published step is never changed, and a new row without a new step does not reach a site that already ran the last one.
- A rule that is new, with nothing before it, is no row: a saved design has no text to replace.

## Where do the old texts come from?
- `_pg_designer_block_css_source()['rules'][<class>]` of the block file before the correction. The editor and the PHP installer write the same bytes; a text only one of them wrote would be one more entry in `old`.

## What does the step replace?
- 11.0.340 is the first, data only. It walks what 11.0.32 walks except theme files: the `meta: 'user-styles'` entries of `style.style_custom_css`, `page.page_custom_css` and `assets.css` in `design_template.template_json`.
- Only a rule that is the whole line, at the top level, byte for byte the old text. One changed character, a rule inside `@media`, a comment or a string, or one ending a selector list stays. There is no near match. `with` / `without` narrow a row (`block-rule-fixes-earlier.md`).
- The markup is not touched: classes a block's markup gained or lost with the correction stay as saved, so such a block gets its rule's part of the correction only.
- It pauses past the pass budget and goes on after the last id (`data/temp/upgrade_block_rule_fixes_<hash>.json`, kept ten minutes). A second run changes no byte.
- The first change in each table raises the page cache's generation. Steps that run again at the version the site already had (another beta build, Repair Software) end with the same cache key, so stored pages kept the old rule for up to the cache's lifetime. An update to a new version needs no raise: the version is part of the key.

## Which places need no walk?
- Page revisions, drafts and scheduled pages hold the tree and the settings, a shared component only its tree; the rules are in the design. An e-mail page reads its design's User Styles. A design in the Recycle Bin keeps its `style` row and is walked with the rest.

## Which corrections are in the first list?
- `pg-museum-no` (#17457); `pg-restaurant-plate`, `-menu`, `-counter`, `-evening`, `pg-wedding-invite`, `pg-wedding-rule`, `pg-photo-strip`, `-sheet`, `-exif` (#17474).
- Not in it: `pg-wedding-quote` and `pg-photo-step`, which were added.
- Eight rules corrected earlier came with the second step, 11.0.343: `block-rule-fixes-earlier.md`. The third step, 11.0.349, brings `pg-courses-play`, the second old text of `pg-campsite-marker` and `pg-cn-stages`, and the Theatre stage picture (#18592).

## How is it tested?
- `tests/designer_block_rule_fixes_test.php`: every row, a changed rule, text that is no rule, the walk, a pause, a second run, the page cache.

Related: docs/memory/designer/designer-theme-light-selector-upgrade.md, docs/memory/designer/designer-block-style.md, docs/memory/designer/designer-block-text-on-primary.md
