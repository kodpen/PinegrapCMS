---
name: seo-panel-run-buttons
description: SEO detail panel and SEO card: Refresh score / Analyze HTML run the link step, work on every edit screen, update every score shown; counter measures like the score; missing page is not found
---

## What does "Analyze HTML" run for one record?
- `pg_seo_analyze_record()` (`seo_structure.php`) loads `seo_links.php` itself, so the page and catalog passes resolve the links, write `seo_link`, store the `links` findings and (pages) `seo_link_score`, as the nightly batch does. Before, the `function_exists('pg_seo_process_links')` guard skipped the step silently for the panel button and every save-time call (#5845).

## Which screens print the buttons' click handler?
- `pg_seo_render_checklist()` draws the buttons only; the handler is `pg_seo_render_run_script()` (printed once per page). The Pages and Products lists print it for the analysis in their Details panel (the SEO drawer is gone, #9367); Edit Page, `edit_product_group.php` and `product_builder.php` print it beside the checklist. The product screens did not, and the buttons did nothing (#5846).

## How are the buttons drawn, and do they recalculate?
- `pg_seo_render_run_buttons()` draws them as `pg-button pg-button-quiet pg-button-sm pg-seo-run` with their icon and name (look A, #14286). Both ask with an `action`, so they always recalculate, even where the panel showed the stored analysis (`read=stored`, `list-seo-details.md`).

## How does a refresh update the other scores on the screen?
- With `fragment=checklist`, `get_seo_analysis.php` also sends `pg_seo_render_fresh_indicators()`: two inert `<template data-pg-seo-fresh="badge|bar" data-pg-seo-key="type:id">` holding the new badge and list bar.
- The handler copies each into every element whose `data-pg-seo-badge` / `data-pg-seo-bar` equals the key: the card heading badge on the three edit screens, the bar link of the Pages, Products and Submitted Forms lists (#5849). The bar's template also carries the link's new label (`data-pg-seo-name`).

## Which colour is the panel's large score?
- The band's `ink` from `pg_seo_score_color()`, as in `pg_seo_render_bar()`; the fill `#fd7e14` read 2.36:1 on the light ground (#5848).

## How does the live character counter measure?
- `pgSeoMeasuredLength()` (`backend.src.js`): PHP's `trim()` set removed from both ends, a letter outside the BMP counted once, like `pg_seo_normalize_entity()` + `pg_seo_text_length()` (`includes/fn/seo.php`). The raw UTF-16 length showed 150 ✓ while the checklist scored 149 (#5847).

## Why does a Japanese title count double?
- Architect (2026-12-24): a wide letter (East Asian Width W or F, Unicode 17.0.0's EastAsianWidth.txt) takes the room of two in a search result, so it counts as two in a title and a description; 50-60 and 150-160 stay. A line under the counter and in the checklist says so when the text holds one.
- One list in PHP (`pg_seo_wide_letters()`) and script (`PG_SEO_WIDE`), held together by `tests/seo_wide_letters_test.php`. Half-width katakana, Thai, a combining accent count once; most emoji two, one joined of several more.
- Stored scores follow at the next full refresh (7 days).

## What does the panel say for a page id that does not exist?
- "Sorry, we could not find that record." without a log line, like products. The access-denied log line is written only for an existing page the user cannot edit (#5850).

Test: `tests/seo_panel_run_bugs_test.php` (also the Turkish lines of #5851).
