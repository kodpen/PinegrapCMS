---
name: collection-duration
description: The "Duration" kind of a collection's text box: its three units, how a length is stored, typed, shown and sorted, and what an old free text in such a field does
---

## What is a duration?
- A length, not a time of day: a finish time, a call's length, a cooking time, a machine's hours. No cap of 24 hours.
- Its unit is a setting of the field, because "1:30" is a minute and a half at a race and an hour and a half in a recipe: hours and minutes, to the second, or with parts of a second.

## How is it stored?
- As text with leading zeros, hours of two digits or more (`01:59:07`, `00:59:07.25`): a reader that knows no kinds prints something a person can read, and sorts it right below 100 hours.
- A list that knows kinds sorts by the seconds worked out of the value, never by the text.
