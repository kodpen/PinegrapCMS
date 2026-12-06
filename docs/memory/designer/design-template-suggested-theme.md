---
name: design-template-suggested-theme
description: A template's `palettes` (up to three) and `looks` (up to two) (TF5, #13274): the first pair worn at Publish, the Theme pane's "Suggested for this template", designer/template_theme, the test
module: designer
---

## What does a template file carry?
- Top-level `'palettes' => array(3 keys)` and `'looks' => array(2 keys)` after `'look'` and `'palette'`, which stay: a template made from a design, or one without the lists, still has only those two. Every shipped template but hello-pinegrap has the lists, copied from `design-template-theme-suggestions.md`.
- `pg_design_template_suggestions($tpl)` (`includes/fn/designer.php`) reads them: known keys once each, in order, cut at three and two (`pg_design_template_suggestion_limits()`); without a list, the single `palette` / `look`.
- `pg_design_template_theme()` wears the first known entry of each list, else the single key. So Choose a Template's card and drawing, Use This Template, the installer and the preview addresses all start from the first pair. The single `look` is the first entry of `looks`; the single `palette` is the third of `palettes` (the one suggested before).
- No version raise: the pages do not change.

## What does the Theme pane show?
- Settings › Theme, "Look and colours" tab: in the Look and the Colour palette sections, the template's entries first under "Suggested for this template" (a stars icon), then "All looks" / "All palettes" without them. Each group is its own radio group; the worn one carries the check as before.
- The design's template is `_sdLgTemplateId()` (the saved row's `style_template`, else the one being opened). The pane asks `designer/template_theme` (`template` id) once per id and draws again when the answer has entries; a design with no template, or one answering two empty lists, keeps the one grid as before.
- `designer_screen.php` was held by #13087 when this was built, so the lists come by a request, not in `pg_design_theme_catalog()`.

## What checks it?
- `tests/design_template_theme_suggestions_test.php`: every shipped file names built-in keys only, no list longer than the limit, no repeat (`pg_design_template_suggestions_unknown()`); the first pair is worn; the first look is the template's `look`; the old `palette` stays in the list; no two templates lead with the same palette and look.
- The forum and magazine load tests expect the new first palette (`pine`, `warm-mono`).

Related: docs/memory/designer/design-template-theme-suggestions.md, docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/designer/design-theme-paper-accent.md
