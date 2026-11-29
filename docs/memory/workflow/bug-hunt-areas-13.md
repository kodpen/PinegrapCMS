---
name: bug-hunt-areas-13
description: Bug-hunt areas of 2026-11-29, second part (k1, request 3716): nineteen code areas of the Workspace, mail, the store and the site no hunt had read, and four screens
---

## Where is the first part?
- `bug-hunt-areas-12.md`: why the list, how the areas were chosen, what is left alone. All of it holds here.
- Order: the free screens of `bug-hunt-areas-11.md`, then `bug-hunt-areas-12.md`, then these; inside it the coordinator picks what no open PR holds.

## Which Workspace areas? (files in `includes/workspace/`)
- `message-reactions-polls`: `interact.php`: an emoji, a checklist's ticks, a poll's votes and the result written into the message.
- `discussions`: `threads.php`, what PL2b (#12433) left in it.
- `scheduled-actions`: `scheduled.php`, `scheduled_draft.php`: when one runs, the rules that must hold, one started by another.
- `flow-loops-templates`: `flow_loops.php`, `flow_templates.php`, `flow_templates_saved.php`, `flow_anchors.php`.
- `task-delegation`: `delegation.php`: a task handed to an assistant, what it may read and what it reports.
- `conversation-sums`: `calc.php`.
- `channel-customer`: `customer.php`, `assets/js/workspace_conversation_timeline.js`: the customer a channel is about, of its three kinds.
- `calendar-sync`: `calendar_sync.php`, `includes/connect/purposes/calendar_sync.php`: tasks written to a person's Google or Outlook calendar.
- `working-calendar`, once #12471 has landed: `workdays.php`: the working week, days off, the next working day.
- `server-drawn-canvas`: `includes/fn/image_draw.php`, `canvas_draw.php`: an agent's canvas drawn by the server.

## Which areas of the store and the site? (modules in `includes/fn/`)
- `incoming-mail-parse`: `mail_parse.php`, `imap_client.php`: a raw message from outside: headers, charsets, attachments, a server's answers.
- `site-chat`: `chat.php` and `chat_site.src.js` at the root, `assets/js/chat_backend.src.js`, `chat_requests.php`: a visitor's text, "Make a request".
- `sms`: `sms.php` and the drivers in `includes/sms/`.
- `product-feeds`: `product_feeds.php`: the OpenAI and Google Merchant files: prices, variants, escaping, a big catalog.
- `picker`: `picker.php` here, the door `picker.php` at the root, `assets/js/pg_picker.js`: who may list and choose what.
- `signature-fields`: `signature.php`: a signature captured, bound to its document, sealed and read back.
- `carrier-api`: `carrier_api.php`: the tokens and requests of UPS, FedEx and USPS.
- `stock-planning`: `includes/erp/stock_plan.php`: the daily stock record and what planning reads from it.
- `visitors-table-retention`: `visitor_retention.php`: which rows it removes and which never; it deletes, so its bounds are read first.

## Which screens? (hunted as `bug-hunt-areas-11.md` says)
- `screen-file-manager`: the File Manager's list in `view_folders.php`: the tree's drawer, the bin, "Filters", the longest name, the phone. Not the file window: `screen-document-head-files` has it.
- `screen-my-library`: the designer's My library: its group in Blocks, the save window, "Manage library". Drawing: `designer/designer-my-library-drawing.md`.
- `screen-settings-general-email`: the Site Settings panes of `includes/settings/general.php`, `contact.php`, `email.php`, `mail_sending.php`, `mailboxes.php`.
- `screen-settings-features-security`: the panes of `features.php`, `privacy.php`, `security.php`, `firewall.php`, `api.php`, `search.php`, `appearance.php`, `bookings.php`.

Related: docs/memory/workflow/bug-hunt-areas-12.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workflow/bug-hunt-areas-10.md, docs/memory/workflow/screen-step-opens-screen.md
