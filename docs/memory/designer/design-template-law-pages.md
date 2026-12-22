---
name: design-template-law-pages
description: Law Firm template 1.3.0 (law-2): its home and signature pages on the Law Firm block family, fades only, the consultation page's conflict check, what was opened on a sandbox
---

## What did 1.3.0 change?
- Built in `law-2` (`plans/design-template-own-looks-order.md`) on the `law-` family ([[designer-blocks-law]]). New installs only; installed designs are unchanged.
- The three blocks are drawn in PHP in `parts.php` with the block's structure, classes and label: `$counsel_hero`, `$results_ledger($items, $title, $lead, $results_href, $extra, $class)`, `$conflict_check($book_href)`. Their rules ship through `pg_design_template_user_styles(array('locations-map', 'law-counsel', 'law-results', 'law-conflict'), …)`.
- Home: Counsel Hero (keeps the `plw-hero` wash; the urgent line is a `tel:` link), practice areas, Conflict Check, lawyers, clients' words with `google_reviews`, the Case Results ledger (all four results), Insights, the call band. The figures band and How It Works left the home.
- Practice areas: the cards, then How It Works (the four steps) moved from the home.
- Area pages and the results page: the ledger replaces the result cards and the alert note; an area without results (family, ip) has no ledger. The results page's ledger is its `results` search section.
- Consultation: the Conflict Check under the form, without its button (`$conflict_check('')`).
- Lawyers, fees, about, careers: the same content, with motion.
- Each result carries `length` ("Closed in 4 months"), the ledger's second outcome line.

## How do the pages move?
- `$fx`, `$fade_in`, `$fade_row` in `parts.php`: headings fade in on view, card rows fade in one card after another, the hero's card on load. Only fades: a firm's page stays quiet ([[design-template-own-look]]).

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-law&page=<key>&look=<look>&palette=<palette>`, reduced motion: home, practice, area_corporate, area_family, lawyers, results, fees, about, careers, consultation × ink-sand, nordic, midnight × corporate, paper × light, dark × 1440, 390 px (240 loads). `pg_contrast.js` found no text under its minimum; no sideways scroll, PHP message or page error.
- A colour that stayed the same under all three palettes: only the rating stars' `text-warning`, kept on purpose ([[design-template-law-theme]]). Corners changed with the look on every page. Nothing needed a fix.

## What does the online booking sell?
- The sample services of `pinegrap-law.php` (`booking`) are the ones the pages speak of: "First consultation", 30 minutes, free (1.3.3; it was "Initial consultation", 60 minutes for $150, beside a home page, a fees page and an FAQ that promise 30 minutes free), and "Document review", 30 minutes. Test: `test_law_online_booking_keeps_the_free_first_consultation`.

## Which words do the careers and the statuses use? (1.3.4)
- "Apply now", "Apply for a Job", "Job Application(s)", "Position applied for"; statuses start with "Request received" and "Application received". The shared Apply, Application, Position and Received are the panel's: a Turkish site read "Uygula", "Uygulama", "Konum", "Alınan". Test: `test_law_careers_use_job_words`.
- A figure goes through `lang()` for its thousands separator: `lang('1,200') . '+'`. Test: `test_law_figures_are_translated`.

## Which test covers it?
- `test_law_pages_on_the_law_blocks` in `tests/design_template_law_assembly_test.php`; `test_law_data_hangs_together` asks each result for its `length`.

Related: docs/memory/designer/design-template-law.md, docs/memory/designer/designer-blocks-law.md
