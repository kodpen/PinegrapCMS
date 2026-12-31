---
name: contact-number-since-lists
description: How a panel list, a search box or a customer panel leaves out what an earlier holder of a contact number left: the condition in the join, the "No name" cell, a Workspace channel tied by hand, speed
module: contact_number_since
---

## A list joins the contact for its name: where does the condition go?
- Into the join: `LEFT JOIN contacts ON orders.contact_id = contacts.id` + `pg_contact_since_sql('orders', null)`. The record stays on the list and its contact reads as nobody; in the `WHERE` the record would be gone.
- A link takes the joined `contacts.id`, never the record's own `contact_id`: that is only a number, which may have a new holder; without one it is not drawn.
- A name cell that is a link needs a text of its own then: `lang('No name')`.
- The contacts of many rows read at once: the presenter that gives each row its own asks `pg_contact_since_holds()` with the row's day, not the gatherer.
- A subquery `(SELECT … FROM contacts c WHERE c.id = a.contact_id)` takes the condition inside, so it answers NULL.
- A query of one contact's own records (`WHERE contact_id = …`) takes it in the `WHERE`; one record already read asks `pg_contact_since_holds()`.
- A contact just picked has no day and is not asked about.

## Does a search box ask too?
- Yes, on the website too: a record from before the day is found by what it says itself (its billing name, its answers), never by the contact's name, address or member number. The order list has two forms of its search, joined and by tables (`pg_order_page_list_search_tables()`); both ask.
- `ws_record_kinds()` never reads the database, so the Workspace search adds the condition in `ws_record_search_from()`.

## A channel tied to its customer by hand: what is its day?
- The channel's `created_at`, or, when it is older, the line a save of the tie writes in the channel ("… tied this channel to <#contact:N>."), in any panel language: `pg_contact_since_channels_tied()`. A line that says the tie was taken away, a watch line and a person's own message are no proof.
- The lists take it through `pg_contact_since_sql('ws_channels', …)`, an opened channel through `ws_channel_as_held()` (`ws_channel_brief()`, `ws_channel_customer_of()`).
- A personal data export or erasure counts a channel tied by hand from the day of the last line that ties it to the number it has (`pg_contact_since_channel_ties()`, `pg_privacy_old_tied()`), whether a contact has the number now or not: it is of whoever had the number then. A line about another number is no day.
- The line writer compares the rows as written (`ws_channel_customer_written()`), else a rename would say "tied"; only a save that chose the customer takes the old tie as nobody's, so the same contact chosen again writes its line.
- A kind that takes no such line (`ws_channel_state_line_due()`) has only its own day.
- Change the sentence's words in no language: an old line would stop being a proof. When it has to be, the old wording stays as a second one in `pg_contact_since_line_ties()`; `tests/contact_number_since_test.php` holds each language's words and turns red.

## What does a save or a copy of a record do with its number?
- A form that shows nobody sends the contact only once it was changed there; a save without it keeps the stored number (`ws_event_contact_pick()`).
- A row copied from another with its contact number takes that row's day with it while the number was given again since, else the copy reads as today's holder's (`ws_personal_plan_save_time()`).
- A plan item or a plan has no day of its tie: a contact chosen by hand on one older than the number's day is stored, and reads as nobody afterwards.
- A row in no table of `pg_privacy_old_tables()` asks `pg_contact_since_holds()` with its own day.

## How fast is it?
- 300,000 orders and 100,000 contacts (MariaDB 10.11), without and with the condition: the list joined and searched by name 0.49 and 0.50 s, the search by tables 0.64 and 0.68 s, the customers 0.22 and 0.24 s. (confirmed 1, 2026-12-31)

Related: docs/memory/core/contact-number-since.md
