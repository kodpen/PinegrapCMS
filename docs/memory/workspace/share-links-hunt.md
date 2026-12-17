---
name: share-links-hunt
description: Bug hunt of agent channel item share links (2026-12-17): links left open after the agent switch went off, a checklist title's tags in its Markdown; what read clean, what was left
---

## Which area was hunted?
- Share links of an agent channel's items (SL1-SL6): `includes/workspace/share_links.php`, `share_links_text.php`, `api_share_links.php`, `workspace_share.php`, the actions `ws_share_link_make` / `ws_share_link_revoke` in `actions.php`, the share functions of `workspace.js`. The board's link was hunted before (`board-share-link-hunt.md`) and was skipped.

## What did the hunt fix?
- A channel whose agent switch was turned off (`/agent-channel off`) kept its item links open, while its Sharing (`ws_channel_share_links()`) and the item marks (`ws_share_links_map()`) list nothing outside an agent channel: nobody could see or stop them in the panel. Now `ws_share_link_channel_closed()` reads such a channel, or a discussion of one, as closed; the link opens again when the switch is turned back on, as an archived channel's does.
- A shared checklist's `&raw=1` Markdown wrote its "::: Title" line as written, so a tag there came out as its raw token with the record's number; `ws_share_link_list_markdown()` now passes the title through the same plain-names reading as its items.

## What was read clean?
- The token: 32 random bytes, only its SHA-256 kept and looked up in SQL; shape checked first; an unknown token is a firewall offence and the script is on the sensitive allowance.
- The state order (revoked, expired, closed) and every closing cause; revoke by maker or a manager, an application only its own, the API's channel limits on make, list and revoke; dry runs stop before the write.
- The pages: tags through `ws_guest_refs()` (no record link, no form card fields), a note page with no ticks, a file withheld or gone answers the one 404, HTML and SVG download.
- A channel's note is shared in a channel once (`ws_note_share_channel()` refuses a second), so one note never has two cards there; a channel's note takes no person's lock.

## What was left?
- A shared checklist's page shows who ticked an item and when (`.ws-check-who`), and a followed item's task title; the board link hides names unless asked (`decisions-made-workspace-62.md`). Whether a checklist link should too is the owner's call; not changed.
- The one-open-link check of a file matches the file id in any message; forwarding gives a new file, so it was not chased.
