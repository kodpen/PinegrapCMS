---
name: bug-hunt-areas-person-card
description: Bug hunt of the person card in a channel and in the API (person_card.php, api_person_card.php, personCardBody() in workspace.js), 2026-12-08: two faults fixed, what read clean, what was left
---

## What was looked at?
- `includes/workspace/person_card.php` whole (workday, away, departments, clock, `ws_person_card()`, the `ws_person_card` action and its Workspace-off direct message door), `includes/workspace/api_person_card.php` (route, presenter, schemas), `personCardDays()`, `personCardBody()`, `personCardShow()`, `personCardHook()` and `cardShow()` in `assets/js/workspace.js`.
- Read beside them: `ws_events_between()`, `ws_event_applies()`, `ws_mail_away()` / `ws_mail_away_input()`, `ws_capacity()`, `ws_departments()`, `ws_channel_member_seen()`, `pg_timezone_canonical()`, `get_timezones()`. Tests: `tests/workspace_person_card_test.php`, `workspace_person_card_js_test.php`, `workspace_api_person_card_test.php`.

## What was fixed?
- Local time: `ws_person_card_clock()` took a zone only from `DateTimeZone::listIdentifiers()`, which leaves out Etc/Greenwich (the pick list's "(UTC+00:00) Greenwich Mean Time : Dublin"), Etc/UTC and old names PHP still knows. A Dublin person showed the site's time (Istanbul: three hours off) with no zone, and so did a person kept on an old name PHP still knows. It now takes any name `DateTimeZone` accepts, as sign-in does.
- Away days: the mail away range was listed however far ahead it started, while the plan is read only `WS_PERSON_CARD_AWAY_DAYS` (90) ahead and the API's description says "within 90 days". `ws_person_card_away()` now lists it only when it starts by today + 90 days.

## What read clean?
- Who may read the card and `seen` only for a manager (panel and API, the presenter drops it again); a guest, an application or a former member gets no card (null, 404, no hook in the JavaScript).
- Departments (primary first, archived left out, the person not among the other leads, a gone lead left out), workday days as ISO numbers, the day label, the away dedupe of a mail range the plan shows with the same days, `now`, at most five, the API's route beside the members remove route (GET against DELETE/POST), the schema keys against the presenter.
- `personCardDays()`: `.sort()` without a comparator is safe for the single digits 1–7.

## What was left, and why?
- A card stays cached for 30 seconds in `cardShow()`, so a status changed by its owner shows on the next opening after that. The agent card shares the cache; not a fault of this area.
- Two plan leaves on the same days (an own leave and a company day off) are listed once, with the first one's title. The dedupe is the card's written rule (`workspace/person-card-facts.md`), so it stays.
