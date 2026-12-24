---
name: seller-address-typed
description: When the organization's address counts as given (empty, a sample, typed), what the set-up card, the go-live check and Site Settings say about it, and how a reader draws an address nobody typed
---

## When is the seller's address given?
- `pg_organization_address_state()` (`includes/fn/organization_address.php`, pure) answers `empty`, `sample` or `typed` from `config.organization_address_1` to `organization_zip_code`. The country alone is `empty`: an installation chooses it, nobody typed an address.
- `sample`: the street is a sample's street, or every filled part is the same sample's. The samples a new site once started with stand in `pg_organization_address_samples()` (the Turkish "1234 bir mahalle ve sokak, Konak, İzmir 99999", the English "1234 Any Street, Anytown, Any State 99999"); a running site still holds them.

## What does the owner see?
- The "Legal texts" row of the set-up card and of the go-live check: must-fix while the shop's legal documents are on and the address is empty or a sample; a warning while they are off, because the packing slip, the printed order and the return address read the same fields. "Do it" opens Site Settings > General > Organization.
- The line under "Legal documents" in Site Settings > Privacy says the same.

## How does a reader draw an empty address?
- It draws nothing: no comma, no empty line, and not the country alone as a sender (`pg_organization_address_given()`).

## Why?
- Symptom: a new shop's distance sales contract, packing slip and printed order named a street nobody had typed, and the go-live check passed it. A contract that names an address nobody gave is a fault.
- Architect (2026-12-24): a new installation writes no street, town, state or postal code; the country stays, it is chosen.

Related: docs/memory/platform/install-region-files.md, docs/memory/ui/launch-journey-catalogue.md, docs/memory/commerce/order-legal-documents.md
