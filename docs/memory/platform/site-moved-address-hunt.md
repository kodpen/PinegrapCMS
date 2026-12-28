---
name: site-moved-address-hunt
description: What follows a site to a new Hostname (or a backup restored on another address), what the save and the restore say still holds the old one, and what is left as it is.
module: site_address_move
---

## What happens when the Hostname changes?

- Two ways: Settings, General, "Site address", Hostname (`includes/settings/general.save.php`), and a backup restored under another address (`install/index.php` writes the request's host into `config.hostname`).
- Both use `includes/fn/site_address_move.php`, loaded on demand: `pg_address_move_moved()` says whether the address changed, http to https alone does not count.
- Almost every address is built from `HOSTNAME_SETTING` when it is needed, so it follows by itself.

## Which stored addresses are rewritten?

- The bodies of e-mail campaigns not yet `complete` (`pg_address_move_campaigns()`): the software wrote base address, pictures, "view" and unsubscribe links into them when the campaign was made.
- Symptom before: a campaign scheduled before the move went out with links and pictures of the old address.
- A completed campaign keeps its body: it is the record of what was mailed.
- Pictures and files in Workspace notes and their versions (`pg_address_move_notes()`): the software stores their full address. Only a link that names a file of this site; a typed link stays.
- E-mails and text messages waiting in `mail_outbox` and `sms_outbox` (`pg_address_move_queued()`); after a save, not after a restore.
- Product feed files: `pg_address_move_feeds_due()` makes the daily job due at once.

## What does the screen say after the save?

- `pg_address_move_lines()`: one line per kind, only when something is there. The restore's result screen prints the same lines.
- Places Find & Replace changes (Page Regions, Submitted Forms with the blog posts, Products …) and places opened one by one (Pages, Visual Designs, Menu Items, Short Links …), each with its count. `pg_address_move_places()` uses Find & Replace's own conditions; the Recycle Bin is left out.
- `pg_address_move_places()` is the list; a new text column people write gets its row there.
- Passkeys (bound to the domain by the browser), push subscriptions, applications of the site API, calendar subscriptions, product feeds, flows started by a web address, Fediverse followers, a Search Console property of the old host, services that call the site (webhook and callback addresses) and CAPTCHA keys, which their service binds to a domain.
- After a save only: the old name still opens the pages while the redirect is off (`pg_address_move_answers_line()`), and the new name leads to no server, by DNS (`pg_address_move_unknown_line()`).

## What is said when the site comes back to its own address?

- `config_text` `site_address_before` keeps the host the last move left and when. Back there, only passkeys, subscribers and services made since are counted (`pg_address_move_home_since()`).
- Symptom before: restored under a passing address, then given its own again, the save said that every passkey was lost.

## Why are links typed by people not rewritten?

- An absolute link may be meant: another site, a subdomain, the old address kept on purpose. The screen names and counts them; people change them.
- Find & Replace changes a design tree's words, not its link addresses, so designs are in the "open each" line.

## Why does the settings window print each message on its own line?

- `words()` in `pgSettingsModal` (`backend.src.js`) joined notices and warnings with a space: seven warnings were one paragraph. It joins with a line break and `alertBox()` gives each line its own block.

## What follows the address without any work?

- Page and sitemap cache keys, robots.txt, canonical, share tags, structured data, webhook and callback address builders, push message links (stored as paths).
- Not the file store and the calendars in people's own accounts: they wait for an answer (`test-copy-of-live-site-hunt.md`).

## What still carries the old address?

- A booking's calendar `UID` ends in the Hostname the booking was made under, on purpose, so a change sent after the move matches the entry sent before it (`commerce/booking-calendar-uid.md`).
- A cloud backup with no folder name uses the host as its folder (`includes/fn/backup_cloud.php`): after the move a new folder starts, and the old one is neither read nor pruned.
