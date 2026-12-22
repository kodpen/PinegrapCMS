# Pinegrap - Enterprise Website Platform
#
# Writes the house's texts (house-texts.json) into a built CKEditor 4's
# language files. Each entry names a key path, the text CKSource's build
# gives ("from") and the house's text ("to"); the house's text was found by
# comparing an unchanged 4.20.0 build of build-config.js with the files the
# package shipped. A key whose built text is neither "from" nor "to" (CKSource
# changed or dropped it) stops the run, so a new text is looked at, never
# overwritten unseen. The file keeps its header and its key order; only the
# listed values change.
#
# An entry list is named by a language code ("de": lang/de.js) or by the path
# of a plugin's own language file ("plugins/.../es.js"). Such a file is a
# script object and no JSON, so its entries carry no key: "from" and "to" are
# pieces of the file's text, and "from" must stand there once.
#
# Usage: python3 apply_house_texts.py <built package dir> <house-texts.json>

import json
import sys


def write_plugin_file(path, entries):
    with open(path, encoding="utf-8", newline="") as handle:
        source = handle.read()

    failed = False
    changed = 0
    for entry in entries:
        if source.count(entry["from"]) == 1:
            source = source.replace(entry["from"], entry["to"])
            changed += 1
        elif source.count(entry["to"]) != 1:
            print("%s: %s: not in the build once" % (path, entry["from"]))
            failed = True

    with open(path, "w", encoding="utf-8", newline="") as handle:
        handle.write(source)
    print("%s: %d of %d house texts written" % (path, changed, len(entries)))
    return failed


def main(package_dir, texts_path):
    with open(texts_path, encoding="utf-8") as handle:
        wanted = json.load(handle)

    failed = False
    for language, entries in wanted.items():
        if "/" in language:
            failed = write_plugin_file("%s/%s" % (package_dir, language), entries) or failed
            continue

        path = "%s/lang/%s.js" % (package_dir, language)
        with open(path, encoding="utf-8") as handle:
            source = handle.read()
        marker = "CKEDITOR.lang['%s']=" % language
        start = source.index(marker) + len(marker)
        body = source.rstrip().rstrip(";")[start:]
        texts = json.loads(body)
        if json.dumps(texts, ensure_ascii=False, separators=(",", ":")) != body:
            print("%s: does not read back as written; left alone" % path)
            return 1

        changed = 0
        for entry in entries:
            node = texts
            for key in entry["key"][:-1]:
                node = node.get(key) if isinstance(node, dict) else None
            last = entry["key"][-1]
            label = language + ": " + ".".join(entry["key"])
            if not isinstance(node, dict) or last not in node:
                print(label + ": missing in the build")
                failed = True
            elif node[last] == entry["to"]:
                pass
            elif node[last] == entry["from"]:
                node[last] = entry["to"]
                changed += 1
            else:
                print(label + ": the build says %s" % json.dumps(node[last], ensure_ascii=False))
                failed = True

        with open(path, "w", encoding="utf-8", newline="") as handle:
            handle.write(source[:start] + json.dumps(texts, ensure_ascii=False, separators=(",", ":")) + ";")
        print("%s: %d of %d house texts written" % (path, changed, len(entries)))

    return 1 if failed else 0


if __name__ == "__main__":
    if len(sys.argv) != 3:
        print("Usage: python3 apply_house_texts.py <built package dir> <house-texts.json>")
        sys.exit(2)
    sys.exit(main(sys.argv[1], sys.argv[2]))
