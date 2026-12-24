---
name: design-template-over-events
description: A record that is over is not offered on its own page - the record view carries the list's date filter, or, where a past list links it, only the ticket button goes
---

## What does the page of an event that is over show in a design template?

The day after, "Event not found" (404, noindex) with the way back to the
list: the record view (`form_item_view`) carries the date filter its public
list has (`>= current date`). Before, the list dropped the event but an old
link or a search result still opened its page with "Sign Up" or "Register".
So in Coworking, Events and Conferences, Charity (events), Bikeshop (rides),
Planetarium (shows and telescope nights), Ski Resort and Zoo (events).

## And where the template keeps a list of the past ones?

Brewery ("Past Events"), Music Artist ("Past Shows") and Theatre
("Past Performances") link the past record's page, so it stays readable and
only the offer goes. The "Tickets" button and the ticket state are not in the
record view: a list widget under it (`event_tickets`, `show_tickets`,
`performance_tickets`) holds them, filtered by `reference_code is equal to
shown record` and by the date from today on. When the day has passed it says
"No tickets are on sale for this date." The rows of the past lists carry no
"Tickets" button and no ticket state.

## Why a list widget and not a condition on the button?

A value condition (`show_if`) compares texts and numbers; it knows no current
date. A list's filter does, and a list can show the record of the page
(`collection-lists.md`). Without a record in the address the filter
"shown record" is left out, so that list would show the next event: its row
names the event it sells for.

## Which test holds the rule?

`tests/design_template_over_events_test.php`, over every template: a record
view whose form has a public list from today on carries that date filter or
has no sign-up or ticket link, and a list of past records has none either.

## Which templates are outside it?

Those whose lists hide nothing after a day (courses, tours, vacancies,
exhibitions with a status, City Hall, Library, Marina, Museum and School
events), and lists that hide by a state, not a day (a sold car, a let home).
Sports Club matches offer no ticket on the match page.

## Do installed sites change?

No. A template is written when it is installed; a site made before gets the
filter by adding it to the record view's settings
(`record-view-filters.md`).
