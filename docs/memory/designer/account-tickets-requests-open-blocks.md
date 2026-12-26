---
name: account-tickets-requests-open-blocks
description: My Account tickets and support requests opened into elements: account.tickets, the new list account.requests, separators as their own element so the canvas keeps its spaces
module: widgets_account, widgets_event_tickets, widgets_support_requests, widgets_lists_order
---

## What was opened?
- My Account's sections `tickets` and `requests` (#17979), on the model of [[account-order-open-blocks]] and [[account-subscription-credit-open-blocks]]: "Convert to design elements" on the section's panel puts a list in its place. Before, a designer could not select or style a row, a title or a badge.
- Trees: `pg_acct_part()` (`includes/fn/widgets_account.php`) and its twin `_sdAccountPart()`, compared by a test. Each row is a link with a title, a line of details and one badge per tone.
- A saved page keeps its section and the same output; nothing converts by itself. Neither list is in a starter; the templates that sell tickets place the `tickets` section ([[design-template-all-templates-rules]]).

## Where do the rows come from?
- Tickets: the list `account.tickets`, which existed already.
- Requests: the list `account.requests` ("Requests of the member"), new. `pg_sw_list_account_request_rows()` (`includes/fn/widgets_support_requests.php`) makes the rows from the ones the section draws.
- `pg_support_request_account()` reads the rows and hands them to `pg_support_request_account_shown()`, a store for one page view; `pg_sw_list_account_rows()` takes them from there. So one query serves the section and the list.

## Why is the " · " its own element?
- The canvas decides whether to keep a space between two elements from the emitted code (`_sdCanvasRunGaps()`), where a bound value is still empty. A sentence `· {var:1}` then ends in a space, and the space after it is lost: the canvas showed `18.11.2026· 4 tickets` while the site was right.
- A `span` named "Separator" with the text ` · ` draws the same on both. Use it in any new line of several values.

## What does the state column read as?
- "Status". `lang('State')` is the state of an address and is "Eyalet/İl" in Turkish; a list value that is a condition uses `lang('Status')`.

## How was it checked?
- `tests/account_closed_blocks_test.php` (opened parts against the section's words, classes and links; the twins) and `tests/widget_lists_order_test.php`.
- On a sandbox: converted, a title set to capitals, published, and read as the signed-in member.
- The tickets section stays empty on a site whose ticket key was never made (`pg_event_tickets_key_make()`): a sandbox needs it before it shows a row.
