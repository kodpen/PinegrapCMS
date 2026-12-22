---
name: screen-read-indexes
description: Step 11.0.342: idx_conversation_direction and idx_box_blocked on ws_mail_items, idx_user_folder on aclfolder; what each serves, the figures before and after, the write cost, the step's time
---

## Which indexes does the step add, and what reads them?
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

## Why is idx_user_folder not UNIQUE?
- Two rows for one person and folder may exist, and some readers take the first (`ws_viewer_folder_rights()`, `db_item()` in `authentication.php`). On InnoDB the index gives equal keys in the order they were written, so the first row stayed the same one; checked with a doubled row.

Tests: `tests/screen_read_indexes_test.php`.

Related: docs/memory/workspace/mail-screen-load-cost.md, docs/memory/workspace/notes-screen-query-count.md, docs/memory/release/migration-long-steps.md
