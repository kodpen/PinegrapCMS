---
name: design-template-likeness
description: The likeness test between design templates (TG1): what is compared, the thresholds and why, the list of alike pairs, how a pair leaves it
module: design_template_likeness
---

## What does it guard?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): templates made by looking at another one came out as copies. `tests/design_template_likeness_test.php` compares every pair of shipped templates (`includes/design_templates/*.php`) and fails on a pair that is alike, naming the pair and the runs and sentences they share.
- Functions: `includes/fn/design_template_likeness.php` (`pg_design_template_likeness_profile()`, `_compare()`, `_alike()`, `_limits()`), pure but for the palette block classes it reads when none are given.

## What is compared?
- The home page and the pages the template's `signature_pages` names ([[design-templates-file-format]]), all in one profile; without the key, the home page alone. Since TG6 every shipped template has the key; which pages go in it: [[design-template-signature-pages]].
- Sections: the children of the page's `<main>`; a shared part placed there is read from `shared`, the header and footer outside `<main>` are not sections.
- A section reads as `block:<class>` (the first palette block class in it, `_pg_designer_block_css_source()`), else `widget:<regionType>` (the first system widget in it), else `class:<families>`, else `plain:<tag>`.
- A class family (`pg_design_template_likeness_class_family()`): Bootstrap utilities and icons say nothing; a Bootstrap component is itself (`card-body` is `card`); any other class loses its prefix, so `pbw-eyebrow` and `pcf-eyebrow` are both `eyebrow`.
- Runs: every three sections in a row on one page. Sentences: `text`, `html` and `alt` values, `{{site_name}}` taken out, split at . ! ? and line ends, lower case without signs; one with fewer than 5 words holding a letter is left out (button words, telephone numbers).

## When are two templates alike?
- More than 0.25 of the runs, or more than 0.10 of the sentences, of the smaller template's set in common, and at least 2 of them (`pg_design_template_likeness_limits()`).
- Why (measured on the 56 home pages, 1,540 pairs, 2026-12-19): 1,481 pairs shared no run, 56 one, 2 two, 1 three. One shared run is the system's ordinary order (Google Reviews beside a list widget) and is never enough; two or three out of five to seven is a copied order. Sentences: 324 pairs shared one (a stock phrase such as "five out of five stars"), one pair two at 0.04, none more.
- The minimum of 2 keeps a short page (News has 3 sentences, Forum 4 runs) from failing on one chance match.

## Which pairs are on the list?
- None. When the test came in (home pages only) three pairs were alike: `pinegrap-courses|pinegrap-realestate` (3 runs, 0.43), `pinegrap-coworking|pinegrap-marina` (2 runs, 0.40), `pinegrap-ferry|pinegrap-florist` (2 runs, 0.40).
- TG6 took the list again with every template's signature pages: no new pair, and the three fell under the run share while they still share the same home runs (0.23, 0.20, 0.15), because the share is of all runs of the smaller template. The list is now empty and `_test_dtl_known_pairs_start()` is 0.
- The list is `_test_dtl_known_pairs()` in the test; it may only shrink, and the test refuses more pairs than its start count.

## How does a pair leave the list?
- One of the two templates gets its own section order on the home page (its polishing, or its signature pages named and rebuilt). The test then fails with "is no longer alike: take it off": the same PR removes the pair and lowers `_test_dtl_known_pairs_start()` to the new count.
- A new template (Bike Shop first, TG5) is on no list: its PR passes the test or changes its home and signature pages until it does.
