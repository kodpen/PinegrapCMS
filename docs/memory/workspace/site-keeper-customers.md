---
name: site-keeper-customers
description: How little of a customer reaches the Site keeper (site_keeper_customers.php): records about people by a closed list, a visitor's text covered and cut, where every answer passes
---

## Where is it held?
- `ws_ai_permission_tool_run()`, which every tool call of every assistant passes: `ws_keeper_answer()` changes the answer of a keeper's job and of nobody else's.
- An application agent as the keeper reads by API routes: `api_send()` gives it the answer through `ws_keeper_outside_least()`, by the rules of `read_site` below, and the run's proofs rest on that same answer.

## What does it get of a record about a person?
- `ws_keeper_customer_kinds()` is a closed list: a field that is not named there is not given, a new one of the catalogue too. An order comes with its state, sums, lines and the buyer's note, never the staff's (docs/memory/commerce/order-staff-note.md), a contact with its number, country and consent.
- Never a name, an address, a phone or an e-mail, also not to a duty that writes to the customer: the site's template fills those.
- A new kind of record is red in `tests/site_keeper_customers_test.php` until it is said whether it is about a person.

## And of `read_site` and `read_module`?
- Every note is the team's own and left out, unless `ws_keeper_notes_told()` names it as one a visitor wrote or was told (the buyer's note of an order, a return's or a withdrawal's words).
- A name that is a person's or a company's goes by kind (`ws_keeper_names_of_people()`): a commenter's, a booking's, an account's title.
- Of a form record no answer of a field for office use only, none of a field that fills a contact, none of a field that is gone (`ws_keeper_form_values()`).
- A form record visitors read on the site is given whole, by either tool: `site-keeper-shown.md`.
- The record in hand of a list stands in the first message, not in a tool's answer: `ws_assist_start()` and an agent's hand-over cut it the same way.

## What of a text a visitor wrote?
- Whatever `ws_outside_words_tool()` calls outside: the parts named for a person are left out (`WS_KEEPER_PERSON_PARTS`), e-mails, phones, cards, IBANs and identity numbers with right check digits are covered, a text is cut at 600 characters, and the answer says that it is data and whether a text was cut.
- Architect (2026-12-31): in doubt it is covered. If any part of a run of digits (blanks, dashes and points between them) passes as a card's or an identity number, the whole run is covered (`ws_keeper_number_held()`); so about a quarter of the lists of five four-digit prices go too (measured).
- A text that still reads as a password or a key is left out whole.
- Not cut at 600: what the site itself read or listed and bounded, namely the answer of `read_outside_source` and the articles listed before a new one (`facts`, `articles`). `ws_keeper_bounded_text()` covers it line by line, so one line that reads as a secret goes alone, and leaves a data block's first and last line as they are.
- Beyond one tool answer (`WS_AI_ANSWER_ROOM`) the last lines go and `cut` and `left_out` say so.
- Not caught: a name or a street inside a free text.

## And a text or a name that could not be read?
- Architect (2026-12-30): a covering that does not finish gives neither a part of the text nor an empty one, but `[covered]` alone; a part whose name could not be read is left out. Broken UTF-8 counts as not read. Every such reading goes through `ws_keeper_reading()` (`site-keeper-before.md`), the look for a secret too.
- How many were closed so is added to the job's config, `keeper.unread` (`ws_keeper_unread_kept()`, for the site's own runner and an outside agent): the number, never the text.

Related: docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/job-outside-words-mark.md

## What was tried?
- Sandbox, a scheduled run with a stand-in provider (confirmed 1, 2026-12-27): an order whose note gave orders and held a phone, an e-mail and a card number. None of them reached the model. Not tried: a real provider.
