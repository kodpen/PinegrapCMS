---
name: change-tier-fields
description: Fields a kind marks as tier 3 (a file's folder, tax, offer dates, mail addresses), a contact's opt-in and replaced address, the journal's line of a held field, how a new field gets its tier
---

## Which fields does a kind mark as tier 3?
- One that changes who may open or read something, where data is sent, or what a customer pays.
- `file`: `folder_id`. `page`: `address`, `folder_id`. `offer`: `start_date`, `end_date`. `form_new`: `notify_email`. `form`: `remove_sender`. `channel_file`: `channel_id`.
- `product`: `taxable`, `tax_rate`, `tax_class`, `shippable`, `free_shipping`, `selection_type` (a donation's price is typed by the customer), `vat_exemption_code`, `reward_points`, `zone_ids`, `gives_tickets`, `email_page_id`, `gift_card_email_page_id`, `submit_form` and its fields, beside those it had. `product_new` reads the product's list, it has none of its own.
- `variant_set`: `taxable`, `tax_rate`, `shippable`, `free_shipping`, `price_rules`, `variants`.
- `shipping_method`: `enabled` and `protected` (visitors and customers are not offered a protected method, `get_protected_shipping_method_filter()`), beside its amounts and lists.
- Looked at and left: a page's `canonical_url` and `comments_login`, a comment's and an event's `published`, measures, quantities, `plan_item`'s `scope`.
- `page_new`'s `folder` is not: its tool always sends one, and publishing has its own switch, "May publish".

## What of a contact's opt-in and e-mail address?
- `opt_in` (`asks_yes` of the kind): a yes is asked of a person every time, whatever the tier or the leave; a no is written. Read from the value (`ws_change_asks_always()`, `ws_change_row_values()`); a value not known asks. A flow's change box, built by a person, is not asked for it.
- `email` (`replaces` of the kind): tier 3 when the change writes over an address that is there (`ws_change_replaces()`); an empty one filled and a new contact stay ordinary.
- They hold on the roads that apply a contact's change unpressed: a leave and a channel's agent. No area of the assistant box proposes one.

## Is a new record judged the same way?
- Yes, by the field's name, whatever its value: the gates are given names, not values. So a canvas saved into a folder of Files is tier 3 (`agent-canvas-save.md`).

## What does the assistant box do with such a field?
- "Changes that cannot be undone" off: refused, also at "Proposes"; the other fields go on. A new form goes on without its address, and the journal says so. On in the box alone: proposed. On in the box and the site: applied at "Applies". The gate: `workspace-flows-assist-applies.md`.

- The journal's line names what was held and by what (`ws_assist_held()`): "Outside its permission · wanted to change … · Folder · “Changes that cannot be undone” is off · not done".

## Who reads the list?
- `ws_change_tier()` (a channel agent, the Site API's proposals, a flow's change box) and `ws_assist_change_tier()` (the assistant box). Neither has a copy.

## How does a new field get its tier?
- `tests/workspace_change_tier_fields_test.php` names the fields of these kinds that are not tier 3. A new one fails there until it is put in the kind's `tier3` or in that list.

Related: docs/memory/workspace/agent-risk-tiers.md
