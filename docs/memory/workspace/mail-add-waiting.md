---
name: mail-add-waiting
description: After Add a mailbox's Test connection: the answer, Details opened again on the page and in the settings dialog, the "waiting for its last step" row with Continue and Discard (#12696)
---

## What does Test connection answer?
- "Connection tested: the inbox is read. The mailbox is not saved yet: finish the last step." and no "Site Settings saved." line: the box is stored only by Finish (`settings-email-save-parts.md` in `ui/`). Before #12696 the general line made people leave with nothing in the list and no Site Log line.

## How does the sheet come back?
- The pending result opens the sheet on Details once by itself (`reopen` in the pending `mailboxes.php` hands `ws_mail_add_sheet()`); later only the waiting row's Continue opens it there (`pgWsMailAdd.resume()`, which now keeps `data-ws-mail-add-pending`). Add a mailbox opened by hand hides the result line (`data-ws-mail-add-result`); Continue shows it again (before #13655 it was removed).
- In the settings dialog two faults hid it (fixed in #12696): the guard against password managers put back the fields resume filled (no gesture), so Details came up empty; resume now calls `pgSettingsAdopt()` (`backend.src.js`), which keeps them and marks the pane changed. And the first field was focused while the drawer still slid in, which scrolled the dialog sideways; `focus({preventScroll: true})`.

## What does the list show while a box waits?
- While `ws_mail_add_pending()` holds a passed test or sign-in (30 minutes), the Mailboxes list starts with `ws_mail_add_waiting_row()`: "A mailbox is waiting for its last step", the tested address, "Tested on <host>. Finish stores it.", pill "Not saved yet", Continue and Discard.
- Discard (`ws_mail_add_discard`, a Mailboxes action) drops the pending state and says "The mailbox that waited for its last step was discarded."; Finish clears it too. A refused sign-in gets no row.

## What was seen?
- Sandbox with OPcache on and a local TLS IMAP stub (the outbound check refuses loopback, opened for the run only): page and dialog, 1440 and 390 px: test, Details filled, close, row, Continue, Discard.

Tests: `tests/workspace_mail_add_test.php`.

Related: docs/memory/workspace/mail-add-sheet.md, docs/memory/ui/settings-email-save-parts.md
