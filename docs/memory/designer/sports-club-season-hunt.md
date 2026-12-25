---
name: sports-club-season-hunt
description: Bug hunt of an amateur sports club's season on the Sports Club template (2026-12-25, #20442): what was fixed, what the secretary changes by hand, what read clean, what was left
module: custom_form
---

## Which story was walked?
- A volunteer-run football club on a sandbox made with the Sports Club template (English, London): forty players and sixty matches from CSV files, a coach (role 3, may edit forms) on a phone, a parent with two children, a family's basket with three printed shirts, club training, the change of season.

## What was fixed (#20442)?
- Any designed form: the help text of a field hidden from visitors stayed. New Match, New Player and the other staff forms ended with "A featured match is one the club points to first." under no field (`custom-form-render.md`).
- Sports Club 2.2.10: the matches of one day stood in the order they were typed, 15:00 before 09:30. The four match lists take the kick-off as the second order. It is text, so the hint asks for 09:30.
- The sample away results were written our side first while the form asks for the home side first: "Old Town United vs our club 2-1 Won". The Last Result card put our name first too.
- New Player refused shirt number 0 and 00, which basketball players wear; the file import took them.
- After New Match the coach came to the fixtures, where a match already played is not listed: it looked lost. The match's own page opens.
- An installed design is not changed; the template's fixes reach a template opened from now on.

## What does the secretary still change by hand?
- "Match day" (next match, last result) on the home and the fixtures page and the league table are words of the page, not records: after every match. The lists under them follow by themselves.
- Team names stand in the filter links, the team pages, the footer and the pick lists of four forms.
- A new season: the players move up with Import Submitted Forms, "Correct existing records", named by Name; leavers are deleted; old matches stay under Match Results by date, with no season to choose.

## What read clean?
- Import: accents, Arabic and Hebrew names, commas and quotes in a name, 0, 00 and 07 as typed, day-first dates; the correction's preview and write.
- A double press on Publish or Send message makes one record; a forgotten field keeps the other answers; both children in My Registrations with the coach's answer counted; a visitor's search finds no registration.
- The feed, share title, structured data and search of a match and a player.
- The name and number of each shirt on the cart, the checkout, the order page, the order screen and the packing slip; two memberships are said to be 730 days for one account before the buyer pays.
- Training twice a week over the clock change with one day off: month, week, event page, `.ics`.
- 30 public pages at 1440 and 390 px: no sideways scroll, no PHP message, no dead link.

## What was left?
- The product has no closing day or number of places for a form (`school-trip-form-hunt.md`), and no subscription address for a whole club calendar.
- The import matches a field's name, not its label: a sheet headed "Playing Position" loses that column, named in a warning after the records are made.
- A search for "Lukasz" does not find "Łukasz" (the database's collation).
- Not walked: sent mail, a card payment, a return, tickets of a dinner, a volunteers' rota, the sponsor's logo, three photos on a bad line.

Test: `tests/sports_club_season_test.php`.

Related: docs/memory/designer/design-template-sportsclub.md, docs/memory/commerce/personalised-goods-hunt.md, docs/memory/core/school-term-hunt.md
