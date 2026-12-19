---
name: design-template-likeness
description: The likeness test between design templates (TG1, TG7): the three profiles compared (home page, signature pages, both), the thresholds and why, the list of alike pairs, how a pair leaves it
module: design_template_likeness
---

## What does it guard?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): templates made by looking at another one came out as copies. `tests/design_template_likeness_test.php` compares every pair of shipped templates and fails on an alike pair, naming the profile, runs and sentences.
- Functions: `includes/fn/design_template_likeness.php` (`pg_design_template_likeness_profiles()`, `_profile()`, `_compare()`, `_alike()`, `_alike_in()`, `_limits()`).

## What is compared?
- Three profiles of each template (`pg_design_template_likeness_profile_keys()`): `home` the home page alone, `signature` the pages its `signature_pages` names ([[design-templates-file-format]]) without home, `all` both together. Since TG6 every shipped template has the key; which pages go in it: [[design-template-signature-pages]].
- Architect (2026-12-19, agent channel message 4504): a pair is alike when it passes the limits in any one of the three profiles (`pg_design_template_likeness_alike_in()`, checked in the order home, signature, all). Why: a share of the joined profile thinned a copied home page out (courses and realestate fell from 0.43 to 0.23 with no page changed); a big home page hides a copied signature page the same way.
- Sections: the children of the page's `<main>` (a shared part there read from `shared`). One reads as `block:<class>` (the first palette block class in it, `_pg_designer_block_css_source()`), else `widget:<regionType>` (the first system widget in it), else `class:<families>`, else `plain:<tag>`.
- A class family (`pg_design_template_likeness_class_family()`): utilities and icons say nothing; a Bootstrap component is itself (`card-body` is `card`); any other class loses its prefix (`pbw-eyebrow` is `eyebrow`).
- Runs: every three sections in a row on one page. Sentences: `text`, `html` and `alt` values, `{{site_name}}` taken out, split at . ! ? and line ends, lower case without signs; one with fewer than 5 words holding a letter is left out (button words, telephone numbers).

## When are two templates alike?
- In one profile: more than 0.25 of the runs, or more than 0.10 of the sentences, of the smaller template's set in common, and at least 2 of them (`pg_design_template_likeness_limits()`).
- Why (measured on the 56 home pages, 1,540 pairs, 2026-12-19): 1,481 pairs shared no run, 56 one, 2 two, 1 three. One shared run is the system's ordinary order (Google Reviews beside a list widget), never enough; two or three out of five to seven is a copied order. Sentences: 324 pairs shared one (a stock phrase), one pair two at 0.04.
- The minimum of 2 keeps a short page (News has 3 sentences, Forum 4 runs) from failing on one chance match.

## Which pairs are on the list?
- Taken again in TG7 with the three profiles, the one time it could grow; `_test_dtl_known_pairs_start()` is 4:
- `pinegrap-charity|pinegrap-market`: signature profile, 4 runs, 0.36 (joined 0.21).
- `pinegrap-courses|pinegrap-realestate`: home profile, 3 runs, 0.43 (joined 0.23).
- `pinegrap-coworking|pinegrap-marina`: home profile, 2 runs, 0.40 (joined 0.20).
- `pinegrap-ferry|pinegrap-florist`: home profile, 2 runs, 0.40 (joined 0.15).
- No pair shares sentences past the limit. The list is `_test_dtl_known_pairs()` in the test; it may only shrink, and the test refuses more pairs than its start count.

## How does a pair leave the list?
- One of the two templates gets its own section order on the pages of the profile that finds the pair (its home page, or its signature pages rebuilt), until no profile does. The test then fails with "is no longer alike: take it off": the same PR removes the pair and lowers `_test_dtl_known_pairs_start()` to the new count.
- A new template (Bike Shop first, TG5) is on no list: its PR passes the test in all three profiles or changes its home and signature pages until it does.
