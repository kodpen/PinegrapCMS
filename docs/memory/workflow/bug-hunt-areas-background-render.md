---
name: bug-hunt-areas-background-render
description: Bug hunt in the background page renderer (2026-12-06): pg_background_render() and its passes (structure, accessibility, search index); what was fixed and what read clean
module: background_render
---

## Which area was it?
- `includes/fn/background_render.php` and its passes: `includes/fn/seo_record.php`, `seo_structure.php`, the accessibility pass in `includes/fn/a11y.php`, `update_search_index.php`, with their tests.
