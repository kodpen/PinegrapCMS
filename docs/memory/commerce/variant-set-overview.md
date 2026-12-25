---
name: variant-set-overview
description: Start file for the variant-set-* files: what a variant set is in the tables, the rule its members keep, how one is made and changed, which file holds what
module: variant_set_whole, variant_set_members
---

## What is it?
- One article in several forms (sizes, colours). There is no variant table: the set is a product group whose Display Type is the variant one (`product_groups.display_type = 'select'`) and each variant is a product of its own (`products-variant-model.md`).

## Which rule do its members keep?
- Every member has one option of each attribute the set varies on, and no two members the same combination; a member short of one can never be picked on the shop. Members switched off or in the Recycle Bin count too.
- The measure is `includes/fn/variant_set_members.php`. Every way a product joins a set asks it.

## How is a set made?
- On Create Product, by the API or on an assistant's card, all through one writer: `catalog-variant-set-writer.md`. Named by words, with what is missing made on the way: `variant-set-whole.md`; its rows held against each other: `variant-set-api-rows.md`.
- The Workspace's card: `workspace/workspace-variant-set-change.md`. Prices by rule: `variant-price-rules.md`.

## How is a set changed?
- Variants added or taken out in one request: `variant-set-later-changes.md`.
- On Add/Edit Product Group: `variant-set-group-switch.md`. A whole attribute added or taken away by an operator: `variant-set-axis-change.md`.
- One product's options through the API: `variant-set-member-api-hold.md`.

## What of its product form?
- The model: `variant-set-form-template.md`. What a product that joins gets, and old orders: `variant-set-form-joins-and-orders.md`.

## What was hunted?
- Members and the ways into a set: `variant-set-members-hunt.md`. A set changed after it was sold: `variant-set-changed-after-sale-hunt.md`.
