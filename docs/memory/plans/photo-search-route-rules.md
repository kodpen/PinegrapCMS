---
name: photo-search-route-rules
description: Plan photo-search-route: what the software does with the route's answers: who sends which chooser, the fallback and the waits, ids, use, credit, texts, the Photos mode
---

## Who asks, and as whom? (PH1)
- `ws_canvas_photo_search()` and `ws_canvas_photo_find()` ask the route first; the "Describe it" run, both `find_photos` tools, Claude's canvas-photos route and `GET /workspace/canvas/photos` go through them and send `assistant`. Only the Photos mode sends `person` (PH4).
- The call is built as Send feedback's (`pg_vendor_feedback_request_options()`), not with `pg_vendor_api_request()`, which always sends `X-Pinegrap-Site`.
- The installation id is made at the first search and kept in the state file, apart from the report's and feedback's.

## When is Openverse asked without a key, and when does the site wait? (PH1)
- Keyless Openverse only on 404 `not_found`, 503 or no connection. Never after 429 or 403.
- 429 with a `Retry-After` of 5 seconds or less: wait once and ask again. A longer one ends the searches of that request.
- The site holds back for the `Retry-After` of a 429 or a 503, an hour at most, and does not ask the route before it ends; a 503 sends it to keyless Openverse meanwhile.
- On 404 `not_found` or no answer at all the site leaves the route alone for 5 minutes and asks keyless Openverse meanwhile.
- The shorter searches of #17793 stay, and count as searches of the route.

## How is a photo named, kept and read again? (PH2)
- By source and id together: `pg_design_ai_photo_id()` and the run's skip list take only an Openverse id today. The preview comes from `thumb`.
- A photo remembers how it was found, the route or keyless Openverse, and is read again the same way: `use` answers 404 for a photo of a closed source.
- `use`: not for a `copy` photo of the search just made, whose `full` is downloaded as it came; `use` when that download fails, and always for a photo of an earlier request (`place_photo`).
- `ws_canvas_photo_host_allowed()` takes the hosts of the contract. A `full` on another host is not fetched.
- `ws_canvas_photo_credit_line()` and the editor's model name an unknown source by `source_name` and `license_name`.
- Alternative text (`pg_site_photos_alt()`): the "Free … image" wrapping of a stock title is taken off; the search words stand in only where the title is a list of tags. A title sharing no word with the search stays ("Light Switch").
- A site with its own Unsplash key leaves the route's `unsplash` photos out.

## Which words change? (PH1, the last line PH3)
- The tools' texts (`pg_design_ai_photo_find_tool()`, `ws_canvas_ai_photo_tool()`, `place_photo`'s id) name the sources the last answer listed, not Openverse alone.
- `ws_canvas_photo_queries()`: a two-word phrase falls back to its first word, which names the business ("bakery interior" to "bakery"), not its last. A longer phrase falls back to the first of its last two words, as measured.
- An empty `assistant` answer with `more` true is searched again by fewer words; the page is never turned for it.
- The last page is 25 on the route.
- When no free photo can be searched for now (429, or the keyless day used up), the run's last line and the tools say so, apart from "none was found"; PH3 adds the route's reasons to the field #17736's fix made.

## What does the Photos mode do? (PH4)
- The browser asks the site, the site asks the route; Openverse is no longer asked from the browser. Addresses of pictures still come from the source.
- The list keeps the order it came in and is not cut to 20.
- A `link` photo is shown from `full`, with its credit; `use` is asked once before it is shown on the canvas. Nothing of it is saved as a file.
- Under the results: "Made using Openverse", as its terms ask of a product built on it, while its photos are among them.
- Held back or without a connection: the mode says that free photos cannot be searched for now, and keeps the photos already shown.

Related: docs/memory/plans/photo-search-route.md, docs/memory/plans/photo-search-route-contract.md
