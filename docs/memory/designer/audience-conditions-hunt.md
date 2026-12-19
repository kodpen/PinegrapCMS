---
name: audience-conditions-hunt
description: Bug hunt of the audience conditions on page elements (2026-12-19): what was fixed, what read clean (tokens, cache copies, editor list), what was left
module: page_audience
---

## What was read?
- `includes/fn/page_audience.php` whole, its callers in `page_facts.php` and `get_page_content.php`, the audience parts of `page_cache.php` (stub, copy keys, follow, store targets, private headers) and the router's geo load, the editor's list in `style_designer.src.js`.
