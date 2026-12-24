---
name: design-template-other-records-list
description: A shipped template's list of other records under a record ("More from the magazine", "Other Cars") leaves out the record shown; which lists may hold it, the test, installed sites
---

## How does a list under a record leave that record out?
- The list's filter `reference_code` "is not equal to" with the dynamic value `shown record` ([[collection-lists]]). A shipped template's list of the same form on a page with a record view carries it: Magazine and News (`article_more`), Car Rental (`car_more`), Portfolio (`project_more`).
- The database leaves the record out before the limit, so a list of four still shows four. With no other record the list says its empty sentence, which speaks of others ("No other stories yet.").
- Where no record is shown (another page, the canvas, a feed without `?r=`) the filter is left out and the list shows all.
- Symptom (#19066, PR #19975): under one of the four newest stories of the Magazine template, "More from the magazine" offered that story.

## Which lists may hold the shown record?
- `most_read` of Magazine and News: a ranking of the site, whose places would be wrong without it. News's breaking strip (`breaking_main`, `breaking_copy`): every page carries it.
- The ticket line of Brewery, Music Artist and Theatre asks for the shown record alone ([[design-template-over-events]]).
- "More … like this" buttons are links to the filtered list page, not lists.

## Which test holds the rule?
- `tests/design_template_other_records_list_test.php`, over every template: a new list of the record's own form on its page carries the filter or stands on the test's list with its reason.

## Do installed sites change?
- No: a site keeps its stored page. The filter is added in the list's panel: field Reference Code, "is not equal to", "Shown record".
