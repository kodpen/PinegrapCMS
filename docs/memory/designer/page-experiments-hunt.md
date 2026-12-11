---
name: page-experiments-hunt
description: The bug hunt in page experiments (A/B tests) (2026-12-11): what was fixed, what was read clean, what is left
module: experiments
---

## Which area was it?
- The Experiments sheet (`page_experiments.php`, `includes/fn/experiments_sheet.php`), the results screen (`experiments.php`, `includes/fn/experiments_results.php`), serving and goals (`includes/fn/experiments.php`, `get_page.php`, `get_page_content.php`, `page_view.php`, `custom_form.php`, `pg_order_complete()`), the router's part read in `includes/fn/page_cache.php`, and the API (`includes/api/resources/experiments.php`).

Related: docs/memory/designer/page-experiments-model.md, docs/memory/designer/page-experiments-sheet.md, docs/memory/ui/experiments-screen.md
