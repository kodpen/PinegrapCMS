---
name: workspace-ai-store-attribute-offer
description: Pinegrap AI's product attribute kind (options added, renamed, removed) and a new offer as POST /offers takes it: shared writes, scopes, the leave (PP4g)
module: product_attribute_write
---

## What does product_attribute do?
- A kind of `ws_change_types()` from `ws_ai_store_kinds()` (`includes/workspace/ai_store_kinds.php`), where the shop runs: create, update, delete. Fields `name` (unique code), `label`, `options`, `remove_options` (lines).
- `options` as the route's options: "XL" adds an option, "12: Medium" renames option 12; options not named stay. `remove_options` names an option by its label (folded as the attribute screen folds it) or as "12: M": the label is looked for first (a size 38 is no id), an id alone or one whose option has another label by now is refused, so the card always says what goes.
- Both lists have a column of the record that is always empty (`__options_sent`, `__options_removed`, `ws_ai_store_record_of()`): a field with no column is a remark, and `ws_changes_input()` refuses an update of remarks alone.
- Checked by `ws_ai_store_attribute_plan()`: the name not taken, the option problems and plan of the route, in the route's words.

## Where do its writes live?
- `includes/fn/product_attribute_write.php`: `pg_product_attribute_options_from()`, `pg_product_attribute_option_plan()`, their problem words, `pg_product_attribute_name_taken()`, `pg_product_attribute_create()`, `_update()`, `_delete()`. The `product_attributes.*` routes and `ws_change_write_product_attribute()` both call them (#17391).
- A delete takes the attribute off every product and group. The route asks `force` for one in use; on a Workspace card the person's Apply is that confirmation.

## Which permissions and the leave?
- `ws_ai_store_scopes()`: products:read and products:write, as its routes; the store's right (`ecommerce`) to read or apply.
- `ws_talk_leave_kinds()` classes it `may`: a name or label goes back as it came. `options` and `remove_options` are tier 3 (they reach every product in them) and a delete is tier 3, so those are asked.
- Pinegrap AI finds the id with search_records (type product_attribute), which lists each option as "id: label".

## How is an offer made new?
- The `offer` kind of `changes.php` takes `create`: `code` (required), `require_code`, `conditions` and `actions` (kind `objects`: a list of objects as POST /offers takes them, `ws_change_objects()`), with status, description and the dates.
- `ws_ai_store_offer_checked()` loads `offers_create.php` (`PG_API_PANEL`, as `change_page.php` does), reads the fields with `api_offer_payload()` and checks them with `api_offer_create_check()`, which `api_offer_create_checked()` (the route) also wraps. Written by `_pg_offer_save()`, which logs, audits and announces `offer.created`; `ws_change_audit_target()` writes no second line.
- Its create-only fields are tier 3: a new offer is always asked.

## Claude's half?
- Claude has `product_attributes.*` and `offers.create`; `workspace.changes.propose` takes both kinds (scope products:read for an attribute, the offer tag's for an offer).

## What is left?
- Nothing of PP4g: the store's settings are kinds of their own (`workspace-ai-store-setting-writes.md`, #17465).

Related: workspace-ai-store-setting-writes.md, pinegrap-ai-store-writes.md, pinegrap-ai-store-writes-more.md, docs/memory/api/api-product-attributes-hunt.md
