---
name: privacy-erasure-requests-answered-together
description: A person's open erasure requests do not hold each other (architect, #13566): "Erase and send" on one erases once and closes the others as erased with the same answer
module: privacy
---

## What is decided?
- Architect (2026-12-05, PR #13525, issue #13566): an open erasure request does not hold another erasure request of the same person. The hold of `workflow/decisions-made-product-142.md` is narrowed to requests that are not erasure requests.

## What happens to a person's two erasure requests?
- Before #13566 (the person sent the erasure form twice): each Answer tab stopped at Gather on the other; the only way out was to refuse one, which mailed a refusal.
- Now "Erase and send" on one erases once and closes every other open, proven erasure request of the person as answered, result `erased`, with the same answer text and an `answer` audit line each. They are read before the erasure, which anonymises them (`pg_privacy_erase_sibling_erasures()`, query `pg_privacy_erase_sibling_erasures_query()`, `includes/fn/privacy.php`).
- They close only when the erasure is whole and the answer has gone; their ids wait in the erasure's state until then (`siblings`).
- The mail goes once, to the address of the request answered.

## Where is it built?
- The hold: `pg_privacy_erase_open_requests_query()` adds `kind <> 'erasure'` only when a request is let through (`core/privacy-request-holds-erasure.md`). The erase screen and the passive contacts rule let none through, so an erasure request still holds there.
- The closing: `pg_privacy_request_send()` (`includes/fn/privacy_requests.php`), after the erasure and the mail; also when the dry run found nothing (`not_found`, `empty`).

## Tests?
- `tests/privacy_erase_test.php` (`test_privacy_erase_open_requests_query`, `test_privacy_erase_sibling_erasures_query`, `test_privacy_request_send_closes_sibling_erasures`). Not run on a sandbox.

Related: docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-request-answer.md, docs/memory/workflow/decisions-made-product-142.md
