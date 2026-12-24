---
name: seo-structure-hunt
description: Bug hunt of the SEO structure analysis (seo_structure.php, 2026-12-18): words of neighbouring blocks, stacked breaks, noreferrer, AggregateOffer price; what read clean
module: seo
---

## What did the hunt cover?
- `seo_structure.php`: `pg_seo_analyze_html()` and its rules, the visible text and word count, the score, the layer attribution, the render context of each page type, the stored findings, the common-region queue and `pg_seo_analyze_batch()`.
- The findings as shown in the Pages list's Details panel (SEO section, "HTML Structure" list) on a sandbox, 1440 and 390 px, light and dark.

## What was fixed?
- Visible text ran the text of neighbouring blocks together: rendered menus are written `</li><li>` with no whitespace, so "Home" and "About" read as "HomeAbout". Word counts (thin content, text ratio) were too low, and heading and link texts lost their spaces. `pg_seo_visible_text()` now walks the tree and puts a space at the edge of each block element (`pg_seo_block_elements()`), none at an inline one; `<template>` text is left out with scripts and styles.
- "Line breaks used as paragraphs" (`br_as_paragraph`) counted `Line<br>Line<br>Line` (an address, a signature) as stacked breaks, because the next-element test skipped the text between them. Only whitespace and comments may stand between two breaks now (#16323); on the sandbox the finding fell from 80 pages to 3.
- Between two breaks, whitespace includes the Unicode spaces: XPath `normalize-space()` keeps U+00A0, so the query removes them with `translate()` first, and `<br>&nbsp;<br>` (a blank line from a rich-text editor) is reported again (#16394).
- `link_blank_no_noopener` fired on `target="_blank" rel="noreferrer"`. noreferrer implies noopener, and the visual editor's check already accepted it; the stored finding now agrees.
- `product_schema_incomplete` said "price" for an `AggregateOffer` with `lowPrice` and for an Offer giving its price in `priceSpecification`. Both count as a price now.
- An uppercase Turkish link text ("DEVAMINI OKU", "TIKLA") was no generic link text: `mb_strtolower()` makes I into i, not ı. Fixed after the hunt: `docs/memory/visitors/seo-generic-link-text.md`.
- "Heavy use of inline style attributes" (`inline_style_heavy`, above 20) counted the marks Pinegrap writes into a finished page's `style` by itself, so 21 site pictures alone gave it (#19527). A `style` of nothing but those marks is left out (`pg_style_only_own_marks()`); a new mark goes into `pg_style_own_marks()` (`includes/fn/image.php`), the one list. The accessibility check reads named declarations only and was not touched by them.
- Tests: `tests/seo_structure_hunt_test.php`, `tests/seo_structure_inline_style_test.php`.
- After a click on a list row's SEO bar the fresh bar replaced the hovered one and its popover stayed at the top-left corner over the screen heading. Fixed by a general guard (`ui/popover-orphaned-control.md`).

## What read clean?
- Severity weights and caps, the registry lookups, document-only and cross-layer code lists, layer attribution, `pg_seo_store_issues()` scopes, `pg_seo_forget_findings_sql()`.
- Render context: calendar event view, form item view (submitter security), catalog detail (group subtree), designed pages with a record widget.
- The batch: mark before render, full refresh, budget checks, graph gate, remaining count; the common-region name closure.

## What was left?
- Nothing: both items once left here are fixed (above).

Related: docs/memory/visitors/seo-issues-speed-hunt.md, docs/memory/visitors/seo-structure-non-html-output.md, docs/memory/platform/audit-rule-registry.md
