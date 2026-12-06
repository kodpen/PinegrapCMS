---
name: bug-hunt-areas-background-render
description: Bug hunt in the background page renderer (2026-12-06, #13847): pg_background_render() and its passes (structure, records, accessibility, search index); what was fixed and what read clean
module: background_render
---

## Which area was it?
- `includes/fn/background_render.php` and its passes: `seo_structure.php`, `includes/fn/seo_record.php`, the accessibility pass in `includes/fn/a11y.php`, `update_search_index.php` with `pg_search_index_render()`, and their tests.

## What was fixed?
- The structure pass deleted every `seo_issue` row of a page it could not render or no longer covers, the accessibility findings and the contrast and target size measured in the editor included. It leaves `a11y_` rows now (`platform/background-render.md`).
- A record whose render failed kept the score of its earlier render beside its `render_failed` finding. The audit clears the score's time before the render (`visitors/seo-record-audit-rows.md`).
- A catalog detail page was rendered only with a product placed directly in the group of the first catalog page pointing at it; with products in subgroups, or a catalog with no group picked (0, the top), the page was never checked by the structure or accessibility pass. It reads every catalog page and the enabled subtree now.
- Tests: `tests/background_render_passes_test.php`.

## What was read and found clean?
- `pg_background_render()`: the catch of any Throwable, buffers above the caller's level, `$_GET`, the lent token and the rendering flag put back in `finally`, nested calls.
- The pass scopes (`pg_render_pass_scope()`, `pg_render_pass_covers()`), the a11y cursor and its end-of-pass clean-up, `pg_seo_store_issues()` scopes, the record queue, stale rule and clean-up.

## What was met and left?
- The accessibility pass counts a page it has no item to render with (a calendar event view with no event) as failed on every pass, where the structure pass skips it silently; a behaviour choice, not changed.
- A page whose render fails keeps its link rows from the earlier render (the structure findings make way for `render_failed`); left, as a render error says nothing about its links either.
