---
name: settings-seo-open-rows
description: Site Settings › SEO, the five rows opened (SE2): pg-switch rows, the two code fields folded with Empty or a line count, IndexNow as a connect row, colour swatches, Merchant fields two a row
module: seo_settings_open
---

## How are the opened rows drawn?
- One column, group labels (`h3.pg-group-label`), every switch a `pg-switch` with one `p.pg-field-help` line tied by `aria-describedby`; no `div.switch`, no popover, no `collapse-switcher`.
- Helpers in `includes/fn/seo_settings_open.php`: `pg_seo_settings_switch()`, `pg_seo_settings_group($label, $id)`, `pg_seo_settings_code_fold()` (built on `pg_sub_fold()`), `pg_seo_settings_code_lines()` / `_code_state()` ("Empty", "2 lines"; blank end lines not counted), `pg_seo_settings_swatch()`. Test: `tests/settings_seo_open_test.php`.
- `includes/settings/prep.php` requires the file for the Site icon, Social sharing, Structured data blocks and the firewall's AI switches (`$output_waf_ai_block`).

## What does each row hold?
- Search engines (after board C, #12397): title and description each under its label at the column's width, the counter line under the field in words ("52 characters · 50 to 60 reads best", `initSeoCounters()` with `words: true`, this pane only).
- Search engines, then: group "Site map and crawling" with the sitemap.xml and robots.txt fields as folded sub-rows (`pg_sub_fold()`, `sub-fold-row.md`; ids `<id>_fold`) saying Empty or their line count; "Block All Search Engines" a quiet button under them (it opens the robots fold); the two switches; group IndexNow with a connect row (pill, Manage/Connect in Connections); "Search and audits →" a plain link at the end, flush with the column.
- The pane's section bar names the five parts as their rows do (Search engines, Site icon, Social sharing, Structured data, AI crawlers; `registry.php`); the cards' own headings stay, so their old names still find them in search (#12397).
- Site icon: the site icon picker, the group Installed Application (`pgsub-app`) with the application icon.
- Social sharing: the default share image, the Share card switch, its cause or note line (amber when the server cannot draw), the group Card colours with the two colours as swatches with their hex value, two a row from 768 px. The swatch's edge is the shared rule (`settings-card-shared-style.md`).
- Structured data: the switch, then the Site-Wide JSON-LD and the group Google Merchant drawn whatever its state; the six Merchant fields `col-12 md:col-6`, each in an inner `div`. An empty "Merchant Country" takes General's country as its placeholder, and a line names the shipping methods beside the shipping promise ([[shop-country]], #21025).
- AI crawlers: the two robots switches, group Firewall (the two AI switches, Update Bot IP Lists with one line holding the lists' ages), group llms.txt (the switch, the field), the robots.txt and llms.txt links at the end.

## What stayed?
- Every field name, id and value, the card ids, `pgsub-indexnow`, `pgsub-sitemap`, `pgsub-app`, `seo.save.php`. Help lines were cut to one line each; what "Allow AI training" does is unchanged.
- Block All Search Engines (`pgRobotsCatchAllClosed()` in `includes/settings/seo.php`) reads the text group by group with comments off, as the row's line does (`pg_robots_catch_all_closed()`): a `Disallow: /` in another crawler's group no longer makes it say "This rule has already been added." while the site is open. After writing the rule it sets the robots fold's line count to the new text (#12451). Test: `tests/settings_seo_robots_block_test.php`.
- `pgSettingsFoldReveal()` (`backend.src.js`) also opens a closed `details` around the element it reveals, so a search hit or a refused field inside a fold is seen.
- The scan's SEO line (white colour box unseen, spacing) is fixed here (SE2, #12339) and gone from `plans/settings-scan-findings.md`.

Related: docs/memory/ui/settings-seo.md, docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md
