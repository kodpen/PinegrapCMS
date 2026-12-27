---
name: designer-preview-root-and-path
description: The Studio's Preview draws a shared component whose tree starts with a root node, and fills {path} and {software_directory} where the canvas and the page do
module: designer
---

## What does the Preview draw of a component that starts with a root node?
- Its children, as the page does (`_render_tree_node()`, `case 'root'`). The addresses of the Preview are filled by the helper the scripts use, `_sdSitePath()`.
