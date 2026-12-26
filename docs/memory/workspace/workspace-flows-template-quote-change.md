---
name: workspace-flows-template-quote-change
description: Flow template "A quote asks for a change" (quote_two_ways): an approval, then a task to rework the quote or an e-mail to its customer; what the customer reads and why
---

## What does "A quote asks for a change" do?
- `quote_two_ways` in `includes/workspace/flow_templates_ways.php` (#21652) starts on `erp.quote.change_requested` and asks in the channel for two days, with what the customer wrote.
- Accepted: a task to rework the quote. Refused: an e-mail to the customer. Nobody decided in time: a notice. The request closed by hand: an End box.
- One answer box serves both ways: it is the task's note, or what the customer reads. Left empty, the mail asks the customer to answer it for the reason.

## What if the customer has no address?
- The mail box then ends done with `sent` 0. A condition reads it, and a task to tell the customer opens; the same task opens when the box fails.

## What must the customer's text not hold?
- `{{customer}}` is empty in a run about a quote, and `{{record}}` and `{{record_title}}` are worded for the staff. The mail (`ws_flow_ways_quote_words()`) names only `{{trigger.number}}` and the written answer.
- It is in the site's language, its purpose `info`, its recipient the record's person (`workspace-flows-quote-person.md`).

## Who sees it?
- With the ERP switched off it is dimmed; a person who may not wait for the event does not see it (`workspace-flows-template-unusable.md`).

## What was walked (#21652)?
- On a sandbox, set up from the gallery: accepted with a note, refused with and without one, refused for an account with no address, expired, closed by hand. Mails were caught by a stand-in. Not walked: the mail box failing.

## Why is its key not `quote_change`?
- That is the quick setup that only opens a task (`flow_recipes/carts.php`). A key names one ready flow, a setup or a template (`tests/workspace_flow_ready_test.php`).

Related: docs/memory/workspace/workspace-flows-template-two-ways.md, docs/memory/workspace/workspace-flows-template-weekly-round.md
