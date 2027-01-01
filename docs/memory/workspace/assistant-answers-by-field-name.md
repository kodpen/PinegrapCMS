---
name: assistant-answers-by-field-name
description: propose_change on a form record by the form's own field name: where code turns the call into "answers", which name wins, what is refused and how (ai_form_answers.php)
---

## Why is a call turned?
- A form record takes its words in the field `answers`, a JSON object of field name => answer. A writer names the form's field instead: `field: body`, `fields: {"body": …}`, or an object in `value` with no field. The Site keeper was then told that "body" is not given to it, though it had read the article, and proposed the change in 1 of 12 runs (#24112).
- The tool's description names the field `answers` too, in a few words: it is sent with every call.

## Where is it turned?
- `ws_ai_form_answers_call()` (`includes/workspace/ai_form_answers.php`), at the three doors a model's or an application's call comes in by: the two calls of `ws_ai_step()` and `ws_assist_tools_api_run()`. It runs before the site's rules for what visitors read and before every other check, so each of them reads the call as if `answers` had been sent. A new door of `propose_change` asks it first.
- It changes the form of a call and no right: what may not be written by `answers` is refused by the same check in the same words.
- Kind `form` alone (and `record_new` outside a job, which is read as it), actions update and create, and each such step of a chain. Any other call comes back as it was.

## Which form?
- The record's own (`forms.page_id`), never one the call names. A new record's is its `form_id`, or the one an earlier call of the answer gave that new record.
- A record the conversation does not know, or whose form the person may not edit, is not looked at: the call stays as it was and is refused as ever, so a refusal says nothing of a form's fields.

## Which name is whose?
- A field the record itself takes (complete, answers, files, form_id…) keeps its meaning, also where the form has a field of that name: that one is reached through `answers`.
- Else the form's field by its whole name, then in another letter case, then by what stands after the last dot ("form.body"). Two fields that fit are refused, never chosen between. A label is no name.
- In a Site keeper's run, on a record that exists, only the fields the run may set are looked at; any other name goes on into `answers` as it was written and is refused there (`site-keeper-shown.md`).

## What is refused, and how?
- Each refusal says the right form (`field answers, value a JSON object`): a name that is no field of the form (told here outside a keeper's run), a name that fits two, one field with two values (beside `answers` too), no value at all.
- An empty text is a value and empties the field; a value that is itself JSON stays the text it is.

## Two calls for one record?
- A field by its own name adds to the answers proposed before for that record; `answers` itself takes their place, as ever.

Tests: `tests/workspace_ai_form_answers_test.php`, and a whole turn in `workspace_ai_chain_apart_test.php`.
Related: docs/memory/workspace/site-keeper-shown.md
