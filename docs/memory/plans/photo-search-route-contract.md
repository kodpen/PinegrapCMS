---
name: photo-search-route-contract
description: Plan photo-search-route: the two calls of the Kodpen API's photos route as a site sends them, the fields of a photo, and every answer a site must handle
---

## Which calls are there?
- Both are POST on the vendor API's base (`pg_vendor_api_base()`, `includes/fn/vendor_api.php`), with a JSON body, so the words stand in no address.
- Headers of both: `X-Pinegrap-Install` (required: 32 lower-case hex characters, the photo searches' own id), `Content-Type: application/json`, `User-Agent: Pinegrap/<version>`. No `Authorization`, no cookie, no `X-Pinegrap-Site`.
- `POST /photos/search`, body `{"q": "bakery interior", "chooser": "person", "page": 1}`. `q` 1 to 200 characters, best in English. `page` an integer 1 to 25. `chooser` required: `person` when a person picks from the results, `assistant` when the software picks.
- It answers 200 `{"photos": [Photo, …], "page": 1, "more": true, "sources": ["openverse", …]}`: the sources open now, their photos in turn. An empty `photos` is an answer. An `assistant` answer may be empty while `more` is true, and never holds an Unsplash photo. A `person` page may hold more than 20 photos.
- `POST /photos/use`, body `{"source": "openverse", "id": "…"}`: asked when a photo is put on a page or a canvas (the rules file says when). It answers 200 `{"photo": Photo}` with fresh addresses.

## What does a Photo hold?
- `source` and `id` (up to 64 characters) name it together; `source_name` and `license_name` are the names a page shows and are never empty.
- `title`, `creator`, `creator_url`, `license`, `license_url`, `page` (the photo's page at its source), `thumb`, `full`, `width`, `height` (0 when not known).
- `keep`: `copy` = download `full` once and show the site's own copy, never `full` itself. `link` = show the picture from `full` and keep no copy. Any other value: the photo is not used.
- `credit_required`: true = the page shows "Photo by <creator> on <source_name>" beside it, linked to `creator_url` and `page` exactly as they came.
- `source` and `license` may take new values without notice: a value the software does not know is shown by its names, never refused for being new.
- Hosts of `full` today: `api.openverse.org`, `pixabay.com` and `cdn.pixabay.com` with `copy`; `images.unsplash.com` with `link`.

## Which other answers are there?
- All as `application/problem+json` with a `code`.
- 400, 413 (a body over 4 KB), 422: the call's form is wrong. A fault of the software: logged once, the search ends.
- 403 `access_blocked`: the installation may not search. The search ends; no source is asked directly.
- 404 `photo_not_found`: `use` does not know the photo, or its source is closed.
- 404 `not_found`: the route is not there (a test server, an old API).
- 429 `rate_limited` with `Retry-After`: the installation's, the address's or a source's limit, or 5 seconds when too many searches arrive at once. No source is asked directly.
- 503 `unavailable` with `Retry-After`: no source is open or none answered.
- A search may take 12 seconds; an answer holds up to 60 photos, so the 8 seconds and 64 KB of `pg_vendor_api_request()` are too small.

Related: docs/memory/plans/photo-search-route.md, docs/memory/plans/photo-search-route-rules.md
