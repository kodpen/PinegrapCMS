---
name: legacy-converted-outside-flow
description: What a page converted from a classic page type answers outside its flow (shipping steps, set password, e-mail preferences) and a converted record, event or product page with no item
module: converted_page
---

## How is a converted page told apart?
- By `page.page_type`: the conversion, in a run or by hand, leaves the page its classic type; a page built in the designer is `standard`. `pg_converted_page($kind, $mode)` (`includes/fn/converted_page.php`) gives the drawn page when its type is the one the widget stands for, else null. Nothing is stored for it.
- The widget's kind must match the page's type: an event widget placed on a converted record page keeps its own answer.
- Null, so the widget is drawn whole, for the home page, edit mode, the designer's Preview, the SEO pass, the search index, an e-mail and an error screen.

## What does it answer outside its flow?
- As the classic page (#24356); before, the widget's own block with 200.
- Shipping address, shipping method with no `ship_to_id`: the classic message in place of the widget.
- Set password with a missing, unknown or old token: the error page. Somebody who may edit the page sees the form without a token.
- E-mail preferences signed out: `registration_entrance.php` with `send_to`; a link that is not good: the error page; a good link whose person has another address by now: the unsubscribe card.
- Record page with no record: the error page with 404; somebody who may edit the page sees it with 200. Event page with no event: the error page with 404 (classic sent 200; architect 2026-12-25 chose 404).
- Record page whose address names a record it does not show (#24381): the error page; 404 for one not there or not Complete, 200 with classic's refusal where the page's setting keeps it from this person. Somebody who may edit the page sees the widget's own text with 404.
- Event page whose address names an event it does not show (#24381): the error page with classic's words (not found, not published, not in this page's calendars) and classic's 200. Only the address with no event at all answers 404.
- On a page with a Comments Block the classic region's code runs for the comments and ends in the same error page by itself; the widgets answer before it, so both kinds of page say the same.
- Product page with no product: the classic sentence and its link in place of the product, 404 and `noindex`.
- `from=control_panel` draws the shipping steps, event and product pages, as on the classic pages.

## What does a page built in the designer answer?
- Unchanged: each of the four widgets already has its own block for this state, with its words and a way on, and no form is drawn (the starter layouts bind `no_recipient`, `token_invalid`, `is_signed_out`). Item pages: `visitors/item-view-bare-noindex.md`.

## Does the 404 fill the 404 log?
- No: a live page's own address is not logged (`pg_not_found_log_decide()`), tried on both starting sites.

## What still differs from classic?
- The review form classic draws under the product page's message.

Tests: `tests/converted_page_outside_flow_test.php`.

Related: docs/memory/visitors/item-view-bare-noindex.md, docs/memory/designer/legacy-types-step.md, docs/memory/designer/legacy-converted-account-look.md
