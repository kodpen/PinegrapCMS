@@text
One product, with its variant attributes and groups. ==> One product, with its variant attributes and groups. include_texts=true adds its four long texts whole (full description, details, meta description and search keywords) with the length of each, so an application can read what it is about to rewrite.
@@row-in api-keys-permissions
Webhooks

| Permission | Scopes | What it reaches |
|---|---|---|
| Delete for good | records:delete_permanently | Offered only to an AI assistant with sign-in, and never ticked by All write. Without it, what the application deletes goes to the Recycle Bin even when it asks for more. It opens nothing by itself: the write permission of the record is still needed. |
@@part-after mcp-tools
### Deleting over a connection {#mcp-deleting}

A page, product, product group or short link that a connected application deletes goes to the Recycle Bin, where you can bring it back. The answer tells the application so, even if it had asked to delete for good.

If you do want an assistant to clear things out completely, there is a permission for it, Delete for good. An administrator ticks it on the sign-in application, then each person ticks it again while connecting. No preset on the consent screen brings it along, and connections made before it was given stay as they were until the person connects again.

Application keys and team devices aren't asked for this permission. They delete for good when a request says `permanent=true`.
