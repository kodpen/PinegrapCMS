---
name: one-bad-row-bulk-hunt
description: Bug hunt of bulk actions and note imports with one row among the good that cannot be done (PR #23490, 2026-12-29): what was mended, what read clean, what was left
---

## What does a bulk action do with a row it cannot do?
- The rest are done, the message counts what was really changed, and the row left out is named or counted with its reason. Rows deleted since the list was drawn: `pg_bulk_result_gone_sentence()` in `includes/fn/bulk_result.php`; the status is then `partial`, or `error` when nothing was done.

## What was mended? (PR #23490)
- Bulk stock change (Products list and File Manager): a product a stock location keeps no count of was counted as changed; it is named now.
- Merchant Center: one product answered with a 5xx used up the attempts of its whole batch (`merchant-center-push.md`).
- Delete to the Recycle Bin: a file picked after a page ended the run half way with an unexpected error.
- Restore: items no longer in the bin were a success of "0 restored"; its undo now holds only what came back.
- Bulk edit of files, pages and products in the File Manager: deleted rows were dropped without a word.
- Note import: a linked file too large, or refused by the store, became plain words untold; now a warning before, a line under "Not imported:" after.
- Google Keep: a note over 1 MB or broken was passed over; it is named (`workspace-notes-import-keep.md`).
- OneNote: pages not tried after a throttled one, and pictures that did not come, were not told (`workspace-notes-import-onenote.md`).

## What read clean?
- `page_bulk.php`, `bulk_work.php`, `order_bulk.php`, `order_payments_bulk.php`, `customer_rhythm_tell.php`, `marketplace_repricer.php`, `pg_seo_recalculate()`.
- `merchant_center_push.php`, `mp_merchant_center_listing_status()`, `delete_users.php`, `content_review_action.php`, `copy_product_pictures.php`, `export_products.php`.
- `delete_submitted_forms.php`, `delete_key_codes.php`, `import_key_codes.php`, `erp_accounts.php` with `erp_accounts_sync_contacts()`, `pg_explorer_handle_hard_delete()`.
- The reading parts of `channel_export.php`, `notes_enex.php` and `notes_notion.php`; `scheduled.php` lines 3905-5760; `page_bundles_again.php` lines 1-330; `edit_contacts.php` without its merge.
- `view_gift_cards.php` has no bulk action.

## What was seen and left (small)?
- `delete_comments.php`, `duplicate_products.php`, `mass_edit.php`: a row deleted meanwhile is not told; `mass_edit.php` sets no time limit.
- `pg_delivery_problems_save()`: a problem gone meanwhile is neither saved nor counted as skipped.
- `edit_products.php` and the File Manager, barcodes: a product that has one is skipped untold when another got one.
- `ws_scheduled_task_digest()`: people whose digest failed are not named.
- A new note whose text passes `WS_NOTE_MAX` once its file links are written keeps the names; its files lie in the folder unlinked.

## What was not read?
- `edit_orders.php`, `edit_files.php`, `erp_invoices.php`, `submitted_form_list_edit.php`, `edit_pages.php`, `view_offers.php`, the rest of `scheduled.php` and `page_bundles_again.php`. PR #23474 read orders, contacts, files and ERP invoices clean.

Related: docs/memory/platform/job-scripts-hunt.md
