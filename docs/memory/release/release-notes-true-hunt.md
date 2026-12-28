---
name: release-notes-true-hunt
description: Bug hunt of what the 2026.11.0 release notes promise, tried on a site updated from 2026.4.10 (#22907): the kinds of untrue line, what works as said, how to try it again, what was not tried
---

## What did this hunt ask?
- Does every line of the open version in `pinegrap/changelog.txt` hold today: the name on the screen, the place, the limit, and what it needs first? It follows #22840, which tried the lines' words in the panel's search on a new site.

## What was wrong in the lines?
- No PR edits the file, so the list of old and new sentences stands in the body of #22907 under "Release notes to correct"; the merging session writes them.
- Renamed after the line was written: workflow tables are Data tables, the visual page editor is the Page Design Studio, the Design Canvas or Workspace canvas is the Artifact Canvas, the Assistant is a column and no drawer.
- Moved: the cloud picker is in the File Manager's Upload window, the Workspace's E-mails screen is Communication › Incoming e-mail.
- Overtaken by a later line of the same version: flows "run by hand", the .eml file "until a mailbox is read", the importers' list.
- Silent about a switch: legal documents, product feeds, returns, page cache, automatic receipts and the AI rules of robots.txt are off until switched on. The wishlist heart, back-in-stock notices and product questions are drawn by Page Design Studio widgets alone; a classic product page has none.

## Which fault of the product was found?
- "Track Your Shipment" says that nothing was shipped for an order marked shipped without a tracking number: issue #22925. No other promise failed.

## What was tried and works as said?
- The update itself, and 161 menu screens opened after it with no server error, script error or PHP warning.
- Shop: legal documents, feeds, verified review, Mark as shipped, returns, tax report, base currency question, wishlist, back-in-stock request; the /price, /stock and /product commands in a channel up to their confirmation.
- Site: maintenance mode and `health.php`, page cache, AI rules and `llms.txt`, short links and the 404 log, personal data export, accessibility report, Content review, the Online Store design beside a classic site, code panel and History of the Page Design Studio.
- Workspace: channel export, a note, the Data tables' import window, Quick setup of flows; the File Manager's New Spreadsheet and New Image; German as the panel language.

## How is it tried again?
- Install the last released tag with its starter content, then point a checkout of `development` at its database and open the panel: the update runs there.
- Set `config.hostname` to the new address when the port changes: the page cache answers only for the site's own host, and looks broken otherwise.
- Tick `page.sitemap` for a few pages before reading `llms.txt`: it lists only those. A headless browser's own user agent counts as a crawler, so visits and the 404 log stay empty; send an ordinary one.

## What was not tried?
- Whatever needs an outside account: card payments, carriers, marketplaces, Google, Xero, Paraşüt, SMS, Pinegrap AI and Claude. Calls (two people), passkeys, double opt-in, rolling files back, and saving a base currency move.

Related: docs/memory/release/upgrade-changelog-rules.md, docs/memory/workflow/bug-hunt.md
