---
name: release-notes-lines-open-3
description: Lines the open version's release notes still need, third file: adding Jersey, Guernsey and the Isle of Man to a running site by hand
---

## Which lines were added on 2026-12-29?
- A new site's country list has Jersey, Guernsey and the Isle of Man (#23552). An update adds none to a running site: a shop that sells there adds each in All Countries with Create (Country, Code JE, GG or IM, Zip Code Required on), then ticks it in the shipping zone of the United Kingdom. The Isle of Man is then taxed as the United Kingdom without being ticked in its tax zone; Jersey and Guernsey pay no VAT unless a tax zone names them.
- A running site that already added the Isle of Man by hand, with a tax zone on the United Kingdom and none on the Isle of Man, charges the United Kingdom's tax there after the update.

## Where are the other lines?
- `release-notes-lines-open.md` and `release-notes-lines-open-2.md`.
