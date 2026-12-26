---
name: designer-dark-windows
description: How a dark window of the Page Design Studio gets its look (sd-settings-modal-dark with sd-modal-content, or sd-chrome-dialog), why the header was white with pale text (#21250), the test
---

## How does a dark window of the studio get its look?
- `sd-settings-modal-dark` and `sd-modal-content` on the `<dialog>` itself (Style guide, Clean up, Preview on a phone, "Move to…", Help): the rules in `assets/css/style_designer.css` match the two classes on one element as well as `sd-modal-content` inside the other.
- Or `sd-chrome-dialog` with `data-bs-theme="dark"` (Share prototype, Export site map), a block of its own in the same file.
