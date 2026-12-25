---
name: settings-tidy-census
description: Survey of the Site Settings categories (owner 2026-11-21: tidy every settings screen): the contradictions and scattered settings still open, with the plan that takes each
---

## What is this?
- Owner (2026-11-21): find and fix the settings screens' contradictions, gather settings spread over several places, make old screens modern. Architect (2026-11-21, message 11313): one category a plan, each asking the architect only for the parts it truly lacks.
- Owner (2026-12-25, agent channel): a second round that gathers scattered settings. Its other two parts are written at the same time in `settings-tidy-census-since-november.md` and `settings-tidy-census-modules.md`; this file keeps the lines the first round left open.
- Read on development 1c77838b32; paths under `pinegrap/`. What was fixed is in each category's `ui/settings-<category>.md`; only the open lines stay here, and the plan that takes a line deletes it. The categories' order: `settings-tidy-census-order.md`.

## Which contradictions are still open?
- None. K2, the sales watch hidden in Operations alerts, is a card of its own since #11876 (`ui/settings-maintenance.md`).

## Which settings are still spread?
- Each waits for the architect; no plan takes it yet. The values, their readers and the ways to join them are in the file named.
- Seller identity, in General › Organization and in Ecommerce › Product feeds: `settings-tidy-census-seller.md`. Recommended: an empty Seller name follows the organization's name, one typed differently stays.
- The location database's note and button, in Firewall and HTTPS › Countries and in Languages and Translation › Automatic Language Redirect: `settings-tidy-census-open-lines.md`. Recommended: one row in Visitors and privacy, both cards lead to it.
- Deleting many at once, in Accounts and sign-in, and Bulk changes, in Assistants and agents: `settings-tidy-census-open-lines.md`. Recommended: both switches in one row, each with its own value.

## What became of the scan's Updates and maintenance line?
- Settled, opened again on 2026-12-25 at 1440 and 390 px. The value bubble always shown over "Free disk space below %" is how a slider says its value (`ui/range-value-bubble.md`). The mini map went with the command's code editor (#11891, `ui/settings-maintenance-cron.md`).
- "A missing line" named no place. Every closed row has its line of state. In Operations alerts one hairline stands, above Alert recipients, as the shared card style draws it over a field that follows another line; switches get none.

Related: docs/memory/plans/settings-tidy-census-order.md, docs/memory/plans/settings-tidy-census-seller.md, docs/memory/plans/settings-tidy-census-open-lines.md
