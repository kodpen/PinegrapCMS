---
name: mail-blocks-own-domain
description: Blocks on the site's own addresses: a mailbox's address refused; a domain holding team addresses (gmail.com too) confirmed with the count; API 409 team_addresses and force
---

## What is decided?
- Architect (2026-12-19, agent channel note 39): a block on one of the site's mailboxes' own address stays refused ("A mailbox of this site cannot be blocked."). A domain block ("Everyone at <domain>") that covers the site's own domain or a mailbox's domain is not refused: it is stored after a confirmation that counts the team addresses it stops. No list of shared provider domains: gmail.com is blocked like any domain (a shop@gmail.com box only makes it ask).

## What are team addresses?
- Team addresses are what the code knows as the team's own: the site's mailbox addresses (`ws_mail_box_addresses()`) and the team's account e-mails, `user.user_email` under `ws_team_condition()` (`ws_mail_team_addresses()`), the address the ingest recognises a colleague's mail by. The site's own domain is covered through them: a domain with no mailbox or team address at it asks nothing.

## How is it checked?
- `ws_mail_block_team_held()` (pure) gives the held addresses at the domain or under it, each once, sorted; `ws_mail_block_decide()` answers status 409 with `confirm` (`ws_mail_block_team_question()`: "Block everyone at <domain>?", "Everyone at <domain> includes N team address(es): …", first five named, singular for 1, button "Block everyone") until the input carries `force`.

## Where is it asked?
- Block sender: the action `ws_mail_block` answers `confirm` instead of an error; workspace_mail.js asks in `pgConfirm` (look A, warning) and posts again with `force`. API: 409 `team_addresses` until `force=true` (`mail-api-later-blocks-signature.md`). The Mailboxes card's list only allows again; it adds no block.
- A colleague's own address (not a mailbox) is blocked without asking, as before.

## Why?
- #16720 refused every domain a mailbox is at, so a box on a shared provider (shop@gmail.com) made "Everyone at gmail.com" impossible. The architect chose a confirmation that counts what it stops over a list of provider domains.

## Tests?
- `tests/workspace_mail_blocks_test.php`: `test_workspace_mail_blocks_input_and_decide` (own address refused; own domain and gmail.com ask with the count, singular for 1; another domain passes), `test_workspace_mail_blocks_team_domain_confirm_wiring`.
