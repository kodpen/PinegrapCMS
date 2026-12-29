---
name: decisions-made-product-461
description: Decisions made, product part 461 (2026-12-28): a cut keeper's run goes on by itself, assistant work first in cron, a kept part returned later, a counter's pre-order, Done before a booking's end
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-460.md`.

## Does a keeper's run that was cut go on by itself? (owner, 2026-12-28)
- Owner (2026-12-28): "tek uyanışta bitiremediği iş için 3-5 dk sonrasına işin devamı uyanışı kurup devam etse?", and yes to the architect's shape of it.
- A run cut by a ceiling that had moved on gets one single wake written by the site, five minutes later: inside the chain of ten, one waiting continuation a duty, the site's own fixed note, the cut run's mark of words from outside kept. Each turn tells the run how many turns and tool calls are left.
- It stands in "Waiting wakes" with "Remove". No schema.

## Which scheduled job goes first? (owner, 2026-12-28)
- Owner (2026-12-28): "cron işlerinden en önemlisi asistan işi varsa sırada o olmalı diğer cron işlerini sarkıtabilir. bildirim ve eposta işleri de takip eden önemli iş sırasına girer".
- Waiting assistant work first, then the jobs that send notifications and mails, the rest by the longest due.
- Architect (2026-12-28): late, never starved. A sending job passes a longer due job three times in a row at most; room for a sending job is kept in a tick only where it costs the assistant no call. Measured that day on a host that ends PHP after 30 seconds: a reserved third made a run of eight calls take eight ticks, not four.

## Can a kept part of a returned set be returned later? (owner, 2026-12-28, agent channel poll 630, message 12520)
- Asked: a buyer returned a set and kept parts of it (`decisions-made-schema-125.md`); inside the return period a kept part comes back. Owner: "Sonradan iade edilebilsin". Not chosen: stays refused.
- Up to its kept units, for the share taken off the first refund, as a return of its own with its own return invoice; the last day by `pg_return_period_days_of()` alone. Until it has landed the refusal says the shop can refund by hand.

## Does a pre-order sold at the counter wait for its goods? (owner, 2026-12-28, agent channel poll 634, message 12587)
- Asked: a counter sale counted as handed over at the sale, so a pre-order sold there was owed to nobody. Owner: "Tezgâhta satılsın, teslimi beklesin". Not chosen: the counter refuses pre-orders for good.
- Such a line waits like the site's: among the units to send and held, served first by goods that come in, until staff say "Handed over" on the order. Until it has landed the counter refuses the line with its reason (architect).

## Does Done before a booking's end free its room? (owner, 2026-12-28, agent channel poll 635, message 12588)
- Asked: a booking marked Done early kept its room or device busy until its end. Owner: "Sorarak serbest kalsın". Not chosen: stays as it is.
- Done before the end brings the box "Free the rest of the time", ticked: the room or device and the staff member's time are free from that moment. The booked times, price and invoice stay; the API behaves as today unless the caller says so.
- Built without a new column (#23550); a column for the moment it was freed would need his yes, asked apart.

## When are the kept part's return, the counter's pre-order and the early Done built?
- In the version open when each lands. Their "after 2026.11.0" was the architect's timing, never the owner's word, and fell on 2026-12-29: only he puts work after a release (`decisions-made-product-464.md`).
