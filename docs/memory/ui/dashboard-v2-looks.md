---
name: dashboard-v2-looks
description: The new dashboard's looks: eight card styles (four only its own: Paper, Outline, Tinted, Sunset), Auto backdrops, the Card style grid of faces, compact density, lights off
module: dashboard
---

## Which card styles are there?
- Eight, in `pg_dashboard_v2_styles()` (`includes/fn/dashboard.php`, style => Auto backdrop): flat none, neon dusk, glass mesh, aurora mesh, paper none, outline mesh, tinted none, sunset ember (DG5).
- `pg_dashboard_v2_look_clean()`, `pg_dashboard_v2_look_choices()`, `pg_dashboard_v2_look()` (`page_status.php`) and the Workspace's Today (`ws_today_look()`) read it; `pg_dashboard_appearance()` resolves Auto from it too.
- Paper, Outline, Tinted and Sunset live only in a person's `dashboard_layout.look`. Site Settings > Appearance and the old dashboard keep the four of `pg_dashboard_appearance_choices()`; `dashboard.widget_theme` never holds a new name. The old dashboard never reads the look, so a person on a new style sees the site's style there.

## How do the styles draw?
- "Look: card style" in `pg_dash.src.css`, values from the drawing (`ui/dashboard-gallery-drawing/gallery.html` (removed once built; in git at `592ad1f18a`), board 4; pictures 12-14 for the first four). The new four read `--pgd-paper*`, `--pgd-outline-line`, `--pgd-sunset-*` palette tokens, so one rule serves light and dark.
- Paper: no line, a soft shadow. Outline: transparent face, a stronger line. Tinted: face 6% and line 30% of `--pgd-cat-fg` (the card's category; the accent where there is none, as in the side panel). Sunset: Aurora's warm twin, amber to rose to violet edge.
- The System Status gauge has rules only for Neon and Glass ("the gauge by card style"): Paper, Outline and Tinted draw it as Flat, Sunset as Aurora.

## How is Card style chosen?
- In edit mode's side panel (Look), a grid of faces four to a row (`.pg-dash-faces`, `pg_dash_panel.js` `styleFaces()`): each face a 24 px card in its style on its Auto backdrop (`.pg-dash-face-f[data-face][data-backdrop]`, `--pgd-face-*`), its name under it, the chosen one ringed in `--pgd-pick`.
- One `radiogroup`: only the chosen face is in the tab order; arrows (mirrored in RTL), Home and End move and apply the choice. A pick shows at once and is saved with Save, as the other Look rows (still segments).
- Faces never take the page's style: the face card is `.pg-dash-face-card`, not `.pg-dash-card`.

## How do backdrops, density and lights draw?
- Backdrops: `#content.pg-dash[data-panel-backdrop]` in "Look: backdrop" draws the drawings' washes over backend.src.css's `#content[data-panel-backdrop]`, which stays the old dashboard's. Light keeps the hues faint.
- Lights off (`pg-dash-calm`) drops the backdrop, shadows, blur and the gauge's glow. Its card rule is `html .pg-dash.pg-dash-calm .pg-dash-card`: as specific as a style's dark twin and after it; the plain `.pg-dash-calm .pg-dash-card` lost to them, so dark Neon, Glass and Aurora kept their shadows (fixed in DG5). Paper keeps the card's hairline with lights off, its only edge being the shadow.
- Compact (`pg-dash-compact`) narrows card padding (12/14 px) and the grid's gap (12 px), never the top row's.
- Why the new dashboard draws its own backdrops: the old dashboard's washes are its own look and must not change (`dashboard-v2-overview.md`); both read the same `data-panel-backdrop`, so the new rules are scoped to `.pg-dash`.

Related: docs/memory/ui/dashboard-v2-side-panel.md
