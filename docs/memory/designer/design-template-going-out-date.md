---
name: design-template-going-out-date
description: What a list keeps back until its date, its own page keeps back too - the record view of a template with a date of going out carries the list's date filter; which templates, the test
---

## What does the page of a record show before its day in a design template?
- What its list shows of it: nothing. The record view (`form_item_view`) carries the date filter of its public lists, so a visitor gets the page's not-found answer (404, noindex) until the day comes. Staff who may edit the record see it marked not live (`record-view-staff-preview.md`).

## Which templates have such a date?
- News and Magazine (`publish_date`, a date and a time, with the status: `$live`) and Podcast Network (`aired`, a day: `$episode_out`).

## What follows the record view's filter?
- The record's uploads (`designer-form-uploads-for-readers.md`), its share image and the feed (`record-media-field-share-image.md`): a form upload opens to a visitor only while a public view shows its record.

## Which test holds the rule?
- `tests/design_template_going_out_date_test.php`, over every shipped template: a public record view whose form has a public list up to today or now carries that list's date filter. A new template with such a date is walked without being named.

## Who tells a site whose own widget lacks the filter?
- Site health: `detail-date-filter.md`.

Related: docs/memory/designer/design-template-over-events.md, docs/memory/designer/record-view-filters.md, docs/memory/designer/design-template-podcast.md
