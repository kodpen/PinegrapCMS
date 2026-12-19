---
name: mail-blocks
description: A mailbox's block list (IB4, IB4b): Block sender under a mail, who may block where, what a blocked mail keeps, the list with Allow again on the Mailboxes card, the 30-day sweep, the schema step
---

## What is blocked?
- An address, or a whole domain with its subdomains (`ws_mail_block_domains()`: a.mail.x.com, mail.x.com, x.com), for one box or, with `box_id` 0, for every box. Values are lower case, a dot at either end of the domain dropped (`ws_mail_block_value()`). A site mailbox's own address is refused; a domain holding team addresses is confirmed first (below). Phone numbers (WhatsApp, SMS boxes) stay out: no offer, and `ws_mail_block_decide()` refuses a phone box.
- Owner (2026-11-14, `workflow/decisions-made-workspace-27.md`): the list belongs to a box or to every box, not to a person, because a box is shared.

## What does a block on the site's own addresses do? (#PRNUM)
- Architect (2026-12-19, agent channel note 39): a block on one of the site's mailboxes' own address stays refused ("A mailbox of this site cannot be blocked."). A domain block ("Everyone at <domain>") that covers the site's own domain or a mailbox's domain is not refused: it is stored after a confirmation that counts the team addresses it stops. No list of shared provider domains: gmail.com is blocked like any domain (a shop@gmail.com box only makes it ask).
- Team addresses are what the code knows as the team's own: the site's mailbox addresses (`ws_mail_box_addresses()`) and the team's account e-mails, `user.user_email` under `ws_team_condition()` (`ws_mail_team_addresses()`), the address the ingest recognises a colleague's mail by. The site's own domain is covered through them: a domain with no mailbox or team address at it asks nothing.
- `ws_mail_block_team_held()` (pure) gives the held addresses at the domain or under it, each once, sorted; `ws_mail_block_decide()` answers status 409 with `confirm` (`ws_mail_block_team_question()`: "Block everyone at <domain>?", "Everyone at <domain> includes N team address(es): …", first five named, singular for 1, button "Block everyone") until the input carries `force`.
- Block sender: the action `ws_mail_block` answers `confirm` instead of an error; workspace_mail.js asks in `pgConfirm` (look A, warning) and posts again with `force`. API: 409 `team_addresses` until `force=true` (`mail-api-later-blocks-signature.md`). The Mailboxes card's list only allows again; it adds no block.
- A colleague's own address (not a mailbox) is blocked without asking, as before.

## What happens to a blocked sender's mail?
- `ws_mail_ingest()` asks `ws_mail_block_find()` after the loop gate and before the hourly hold and the conversation: a match goes to `ws_mail_block_store()`, status `blocked`. The item keeps its head (sender, To, Cc, subject, times) with `blocked_at`, `conversation_id` 0, no text, files or HTML, and its `.eml`. No card, notice, flow, customer line or automatic answer; `ws_mail_fetch_outcome()` takes it as done.
- The hourly hold counts only `blocked_at = 0` items, so a sender let in again is not held by their blocked mail; Move to the inbox (`past_block`) is never held.
- An `.eml` brought in by hand from a blocked sender is told so.

## Who may block, and where?
- "Block sender" under an incoming mail of the E-mails reading pane (`ws_mail_block_pane()`, `ws_mail_block_item_html()`, beside Forward): a form opened in place with two segmented choices (the address or "Everyone at <domain>"; This mailbox or Every mailbox). Action `ws_mail_block` (`ws_mail_block_add()`).
- This mailbox: a team member who may answer in the conversation's place (`ws_mail_can_answer()`); Every mailbox: the Workspace settings right too. No guest; no delivery failure.
- API: `mail-api-later-blocks-signature.md`.
- Each block and each Allow again writes a Site Log line (`ws_mail_block_log_line()`).

## Where is the list?
- The Mailboxes card (Site Settings › Mailboxes) lists "Blocked senders" under the boxes (`ws_mail_blocks_html()`), newest first, at most 500. Allow again is a submit button `ws_mail_allow` (value the block id) of the pane's form, handled by `mailboxes.save.php` through `ws_mail_block_allow()`; the card is behind the settings right.

## How long is a blocked mail kept?
- `ws_mail_block_sweep()` in `workspace_recurring_job.php`, before `ws_mail_eml_sweep()`, deletes items with `blocked_at > 0` older than `WS_MAIL_BLOCK_DAYS` (30), row and `.eml` together, 500 a run; a row whose `.eml` will not go waits. The `.eml` sweep skips blocked items.

## What do the Blocked view and Move to the inbox do? (IB4b, #9531)
- "Blocked e-mail" is a view of the E-mails screen (`view=blocked`): the blocked mails of the boxes the person may answer in (`ws_mail_blocked_box_ids()`), newest first, at most 200 (`ws_mail_blocked_html()`); no button when the `.eml` is gone, no status, holder or kind filter.
- "Move to the inbox" (architect 2026-11-14, channel 3307; action `ws_mail_unblock`, `ws_mail_unblock()`): deletes the kept row, then takes its `.eml` through `ws_mail_ingest($raw, $box, array('past_block' => true))`, so it becomes a conversation; the screen opens it. The sender stays on the list. If the ingest keeps nothing the row is put back; a missing `.eml` refuses. A Site Log line; refused on a demonstration site.

## Which schema?
- Step `upgrade_2026_11_0_ws_mail_blocks()` (11.0.202): table `ws_mail_blocks` (id, box_id, kind address|domain, value VARCHAR(255), created_by, created_at, UNIQUE (box_id, kind, value(191))), `ws_mail_items.blocked_at` INT UNSIGNED. Owner-approved (channel 25, 2955). Readiness: `ws_mail_blocks_ready()`.

## Tests?
- `tests/workspace_mail_blocks_test.php`: the step run twice, value, domains, match, decide (own address refused, own domain and gmail.com with a shop@gmail.com box confirmed with the count, another domain passes), log lines, form, list, wiring.
