---
name: install-region-states-data
description: The states, provinces and prefectures a new site lists for every country whose addresses require one: the shipped data, its source, which countries, codes and names, what a running site keeps
module: install_region
---

## Which countries' states does a new site list?
- Those of every country whose address needs one: Google's address data (chromium-i18n) names the state (`S`) in the country's `require`. The list is read from the data by a tool, never picked by hand.

## What does a running site get?
- Nothing: the update adds no state to its list. A country with states makes the state required at the checkout and changes which zones an address falls in (`commerce/zone-whole-country.md`).

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-built.md, docs/memory/commerce/checkout-state-list.md
