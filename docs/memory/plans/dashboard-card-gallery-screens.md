---
name: dashboard-card-gallery-screens
description: Plan dashboard-card-gallery: its parts in words, board by board: sketches, card styles, a card's menu and settings, the bar and side panel that stay, the eight cards
---

## How is a sketch drawn? (boards 2, 3)
- One inline SVG per kind on a 112 by 56 field. Five tones from the palette: ground, middle and ink (the muted text colour at 24, 46 and 78%), the accent (`--pgd-chart-1`, fainter for the rest of a series) and live (`--pgd-live`) for "now" alone. A card's category never colours its sketch.
- Twenty kinds: line, bars, funnel, rows, check, timeline, rings, avatars, chat, note, boxes, tiles, cells, week, map, regions, live, gauge, flow, lanes. The world is a 28 by 13 grid of dots; `map` lays three bubbles on it, `regions` lights the dots of four regions in steps.
- Board 3 says which card takes which; the drawing's SVG is each shape's source.

## How is Card style chosen? (board 4)
- A grid of faces, four to a row, replaces the segment: each a small card on its own backdrop with its name under it, the chosen one ringed; one radio group. A click applies at once.
- Paper: no line, a soft shadow lifts the card; backdrop None. Outline: no face, a stronger line; Mesh. Tinted: face and line take 6% and 30% of the card's category colour; None. Sunset: Aurora's warm twin, an amber to rose to violet line; Ember.
- The gauge draws as Flat's on Paper, Outline and Tinted and as Aurora's on Sunset. Light and dark values: the drawing's CSS.

## What do a card's three dots open? (board 5)
- Always a menu: Card settings; the card's own items between two lines; Edit dashboard; Remove from dashboard in the danger tone. On a locked dashboard a card shows the three dots only for items of its own.
- Card settings opens on the card, 312 px wide under the three dots, a sheet from the foot of the screen on a phone. It holds today's groups (Width, Period, Compare, the "New" badge, Card parts), each only where the card has it. A choice applies and saves at once; the foot says "Saved" and holds Done. Focus stays inside; Escape and Done return it to the three dots.
- Edit dashboard enters edit mode with that card kept in view.
- Remove from dashboard asks nothing: the card leaves, the layout is saved, and a chip at the foot of the screen names the card with Undo for eight seconds, longer while it has the focus. Undo puts the card back in its place.

## How do the bar and the side panel stay? (board 6)
- In edit mode the bar is sticky 8 px under the panel's top bar: above the cards, under an open menu. Stuck, it stands on the card colour with a shadow, so cards do not show through.
- Under the title: today's hint until something changes, then "Unsaved changes" with an amber dot; after Save, "Saved" for four seconds.
- While the side panel stands beside the cards it is sticky 12 px under the bar, as tall as the screen allows, with its own scroll.
- Phone: the band keeps the title, the status line, Cancel and Save and sticks under the top bar; Preset and Back to default become a row of the page under it. This replaces the one-row band of `ui/dashboard-v2-phone-look.md`.

## What do the eight cards show? (board 7)
- Each is made of parts other cards draw; its foot link opens its screen.
- Site search: searches and those that found nothing; top terms, the empty ones marked.
- Not found (404): addresses asked for in the last 7 days, most asked first, each with Redirect.
- SEO health: the average score; counts of what is missing, each a Pages filter.
- Form submissions: the count with its change, a row per form, those unanswered.
- Customers: customers, the share that came back, first orders; new and returning by month.
- Marketplaces: the queue's waiting and failed; a row per account with its state and orders today.
- Bookings: today's appointments in order with their state; how many wait for a yes.
- Site chat: how many wait for an answer; open chats with the last line and the wait.

## Which keys and sizes? (board 8)
- As the board lists them; a step that leaves one says why in its PR.
