---
name: designer-assistant-component-tree
description: How the Studio's assistant reads and writes the stored tree of a shared component, which starts with the component's own element and not with a root
---

## In what shape is a shared component stored, and who turns it into the page tree the assistant works on?
- `shared_components.tree_json` starts with the component's own element (`semantic` / `nav`, `section`, `footer`, a container); only a few start with a `root`.
