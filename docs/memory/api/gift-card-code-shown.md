---
name: gift-card-code-shown
description: What GET /gift-cards, the single card and a change answer as code and code_display: whole for a gift card, the last four digits for a store credit card; how a search by code finds each
---

## What do the gift card routes answer as the code?
- A gift card (`gift_cards.user_id` 0): `code` and `code_display` whole, as before.
- A store credit card (`user_id` > 0, `api_gift_card_is_store_credit()`): `code` is `************3456` (`pg_credit_audit_label()`) and `code_display` `****-****-****-3456` (`pg_gift_card_log_code()`). Only its own customer can spend it (`commerce/store-credit-model.md`).
- One presenter, `api_gift_card_present()`: the list, the single card, the answers of POST and the MCP tools. There is no export of gift cards over the API.
- Architect (2027-01-01): the last four digits alone for a card bound to a customer. PR #24164.

## Does a search by code find it?
- `q` of `GET /gift-cards` (`api_gift_card_code_search_sql()`): a gift card by any part of its code; a store credit card by its whole code, with or without dashes, or by its last four digits. The answer shows the last four either way.

## And a card whose binding was cleared?
- `user_id` goes to 0 only once its balance is 0 (an erasure, a deleted account), so it is answered as a spent gift card.

## What does the assistant read?
- The last four characters of every card, bound or not (`ws_ai_store_read_line()`, `ws_ai_reads_answer()`).

Tests: `tests/api_gift_card_code_shown_test.php`. Related: docs/memory/api/api-customer-credit.md
