---
name: text-area-fits-its-text
description: A submitted form's text area (Edit Submitted Form, Add Submitted Form) opens as tall as its text up to a third of the window; .pg-fit-text, pgFitTextArea(), no resize grip on touch (#15827, PR #15843)
---

## What does a fitted text area do?
- A `textarea.pg-fit-text` opens tall enough for the text it holds, up to a third of the window (`window.innerHeight / 3`), then scrolls (`pgFitTextArea()` in `assets/js/backend.src.js`).
- It only grows past the height its `rows` give it: an empty field, or one whose text fits, keeps its rows; a height the person dragged it to is never taken back.
- It fits again on focus and on every input, so it grows while typing; a field in a hidden part (no height to measure) is fitted when it takes the focus.
- The page's fields are fitted on load and `pgInitInjected()` fits those in injected markup.

## Where is it used?
- The shared field markup of submitted forms, `pg_submitted_form_fields_markup()` (`includes/forms/submitted_form_form.php`): Edit Submitted Form, Add Submitted Form and the record screens that include it. A plain text area gets the class; a rich text (wysiwyg) one does not, its editor sizes its box.
- The same markup on a site's form item view carries the class without effect: sites load no `backend.src.js`.
- Another panel text area takes the behaviour by adding the class.

## What about the resize grip?
- A fitted field resizes up and down only (`resize: vertical`). On a touch screen (`@media (pointer: coarse)`) it draws no grip (`resize: none`): mobile browsers give no usable grip, and the field already shows its text and grows while typing.

## Why?
- Bug #15827 (fixed by PR #15843): on a phone (Android, Chrome) Edit Submitted Form opened a "Details" text area two lines tall over a long text, and its resize corner had no visible grip, so the rest could not be read.
- Pinned by `tests/submitted_form_text_area_fit_test.php`.
