---
name: tour-watched-list
description: How a watched tour, a closed hint or a card's fold is written into user.tours_seen (pg_tour_mark()): one key per tour, a write that only lands on the list it was read from, retried on a clash
module: tour
---

## What is stored?
- `user.tours_seen` (TEXT, migration 2026.4.4) holds comma separated keys: a tour with its version (`shell.6`, `explorer_files.4`, `workspace.3`), a card or fold (`start_here.1`, `chat_workspace_card.1`, `cloudflare_dns_fold.1`), a hint (`hint:view_pages`). `pg_tour_key_allowed()` lets no comma in. Writing a key drops an older version of the same name (`pg_tour_list_marked()`), so the list stays as long as the number of keys.

## How is a key written?
- `pg_tour_mark()` (panel action `tour_seen`, and `cloudflare.php`): it reads the text, builds the next one with `pg_tour_list_text()` and writes it only `WHERE … AND COALESCE(tours_seen, '') = <the text read>`. No row changed means another write came first: read and try again, three times at most. A key already last in the list writes nothing.
- Why: two tabs ending two tours at once each wrote the whole list back, and the later write dropped the earlier key, so that tour opened itself again on the next visit.

## What checks it?
- `tests/tour_watched_list_test.php`. The sandbox's PHP server answers one request at a time, so the clash itself was not reproduced there; six parallel `tour_seen` posts all kept their keys.

Related: docs/memory/ui/guided-tour.md, docs/memory/ui/launch-journey.md
