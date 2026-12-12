---
name: design-framework
description: A design's framework (style.style_framework: bootstrap5, custom, legacy): the pg_design_frameworks() registry and flags, written once at creation, what custom does without, the new-design question.
---

## Where is the framework kept?
- `style.style_framework` (2026.4.5, with `style_template` and `style_template_version`; `pg_style_framework_ready()`): `bootstrap5`, `custom`, or `legacy` for a classic style moved into the editor (`legacy-design-framework.md`); Bootstrap 6 will be one more entry. An empty or unknown value reads as `bootstrap5` (`pg_design_framework_key()`).
- One registry, `pg_design_frameworks()` (`includes/fn/designer.php`): label, CSS and JS addresses, version, `bootstrap` (whether the Bootstrap palette, grid and blocks apply) and `legacy` (a moved classic style). The front end (`get_page_content.php`), the canvas, the preview and the sentinel rows read it; JS reads `sdDesign.frameworkInfo` through `_sdFrameworkInfo()` / `_sdUsesBootstrap()`. Never write a framework address anywhere else.
- Code asks the flags with `pg_design_framework_has($key, 'bootstrap')`, never the key text, so a new key needs only its flags right.

## When is it written?
- Only when the style row is created (`save_system_style()` with no `style_id`); an update never changes it, because the pages were written against it.
- A copy (`duplicate_style.php`) and a page detached into a design of its own (`designer/page_detach`) carry the source's. A new path that creates a style row carries it too, or the copy of a custom design becomes Bootstrap 5.

## What does a custom design do without?
- A `legacy` design does without the same.
- No `bootstrap-css` / `bootstrap-js` sentinel rows, no Bootstrap fallback on the front end (printed only when the registry gives an address), no look or palette (`design-theme-look-and-palette.md`).
- A palette group that relies on Bootstrap classes is flagged `bootstrap: true`; an unflagged group shows in a custom design too.
- The editor's Bootstrap-only controls go (`_sdHideBootstrapControls()`), but Style › Spacing's box, the canvas spacing bands and handles, Measure and the layout lines stay, writing margin and padding as CSS on the element's `pgs-` rule (`designer-spacing-css.md`, `designer-canvas-guides-overview.md`); no column handle.
- To hide the editor's own wrappers on the canvas do not rely on a Bootstrap class (`d-none`): write the rule in `IFRAME_CSS`, since a custom design's canvas has no Bootstrap.

## How is it chosen?
- Every new design is asked first, whatever the start (blank, import, paste): `#sdNewDesignModal` on the designs home, the start kept in `data-sd-start`. `add_system_style.php` sends a `start=import|paste` that has no `framework` back to that question; a template brings its own framework. `legacy` is never offered and `?framework=legacy` reads as `bootstrap5`.
- Imports follow it (`framework_bootstrap`, `keep_framework`): `html-import-and-paste.md`.

Related: docs/memory/designer/design-asset-records.md
