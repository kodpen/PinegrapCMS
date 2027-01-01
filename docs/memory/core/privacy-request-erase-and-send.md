---
name: privacy-request-erase-and-send
description: The order of "Erase and send" on an erasure request: erase, one mail when whole, then the request's own row; "Send again", "Finish without the answer", who reads the kept address
module: privacy_requests, privacy_erase_state
---

## What is the rule?
- An erasure that a section stops can be finished, also from a privacy request, and the person is told only of what was done.

## In which order does it run?
- `pg_privacy_request_send()` (`includes/fn/privacy_requests.php`): the text is kept in `privacy_requests.answer`; every section but the requests is erased; the mail goes, once; the requests lose their name and address (mark 4); the person's other erasure requests close, this one last; the state is removed.
- A mail the server refuses is in the site log without the address and the text (`'unnamed'` of `email()`). The mail is sent from `pg_privacy_erase_goes()` (`includes/fn/privacy_erase_state.php`), only when nothing before mark 4 is left. Once it has gone (`mailed`) the kept text has "Deleted customer" for the names and addresses, and no later press sends again.
- While anything is missing the request is open, with its due day and its reminders.

## What does its Answer tab offer?
- A section left: "Finish the erasure"; the sections are named.
- It goes on with the ticks the erasure began with (`choice` of its state); its screen draws none, so the press is not compared with them. Before #24166 the first press was refused ("The people ticked have changed") whenever something had been ticked.
- Only the answer left (`pg_privacy_erase_answer_left()`): "Send again" and "Finish without the answer", for a person who cannot be reached. The second sends nothing, empties the address, closes the request without an answer and puts `answer: not_sent` in the erase audit line.
- The server ended while the mail was on its way (`sending`): the tab says it may have gone, and staff choose between the two.
- Refuse is not offered once the erasure has begun (`begun`).
- The list's pill: "Erasure not finished" with the sections, or "Answer not sent".

## Who reads the address meanwhile?
- Only the mail. `pg_privacy_erase_held_requests()` names the requests kept for their answer alone (theirs and those answered together), once contact and account are erased. The list, the drawer and the API show such a row through `pg_privacy_request_held()`, without name, address and message; the export (`pg_privacy_export_requests_sql()`) and the people of an address (`pg_privacy_address_names()`) leave it out. A new reader of `privacy_requests` does the same.
- The API gives `answer` for a closed request only: an open one holds a draft.

## What does Gather list?
- What the dry run lists, "Addresses that open their papers without signing in" with it.

## Tests?
- `tests/privacy_erase_unfinished_test.php` (ended before, during and after the mail; without the answer; the held request), `tests/privacy_request_answer_test.php`.

Related: docs/memory/core/privacy-erasure-can-be-finished.md, docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-erasure-requests-answered-together.md, docs/memory/core/privacy-request-answer.md
