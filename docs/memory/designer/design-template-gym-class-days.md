---
name: design-template-gym-class-days
description: Gym template's class booking request (class_booking, class_booking_form): the days each class runs are written beside it in the Class list; why a date on another weekday is not refused
---

## How does the visitor know which days a class runs?
- The Class list of the request writes them beside each class, "HIIT Burn (Mon, Wed, Fri)", in the order of the week; short names, as full ones were cut off in the closed list on a phone (390 px). `$class_choices` in `pinegrap-gym/parts.php` makes the words from `$timetable`, so a changed timetable changes them.
- The answer kept is the class's name alone (the option's `value`): `?class=`, the lists, the record page and the e-mails read the name.
- The line under Day, Time and Date asks for a date that falls on one of the class's days.

## Is a date on another day refused?
- No. A designed form's rules compare a field with fixed answers, or a date with today (`custom-form-field-rules.md`, `custom-form-rule-conditions.md`); none knows a date's weekday, in the browser or on the server. A refusal needs a new rule of the form engine.
- Symptom: a Monday class could be asked for on a Thursday, and nothing on the form said which days it runs; only the front desk's reading found it.

## Does another template ask the same way?
- No (looked through on 2026-12-24): the other request forms ask for a date beside a choice that runs on any open day, and Bakery's baking class says under the date that the nearest class day is confirmed.

## Test?
- `tests/design_template_gym_classes_test.php`: each class's words name exactly its days on the timetable, the answer is the name alone.
