---
name: submitted-forms-link-search
description: Submitted Forms opened by a link that carries a search (?query=): the chip that shows the words and takes them off, on every tab, and what the empty list says
---

## What does a link's search show on Submitted Forms?
- The list keeps `query` in the session as its other filters, and `pg_submitted_form_list_filter()` narrows the rows by it. While it is set the toolbar shows it as an active chip with the words, and one press takes it off; the other filters stay.
- Symptom before: nothing on the screen said the list was searched, so it stayed short for the rest of the session and records looked gone.

Related: docs/memory/ui/submitted-forms-answered-filter.md, docs/memory/ui/contact-list-two-tabs.md
