---
name: design-template-read-alone
description: pg_design_template() reads one template's file or row alone; the editor home's thinned list pg_design_templates_light(); what each costs in memory, and what is still heavy
module: designer
---

## How is one template read?
- `pg_design_template($id)` includes only `includes/design_templates/<id>.php` (`_pg_tpl_builtin_load()`), or reads only its `design_template` row for `custom-<n>` (`pg_design_template_custom_get()`), cached per id in the request (#14771). A row written earlier in the same request is found, as the Migration needs.
- Before, it built `pg_design_templates()`, every shipped file (53 files, 20 MB of PHP), to find one: each template still of the New design window took about 240 MB and half a second on a sandbox, 83–151 MB and 9–15 s on a shared host (#14762). Now 14–20 MB and some 25 ms.

## What does the editor home read?
- `pg_design_templates_light()`: the same ids and order as `pg_design_templates()`, each read and thinned one at a time (`pg_design_template_thin()`: no page trees, widgets, shared parts or assets; `preview_pages` worked out first, which `pg_design_template_preview_pages()` then returns). The start window, the template cards and the components list use it: 242 MB → 22 MB for `view_system_styles.php`.
- Enough for `pg_design_template_summary()`, `pg_design_template_theme()` and the cards; never for drawing, opening or installing a template: those take `pg_design_template()`.

## What is still heavy?
- The home still includes every template file on each opening to build the list (about 0.5 s on a server without opcache). A summary cache keyed on the files' mtimes would remove it; not built yet.
- `functions.php` loads every `includes/fn/` module: some 62 MB at the base of each request in the CLI.

Tests: `tests/design_previews_test.php`.
