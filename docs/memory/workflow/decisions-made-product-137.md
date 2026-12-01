---
name: decisions-made-product-137
description: Decisions made, product part 137 (2026-12-01): a new installation starts with structured data (JSON-LD) on; running sites and restored backups keep their value
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-136.md`.

## Does a new installation start with structured data on? (owner, 2026-12-01, agent channel poll 17, message 275)
- Before: `config.strutured_data` defaults to 0 and no install step sets it, so a new site prints no JSON-LD until "Describe pages to search engines with structured data" is turned on in Site Settings › SEO.
- How it came up: the owner's request of 2026-12-01 to check the JSON-LD and the feeds; dev.pinegrap.com itself printed none.
- The question, with what it leaves alone: whether a new installation starts with the switch on; running sites and restored backups not changed.
- Owner: "Evet, yeni kurulumda açık".
- Decided: the installation of a starter site turns the switch on, the way it turns on `max-image-preview:large` (`decisions-made-seo.md`). The switch stays where it is; whoever runs the site may turn it off.
- Not changed: the column's default (0), an upgrade, a restored backup, what the JSON-LD holds.
- Running sites: nothing changes.
- Plan: structured-data-feed-quality, step LD5.

Related: docs/memory/workflow/decisions-made-product-136.md, docs/memory/workflow/decisions-made-seo.md, docs/memory/platform/structured-data-open-graph.md
