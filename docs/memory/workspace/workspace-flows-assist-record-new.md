---
name: workspace-flows-assist-record-new
description: New records and products of the assistant box (AB27): kinds record_new and product_new, the tool propose_record, published by a person alone, price tier 3, undo, the drawer
---

## Where is it?
- `includes/workspace/assist_record_new.php` (prefix `ws_assist_rn_`, writers `ws_change_write_record_new()`, `ws_change_write_product_new()`), loaded by `assist_areas.php`; tests `tests/workspace_flow_assist_record_new_test.php`. The checklist in the same file: `workspace-flows-assist-checks.md`.
- Areas: `records` gets `record_new` create, `products` gets `product_new` create. A box saved before the Permissions tab has `records` at propose, so it now also proposes new records.

## What is a new record?
- A record of a collection (`custom_form_pages.collection = 1`), made as the Page Design Studio's "New post" makes one (`includes/fn/record_new.php`): `pg_rec_new_form()` (rights `pg_rec_edit_may()`, "Content changes wait for approval" refuses), its refusals and the writer's checks (`ws_assist_rn_prepare()`), then `pg_rec_new_write()` with `complete` false and revision source `workspace`. Saved for later: live only once a person publishes it (the `form` kind's `complete`).
- Kind `record_new` (tag `form`, table `forms`): `form` (the collection's page id, column `page_id`) and `answers` (field name => answer). Fillable fields are those "New post" draws a control for; `ws_assist_rn_answers()` gives every one in form order, the start value for one not given, so `ws_assist_rn_record_of()` (`__rn_answers`) reads the record back the same way and undo is not stale.
- Narrowed forms: `ws_assist_scope_reaches()` cannot see a new record's form, so `propose_record` refuses a form outside them and a job's own apply refuses it too (`ws_assist_rn_apply_refusal()`).
- Undo or a delete (tier 3): `pg_submitted_form_delete()` while the record is not complete; a published one is refused. It returns the names of the deleted files, so only `=== false` is a failure (#17545). Who: whoever may edit the collection's folder (`ws_assist_rn_allowed()`).

## What is a new product?
- Kind `product_new` (tag `product`, table `products`): the `product` kind's fields without `group_ids` and `quantity`. Written by `ws_change_write_product()` create (`pg_pb_create_product()`, the starting row is not on sale). A job never puts a product on sale without a person's Apply: `new-product-options-prices-address.md`.
- Money fields, prices by market, `track_stock` and `backorder` are tier 3, so refused unless the box's "Changes that cannot be undone" is on. The name must be free (`ws_assist_rn_check()`).
- `ws_assist_rn_check()` asks `ws_pr_check()` as the product kind does: `images` on a create, each a file the applying person may pick, options, prices and catalog name. A field outside the kind is refused by name. The writer asks it all again (#17838).
- Undo bins it as the product kind deletes.

## What does the job call?
- `propose_record` {type `record_new` | `product_new`, form, answers, fields, reason, rule}, offered while either may be created.
- The whole is checked first on a copy of the conversation (`ws_assist_rn_refusal()`), each field's permission too (`ws_assist_rn_outside_field()`): refused, nothing is kept half made. Then each field goes as `propose_change` (gate, limit, log). One new product per turn (`ws_ai_propose_change()` keys a create by `type:create:new`); several new records with `another`, and their files after the text: `job-post-with-cover.md`.

## What does the drawer show?
- `ws_assist_rn_diff()`, called from `ws_assist_diff()` after the new form's: the first value as title, "New record · <collection> · not made yet" ("New product · not on sale · …" or "on sale", then "made, not published"), pill "New"; "The record to make" / "The product to make" as Field, Value; "Why:", the drawer's `notes`, "Publishing:", where it looked, the rule; foot "Approve and make", "Dismiss", once applied the `open` link. No "Edit" yet.
- Labels: `ws_change_answer_label()`, files too.
- Undone, the meta line says "Undone" and the foot has no link: the record is deleted (#14514).
