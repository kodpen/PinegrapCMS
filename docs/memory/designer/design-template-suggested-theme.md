---
name: design-template-suggested-theme
description: A template's `palettes` (up to three) and `looks` (up to two) (TF5, #13274): the first pair worn at Publish, designer/template_theme, the test
module: designer
---

## What does a template file carry?
- Top-level `'palettes' => array(3 keys)` and `'looks' => array(2 keys)` after `'look'` and `'palette'`, which stay: a template made from a design, or one without the lists, still has only those two. Every shipped template but hello-pinegrap has the lists, copied from `design-template-theme-suggestions.md`.
- `pg_design_template_suggestions($tpl)` (`includes/fn/designer.php`) reads them: known keys once each, in order, cut at three and two (`pg_design_template_suggestion_limits()`); without a list, the single `palette` / `look`.
- `pg_design_template_theme()` wears the first known entry of each list, else the single key. So Choose a Template's card and drawing, Use This Template, the installer and the preview addresses all start from the first pair. The single `look` is the first entry of `looks`; the single `palette` is the third of `palettes` (the one suggested before).
- No version raise: the pages do not change.

## Where does the editor show them?
- The editor asks `designer/template_theme` (`template` id, from `_sdLgTemplateId()`: the saved row's `style_template`, else the one being opened) once per id (`_sdThemeSuggestions()`). Only its `pairs` are kept: they fill the theme drawer's "Made for this template" (`theme-picker-designer-drawer.md`); Settings › Theme no longer lists looks and palettes (`theme-picker-settings-row.md`).
- The lists come by a request, not in `pg_design_theme_catalog()`.

## What checks it?
- `tests/design_template_theme_suggestions_test.php`: every shipped file names built-in keys only, no list longer than the limit, no repeat (`pg_design_template_suggestions_unknown()`); the first pair is worn; the first look is the template's `look`; the old `palette` stays in the list; no two templates lead with the same palette and look.
- The forum and magazine load tests expect the new first palette (`pine`, `warm-mono`).

Related: docs/memory/designer/design-template-theme-suggestions.md, docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/designer/design-theme-paper-accent.md
