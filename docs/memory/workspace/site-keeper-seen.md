---
name: site-keeper-seen
description: "Seen" on the Site keeper's urgent mails (site_keeper_seen.php), the next address, the administrators, "Away until"
---

## Who gets a mail sent at once?
- The first address of "Report to" that the mail server takes. Unseen after 120 minutes (15 to 2,880, a setting) it goes to the next one, in order, and at last once to every administrator not told yet (`ws_keeper_seen_look()`, every ten minutes). The summary still goes to all.
- It has an end: each address gets it once, the administrators once, then it is forgotten, seen or not. An address the mail server refuses is passed over at each step; where it takes none at all, it is tried again every quarter of an hour.
- "Away until <day>" puts a deputy, one of those addresses, first through that day.
- Kept in one row of `config_text` (`ws_site_keeper_seen`): codes and numbers, at most 30 mails, no customer's data. The row goes with what a removed keeper leaves (`site-keeper-removed.md`).
- A mail of an article it published keeps the article's number alone: title and link are read anew at each sending (`ws_keeper_matter_mail()`), as it may be taken back in between. Refused by every address, it stays for the last one.

## How is it seen?
- Coordinator (2026-12-27): nothing acts from the mail. Its link opens the panel with `keeper_seen=<mark>`; the screen calls `ws_keeper_seen_mark($viewer, $mark)`, which takes it from an administrator alone.

## Where is it set?
- On the card "Report" (`ws_keeper_seen_html()`): the minutes, "Somebody is away until" and the deputy, these two only with two addresses or more. The page opened from the link says that the mail was seen (`ws_keeper_seen_opened_html()`); only an administrator's opening counts, which the card says beside the field; signed out it asks for the sign-in first, so a mail scanner that opens links marks nothing.
- The switch "A mail when the site is silent" stands under it (`ws_keeper_beat_html()`): `site-keeper-heartbeat.md`.

Tests: `tests/site_keeper_seen_test.php`.
Related: docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-heartbeat.md
