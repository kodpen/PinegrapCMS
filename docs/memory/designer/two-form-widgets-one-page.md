---
name: two-form-widgets-one-page
description: Two form widgets on one page: a sent form asks and takes only its own fields (post key pg_form_widget); what a post without the key asks, what the two share, a record edited later
module: form_widget_parts
---

## Which fields does a form ask for when the page has two form widgets?
- Those the sent widget draws itself, and it takes only those: another field that comes with the post, a file or rows too, is neither read nor stored (`pg_form_part_sent()`, `pg_form_part_drop()`). Before, the second form was refused for a required question only the first one shows.
- The list is `_pg_cf_wanted_fields()` of that one widget, matched to the page's rows by name first, as the page is drawn (`pg_form_part_drawn()`). No second reading of a widget's fields is written.
- A question both forms show is one field: its "required", its rules and its choices are the ones of the first form on the page.

## How does the server know which form was sent?
- The hidden field `pg_form_widget` holds the shared component's id. It resolves only among the page's own form widgets, the ones inside the components it shows and those of a running experiment's variants (`pg_form_part_widgets()`).
- No key, a key of another page or of a widget taken off meanwhile: every field of the page is asked, as before #23909. That is the stricter way, so leaving the key out gains nothing.
- A form of another page shown here (`form_source` `existing`) sends no key: all fields of that page.
- Two copies of one component on a page have one key; the messages stand on the first copy.

## What do the two forms still share?
- One form: one list of submissions, one name, one notification address, one confirmation message, one fee, one quiz. No form of its own for each widget: that would be a schema change.
- The Publish check says so (`forms_share`, group Content, blocks nothing), also for a form inside a component of a page whose tab was not opened (`designer-publish-content.md`).
- A quiz counts every question of the page: the other form's are unanswered, or a form without questions would score 100 and get what the quiz gives.
- A fee read from a question stays owed by both: a form that does not draw that question is refused ("Please enter an amount"). Put the question in both, or take the fee from the product.

## What does the visitor see after a refusal?
- The messages, the marks and the typed answers are on the form that was sent; the other is drawn as if nobody had filled it in (`pg_form_part_other_sent()`). Before, the first form printed the messages and used up the answers of the second.
- A rule that names a question of the other form is skipped, in the browser and on the server, as for a question that is gone.
- Each stepped form has a browser draft of its own (`custom-form-steps.md`).

## What about a record completed or edited later?
- The record does not store its form. A sent form writes a row for each field it asks, so the rows say which one it was (`pg_form_part_of_record()`); rows that fit no form, or several of which none lies in all the others, ask for everything.
- `pg_submitted_form_rule_hidden()` adds the other form's fields to what was not asked, so Edit Submitted Form, the API, the import, the list's edit and "Complete" do not miss them. A new caller that checks required fields reads it too.
- A record typed in the panel or created over the API names no form: all fields, as before.

Tests: `tests/form_widget_parts_test.php`, `tests/form_widget_settle_test.php`.

Related: docs/memory/designer/form-widget-settles-pages.md, docs/memory/designer/custom-form-model.md
