---
name: settings-seo-tidy
description: Plan: Site Settings › SEO as folded rows (Search engines, Site icon, Social sharing, Structured data, AI crawlers), each with a line of state, steps SE1 to SE3
priority: 6
---

## What is asked?
- Owner (2026-11-21): every old settings screen made modern. SEO is one of the six panes still drawn as five open cards; the scan left "the white colour box unseen, spacing" (`settings-scan-findings.md`). Drawn: `ui/settings-last-panes-drawing.md`, boards A and C.

## What is there today? (`includes/settings/seo.php`, 250 lines, read 2026-11-28)
- Cards `pgset-seo`, `pgset-site-icon`, `pgset-social`, `pgset-structured`, `pgset-ai`. The middle three print blocks built in `includes/settings/prep.php` (about lines 654 to 870); the firewall line of AI crawlers is `$output_waf_ai_block`.
- `pgset-seo`: a "Search and audits" button above the first field, the two texts with counters, "Site Map and Crawling" with two code fields and "Block All Search Engines" (`pgRobotsNoIndex()`), two old `div.switch` switches, the IndexNow block (`pgsub-indexnow`).

## What must it never do?
- Change a field's name, id or value, a settings key, `seo.save.php` or what a save writes; one Save a pane; the card ids, anchors and search words stay.
- Move AI crawlers out of SEO (#3908) or change what "Allow AI training" does in the firewall (`waf/waf-ai-training-crawlers.md`).
- Type the IndexNow key here: it is connected in Connections (`ui/connections-one-place.md`); the row only shows the state and the link.

## Which rows, and what does each say closed?
- Search engines: "Title and description written", then "IndexNow connected" when it is. "No web browser title yet" with an amber pill "Title missing"; "Closed to every search engine" with the pill "Closed to search" when the robots text carries `User-agent: *` with `Disallow: /`. Both ask for attention.
- Site icon: "Site icon chosen", then "no application icon" or "application icon chosen"; "No site icon yet".
- Social sharing: "Share card on" or "off", then "default share image chosen" when it is.
- Structured data: "On", then "shipping and returns told to Google Merchant" when those fields are filled; "Off".
- AI crawlers: "Training not allowed" or "allowed", "assistants let in" or "kept out", "llms.txt published" when on.

## How are the rows drawn open?
- One column, group labels, every switch a `pg-switch` row with one line of help.
- Search engines as on board C: the two texts with their counters, "Site map and crawling" (the two code fields folded, each saying "Empty" or its line count; "Block All Search Engines" stays a quiet button under the robots field), the two switches, IndexNow as a connect row, "Search and audits" as a link at the end.
- Social sharing: the two colours as swatch fields with an edge, so that white is seen; the share image and the logo as picture fields.
- Structured data: the Google Merchant fields two a row from 768 px under their group label. AI crawlers: the two switches, then "Firewall" and "llms.txt" as groups, the two file links at the end.

## Which steps? (one at a time; tests red first)
- SE1 (M) The fold: rows, lines and pills as pure functions in `includes/fn/seo_settings_fold.php` with its test; `seo.php` through `pg_settings_fold()`.
- SE2 (M) after SE1: the five rows opened as above; the scan's two SEO faults fixed and their line deleted.
- SE3 (S) after SE2: close-out. `ui/settings-seo.md`, the survey's lines corrected, this file deleted.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/plans/settings-tidy-census-order.md
