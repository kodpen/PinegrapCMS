---
name: bug-hunt-areas-help-url
description: Bug hunt of the panel help links (get_help_url.php, 2026-12-08): no fault a user meets, the topic check tightened, guard tests added, what was read clean, what was left
---

## What was hunted?
- `pinegrap/get_help_url.php` and its callers: `pg_help_url()` and the header, account menu and F1 in `includes/fn/output.php`, the settings dialog's help (`includes/settings/modal.php`), the config-error screen in `router.php`, the Artifact Canvas in `includes/fn/image_editor.php`. Start files: `ui/panel-help-links.md`, `user-docs-pages.md`, `user-docs-help-anchors.md`.

## Which faults were fixed?
- None that a user meets. One guard was tightened: the topic check used `$`, which also matches before a final line break, so a topic ending in `\n` was kept. It is now `\z`. No screen builds its topic from input, so nothing reached it.

## What do the new tests guard?
- `tests/help_url_test.php`: every page named by a table row, a literal `'help' => 'page#anchor'` of a screen or a `pg_help_url(array('topic' => …))` call is one of the 32 pinegrap.com pages (list in the test, from `user-docs-pages.md`; a new page goes into both).
- The language prefix: `tr` gets `/tr/`; `en`, `de`, `pt-BR`, an empty language or none get the English root.
- A screen with no row, a non-array argument and an unsafe topic (markup, `javascript:`, capitals, two anchors, `//host`, `?`, a line break) all give the introduction.
- `?filter=` lists: a known filter, an unknown one and an array filter.
- Each category of `pg_settings_categories()` has a `settings_<key>` row (keys read from the source, as the function needs the database).

## What was read clean?
- Every table row and every literal topic names an existing page. Every settings category has a row.
- The panel language: `lang(array('info' => ''))` gives a lower-case code; a front-end page in another language gives that language to the toolbar, the same language the toolbar's text uses.
- The list filters of `view_pages`, `view_contacts`, `view_users`, `view_regions`, `view_products` (the product filter remembered in the session too).
- Escaping: `h()` in the header button, the account menu row, the settings dialog and `router.php`; `escape_javascript()` in the head script. No hard-coded pinegrap.com documentation link outside the table.

## What was left, and why?
- Anchors cannot be checked from a cloud session (pinegrap.com answers 403). The known missing one is still `commerce-cont#markets` (`user-docs-help-anchors.md`). `design#page_designer` (`edit_page_layout`) is the table's only anchor with an underscore; it was not checked on the live page.
- Contacts `hot_contacts` and `suppressed`, and products `low_stock_products` and `out_of_stock_products`, have no filter row. They open the list's own section, which is not a fault.
- `theme_designer.php` draws no help button or Help row, so F1 does nothing there. It is a screen without a help control, not a wrong address.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/panel-help-links.md
