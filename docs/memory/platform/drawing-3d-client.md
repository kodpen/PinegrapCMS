---
name: drawing-3d-client
description: The client of the Kodpen API's 3D drawing address (drawing_3d.php): what a call sends, how an id is made, what is kept in data/cache/drawing_3d, when 3D is offered, the stand-in for sandboxes
---

## What is it?
- The one place that calls the `/3d` address: `includes/fn/drawing_3d.php`. A recipe goes out, a picture comes back; the way of the photo route (`photo-route.md`).
- No canvas, tool or route draws with it by itself; they read `pg_drawing_3d_offered()` first.
