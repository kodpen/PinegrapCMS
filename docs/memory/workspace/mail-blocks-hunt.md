---
name: mail-blocks-hunt
description: Bug hunt of the mailbox block list (mail_blocks.php and its callers, #16720): what was fixed, what read clean, what was left open
---

## What did the hunt fix? (#16720)
- A trailing or leading dot in the sender's domain (a@x.com.) slipped past an address block: `ws_mail_block_value()` trimmed the dot from the domain only. It now rebuilds the address from the trimmed domain and refuses an empty label (x..com).
- A block that would hold one of the site's own mailboxes was refused, its address or a domain one is at (`ws_mail_block_holds_own()`): "Everyone at shop.test" for every mailbox stopped every colleague's mail and the boxes' mail to each other. Since #16908 only the mailbox's own address is refused; a domain holding team addresses is confirmed with their count, gmail.com included (`mail-blocks.md`).
- A block the unique key refused (two people a moment apart, or a value whose first 191 characters another block holds) was told "The sender is blocked", logged, and answered 500 over the API. `ws_mail_block_add()` now reads the existing block back, or refuses "This sender could not be blocked.".
- Move to the inbox met the hourly hold: the 21st mail of one sender brought in within an hour failed. `ws_mail_ingest()` skips the hold with `past_block`.
- `ws_mail_block_sweep()` deleted the row when the `.eml` could not be removed, leaving the mail on disk with nothing to remove it. The row now waits for the next run.

## What read clean?
- The domain walk (x.com holds a.mail.x.com, not notx.com or x.com.evil), case, a bare TLD, a display name or angle brackets (refused; the ingest passes the parsed address).
- The From only is checked, as designed; a mail with no From is refused before the gate.
- Who may block: This mailbox (`ws_mail_can_answer()`), Every mailbox (settings right), guests, phone boxes, delivery failures; the API route takes the same check. CSRF is api.php's and the settings form's token check.
- Allow again: the settings right in `ws_mail_block_allow()`; any box's block is the card's.
- Move to the inbox: row deleted first with an affected-rows check (two presses make one conversation), row put back when nothing is kept, missing `.eml` refused, demonstration site refused.
- The blocked mail keeps its head only; the hold counts `blocked_at = 0`; the `.eml` sweep skips blocked items; Site Log lines carry no mail content.

## What was left open?
- Plus-addressing and IDN/punycode spellings are separate addresses; a sender who changes spelling can change address altogether.
- The expired-file sweep reads `ORDER BY id LIMIT 500`; when 500 or more rows whose file cannot be deleted pile up, newer expired rows are never reached.
- The unique key and the read-back ignore accents (josé@x.com lands on the jose@x.com row and says "blocked"), but the PHP matcher compares exactly, so josé is not held. Only non-ASCII addresses are affected.
- A block saved before the trailing-dot fix with a trailing dot (spam@x.com.) no longer matches.
