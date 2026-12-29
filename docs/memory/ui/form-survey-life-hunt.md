---
name: form-survey-life-hunt
description: Bug hunt of one survey through its life (2026-12-23, #19109): twenty questions in three steps, 500 answers, changed after 200, summary, filters, export, copy, one person's answers deleted
module: form_summary, custom_form_steps
---

## What did the hunt walk?
- One designed form of twenty questions in three steps on a sandbox: filled in Chromium as a phone, 200 generated answers, options renamed and removed and a question reworded by the design's form sync, 300 more answers; then the Summary tab, the filters and both exports against counts from the database.

## What was fixed?
- A ranking in a form with steps: after a reload every place held the last option and the server refused the survey (`designer/custom-form-ranking.md`).
- A date or time field made a phone scroll sideways: `.form-control`'s 100 % width beat `.pg-field-native`'s 1 px. The class stands twice in `pg_datetime_site.css`, as in the panel's sheet.

## What read clean?
- Next and Back with their checks, "Other" without a text, the conditional question (its answer dropped once hidden), a reload, a score of 0, Turkish letters, a photo.
- Summary: every count, share and average equals the database; empty answers are left out; a reworded question keeps its answers; a renamed or removed option's old answers are a bar of their own (decided, #14056).
- Export: Turkish letters, a cell starting with = or - stays text, several choices joined with a comma.
- An answer sent after the page went back to the drafts is refused with a message.
- Duplicate Page: every question, rule and option, no answer, a form name of its own.
- Personal data erasure: the person's record, photo and contact go; an address typed in somebody else's record is emptied, the rest of that answer stays.

## What was left?
- Advanced filters search inside the answers, so "Satisfied" lists "Dissatisfied" (#19234); Export to Excel writes ratings, scales and dates as text (#19235). Both fixes are written in commits of #19109 and were taken out: #19067 and #19076 change the same files.
- "Other" reworded: every earlier text is a bar of its own (#19168).
- A copy shared its form widget with the first page; since #19170 it has its own (`designer/designed-form-answers-kept.md`).
- The browser's draft lasts as long as the tab: a survey left half done starts empty the next day (`designer/custom-form-steps.md`).
- Not tried: the mailing to 2,000 contacts, the changes made by hand in the designer, the file opened in Excel itself, a real phone.

Related: docs/memory/designer/custom-form-surveys.md, docs/memory/ui/form-summary-hunt.md, docs/memory/ui/form-changed-after-answers.md
