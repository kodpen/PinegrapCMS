---
name: screen-read-indexes
description: Indexes added for screen reads: step 11.0.342 (ws_mail_items, aclfolder) and 11.0.344 (idx_parent_invoice on erp_invoices): what each serves, figures before and after, write cost
---

## Which indexes does step 11.0.342 add, and what reads them?
- `upgrade_2026_11_0_screen_read_indexes()` (11.0.342, PR #17745), `install_add_index()` alone; a missing table is skipped. No column or row changes. Decision: `workflow/decisions-made-schema-79.md`.
- `ws_mail_items` `idx_conversation_direction` (`conversation_id`, `direction`, `id`): `ws_mail_unread_count()`, the menu's unread e-mail count on every panel page of a mail reader. `idx_conversation` (`conversation_id`, `id`) stays: a conversation's mails in order still use it.
- `ws_mail_items` `idx_box_blocked` (`box_id`, `blocked_at`): `ws_mail_blocked_items()`, the Blocked e-mail view.
- `aclfolder` `idx_user_folder` (`aclfolder_user`, `aclfolder_folder`): every read of a person's folder rights. It serves no read by folder alone (`WHERE aclfolder_folder = …`), which still walks the table.

## What was measured?
- MariaDB 10.11 sandbox, 80,150 mails in 20,000 conversations, 150 blocked; medians; the answers were the same before and after.

| Read | Before | After |
|---|---|---|
| Unread count | 1,189 ms | 51 ms |
| Blocked e-mail view | 1,305 ms | 0.5 ms |
| A person's folder rights, 200 rows in `aclfolder` | 0.08 ms | 0.07 ms |
| The same, 20,000 rows | 2.5 ms | 0.06 ms |

- With few rows in `aclfolder` nothing is gained; the gain grows with the accounts. A walk up the folder tree sends one such read a level.
- Writes: a mail 0.136 to 0.151 ms (rounds 0.124-0.145 and 0.143-0.159); a person's rights saved again (delete, 20 inserts) 1.0 ms as before at 200 rows, 4.7 to 1.1 ms at 20,000, since the delete finds its rows.
- The step on 400,150 mails (731 MB): about 5 s, two builds of 2.2 s each; the second run adds nothing.

## Which index finds an ERP invoice's returns?
- `erp_invoices` `idx_parent_invoice` (`parent_invoice_id`, `doc_type`, `status`, `grand_total`), step 11.0.344 `upgrade_2026_11_0_erp_returns_index()` (#17942). Decision: Owner (2026-12-22): this one index is added.
- The four columns answer the sum of the returns from the index alone. Against `parent_invoice_id` alone the grouped read of all returns took half the time (1.63 to 0.82 ms), at 1.5 MB instead of 0.3 MB.
- 18,400 documents, 400 of them returns: one invoice's returns 8.2 to 0.4 ms; the Invoices list (500 rows) 3,794 to about 150 ms, 437 to 43 queries. The list reads its rows' returns once, through `erp_invoices_returned_totals()`; a new list does the same and gives the figure to `erp_invoice_open_amount()`.
- Writing an invoice costs the same (0.39 and 0.40 ms). The build: 0.1 s, and 0.75 s on 184,000 documents.

## Why is idx_user_folder not UNIQUE?
- Two rows for one person and folder may exist, and some readers take the first (`ws_viewer_folder_rights()`, `db_item()` in `authentication.php`). On InnoDB the index gives equal keys in the order they were written, so the first row stayed the same one; checked with a doubled row.

Tests: `tests/screen_read_indexes_test.php`, `tests/erp_returns_index_test.php`.

Related: docs/memory/workspace/mail-screen-load-cost.md, docs/memory/workspace/notes-screen-query-count.md, docs/memory/release/migration-long-steps.md
