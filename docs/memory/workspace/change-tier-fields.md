---
name: change-tier-fields
description: Which fields of a record are tier 3 by their kind's own tier3 list in ws_change_types(): a file's folder, tax and shipping, offer dates, a form's e-mail address; how a new field gets its tier
---

## Which fields does a kind mark as tier 3?
- One that changes who may open or read something, where data is sent, or what a customer pays.
- `file`: `folder_id`. `page`: `address`, `folder_id`. `offer`: `start_date`, `end_date`. `form_new`: `notify_email`. `form`: `remove_sender`. `channel_file`: `channel_id`.
- `product`: `taxable`, `tax_rate`, `tax_class`, `shippable`, `free_shipping`, `selection_type` (a donation's price is typed by the customer), `vat_exemption_code`, `reward_points`, `zone_ids`, `gives_tickets`, beside those it had. `product_new` reads the product's list, it has none of its own.
- `variant_set`: `taxable`, `tax_rate`, `shippable`, `free_shipping`, `price_rules`, `variants`.
- Looked at and left: a page's `canonical_url` (neither access nor money).
- `page_new`'s `folder` is not: its tool always sends one, and publishing has its own switch, "May publish".

## Is a new record judged the same way?
- Yes, by the field's name, whatever its value: the gates are given names, not values. So a canvas saved into a folder of Files is tier 3 (`agent-canvas-save.md`).

## What does the assistant box do with such a field?
- "Changes that cannot be undone" off: refused, also at "Proposes"; the other fields go on. A new form goes on without its address, and the job's journal has the line "Outside its permission". On in the box alone: proposed. On in the box and the site: applied at "Applies". The gate: `workspace-flows-assist-applies.md`.

## Who reads the list?
- `ws_change_tier()` (a channel agent, the Site API's proposals, a flow's change box) and `ws_assist_change_tier()` (the assistant box). Neither has a copy.

## How does a new field get its tier?
- `tests/workspace_change_tier_fields_test.php` names the fields of these kinds that are not tier 3. A new one fails there until it is put in the kind's `tier3` or in that list.

Related: docs/memory/workspace/agent-risk-tiers.md
