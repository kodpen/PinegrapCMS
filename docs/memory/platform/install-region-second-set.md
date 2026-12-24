---
name: install-region-second-set
description: The region files of the United Arab Emirates, Poland, Czechia, Romania, Greece, Saudi Arabia, Mexico and Ukraine: rate and source, the tax's own name, shipping days, what is not seeded
module: install_region
---

## What does a new site in these countries start with?
- Its currency, one tax zone with the standard rate holding the whole country, one shipping zone and one sample "Standard Shipping", in the shape of `install-region-euro-countries.md` and `install-region-own-states.md`.
- Only the standard rate: no region file holds a reduced one.
- Not seeded: Brazil. A country whose official page could not be opened has no file and starts as `install-region-built.md` says.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-euro-countries.md, docs/memory/platform/install-region-built.md
