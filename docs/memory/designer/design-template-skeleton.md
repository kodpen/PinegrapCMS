---
name: design-template-skeleton
description: File layout of a design template built in steps: the main file, its folder of part files in one scope, what a part returns, the assembly and its tests; names no template as a model
---

## Why is the layout written here?
- Plans used to send a worker to another template's folder for the layout, and the look came with it (owner, 2026-12-19, `workflow/decisions-made-product-264.md`). The layout is the same for every template built in steps and is read here; the look comes from the template's brief ([[design-template-brief]]).

## Which files does a template have?
- `includes/design_templates/pinegrap-<id>.php`, the main file, written by the last step (assembly), and the folder `pinegrap-<id>/` with one part file a step. Every file has the Pinegrap header block and the `PG_FUNCTIONS_DIR` gate.
- `parts.php` first: the sample data, the pick lists and the node helpers as closures (`$el`, `$heading`, `$para`, `$link`, `$image`, `$container`, `$row`, `$col`, `$root`, `$widget`, `$shared`, `$bind`, `$show_when`, the motion helpers). `cards.php` next: the shared parts (header, footer, account bar, notice, staff bar) and the cards and form fields the pages repeat. `mail.php`: the e-mail page parts.
- Then one file per group of pages: the public pages, each of the sector's collections or requests, the shop, `standard.php`, `account.php`.

## How do the files meet?
- The main file includes them in that order in its own scope: a later file uses the variables of the earlier ones, so a helper is written once, in `parts.php`.
- A page file ends with `return array('pages' => $…_pages, 'widgets' => $…_widgets);` and the main file keeps it as `$<name>_part`. Pages are listed in the order the editor shows them, a part's e-mail pages last.
- The main file merges the parts' pages and widgets, marks the search sections (`$search_sections`, `designer/design-templates-standard-pages.md`), and returns the template array: name, version, order, icon, description, palettes, looks, features, catalog, pages, widgets, shared, folders, the User Styles and fonts (`design-templates-file-format.md`).

## What do the standard and account pages place?
- The keys of `design-templates-standard-pages.md`, the same in every template. An account page places its system widget with `'tree' => 'starter'` and takes the template's look from the shared parts around it; it draws no form of its own.
- A feature's page places the widget the widget map names (plan `template-guards`, step TG2).

## How is it tested?
- One test a part, `tests/design_template_<id>_<part>_test.php`, written with the part: the keys it returns, every text through `lang()`, the placeholders that must resolve. The assembly adds `tests/design_template_<id>_assembly_test.php` and puts the template into the shared lists (theme suggestions, features, text contrast, the likeness and widget map tests).
- A step runs its own template's tests and the shared ones before the push.

Related: docs/memory/designer/design-templates-file-format.md, docs/memory/designer/design-template-brief.md
