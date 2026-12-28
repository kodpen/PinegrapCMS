---
name: page-trouble-counts
description: Three counts beside Clicks and scrolling (SK18a): rage clicks, dead clicks, forms left; what counts, what cannot, whose words are kept, the bounds
module: page_trouble
---

## What is counted?
- Owner (2026-12-27): in today's click table, three new kinds of row, no new table. `page_click_daily.kind` takes `rage`, `dead`, `left` (11.0.448; the table's own step holds them too).
- `rage`: three clicks on one element within a second. `dead`: a click on something that is no link, button or field and that changed nothing within a second. `left`: a form left after a field was filled, by the last field filled: its label, never its value.
- `role` says what the element is: link, button, `image` (address and alt), `title` (a heading), `text`, `field` (its form's address in `url`). A dead link or button lay under an empty layer.
- Each element once a page view and kind.

## How does it travel?
- The part `ct` of the clicks' request: `{d, r, x, f}` (rage, dead, forms left). `pg_page_clicks_beacon()` asks its own gate and the page's signature first, then `pg_page_trouble_record()` (`includes/fn/page_trouble.php`, loaded only there and by the three readers). `c` is unchanged, and counts whatever `ct` holds.
- A form left is known only at `pagehide`; after an earlier look at another tab it goes alone: `cp`, `cs`, `ct`, no second view.

## Which bounds hold?
- All of `page-clicks.md` and `page-clicks-scope.md`: the switch, a refusal of statistics, crawlers, signed-in people, 30 requests a minute an address, 20 elements a request over the three lists, 8 KB, 400 days.
- 100 rows a page and day of their own beside the clicks' 200. Past it a known element counts on, a new one is dropped.

## Whose words are kept?
- A heading's or a text's words may name a person (a receipt, a cart). `pg_page_trouble_words()` allows them only where no part of the page was drawn for this visitor (`pg_page_cache_personal_reasons()`, less the marks that tell nothing, as `captcha`) and never on order, account and confirmation page types. Without them both count by their page part.
- A plain text gives its words only when it looks like a link (pointer or underline). None that hold a value of the page's address (a search page's heading).
- A field's name never says the answer: `page-trouble-field-names.md`.

## What does a dead click leave out?
- Labels, `summary`, fields, players, canvas, custom elements, maps, `onclick`, a jQuery handler of either copy (one on a wrapper of half the page says nothing), widget roles, `data-bs-toggle`, a click within 300 ms of a scroll or of leaving a field, an empty place.
- Any change of the page within the second is an answer; an attribute written with the value it had is none (a menu wrote `aria-expanded="false"` at every tap).
- Text selected by dragging or keyboard, or before the first click. A mouse's second click selects a word, the third a paragraph: the first stays dead (#22363). Three are `rage` only where the text looks like a link; else it may be copied.

## What can still be counted wrongly?
- Dead: a handler added with `addEventListener()` that changes nothing in the page (a sound, a late answer). A double click to copy a word. Not counted though dead: a page that moves all the time (a countdown).
- Rage: a button meant to be clicked fast, such as a plus with no field beside it (the arrows of sliders, rows, viewers and calendars are left out, `OFTEN`). Not counted: three mouse clicks on a text unlike a link (dead).
- Left: a form a script sends without `submit` or `form.submit()`. One its script held back over an `:invalid` field was not sent; one the server refused was. Only forms with method post count, so a search or filter never does.

## Where is it shown?
- The Visitors section (`ui/visitors-clicks-section.md`), the Studio's layer (`page-clicks-designer-layer.md`), `GET /reports/page-clicks` (`trouble`).
- `tests/page_trouble_test.php`; a real mouse: `node tests/js/page_trouble_clicks.js`. On a site a browser test needs `--user-agent=`: the headless name is refused as a crawler.
