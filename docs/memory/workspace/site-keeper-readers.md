---
name: site-keeper-readers
description: Which report addresses get the Site keeper's mails (site_keeper_readers.php): an open account's that may see its screen, an outsider's, a gone account's after a yes
---

## Who gets a mail?
- Architect (2026-12-28): an address that belongs to an account of the site, or did when it was entered, gets the mails only while that account is there, is open and may see the keeper's screen (an administrator). An address of nobody stays allowed.
- It is asked at each sending by `ws_keeper_report_to()`, through which every mail to the report addresses goes (at once, the summary, the test mail) and the list for the licence service. A new mail sends with `ws_keeper_report_send()` and never reads the addresses from the row itself.
- A shop customer's account counts as an account: an outside accountant who has one gets nothing under that address.

## Where is it kept whose an address was?
- In the keeper's `report`, `whose`: address => account, 0 for nobody's (`ws_keeper_readers_whose()`, written with the permission). An address that stays keeps what is known of it, so a permission given again is no yes; one taken out and typed again is looked up anew.
- An address with nothing known of it and no account now gets nothing until an administrator says yes (`ws_keeper_reader_yes()`, "Send there all the same"), which makes it one outside the site.

## What does the screen say?
- The "Report" card lists each address: "Outside the site", or that it gets no mail and why (`ws_keeper_readers_html()`). With none left, the card and System Status say so.

Tests: `tests/site_keeper_readers_test.php`.
Related: docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-row.md
