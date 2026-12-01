/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cuts one plugin out of a built CKEditor 4 ckeditor.js and writes it as a
 * plugin.js the builder can take as a source plugin. It made
 * .github/ckeditor/imageresizerowandcolumn/plugin.js from the 4.20.0 build the
 * package shipped: that add-on's only download (download.ckeditor.com) no
 * longer answers. The cut works on the online builder's output; a build made
 * by ckbuilder 2.4.3 wraps the plugin differently.
 *
 * The builder wraps a plugin that has helpers of its own in an immediately
 * invoked function, so the cut is the nearest "(function(){" before the
 * plugin's CKEDITOR.plugins.add(...) up to the first "})();" after it that
 * parses as a whole. The run stops when the plugin is missing, named twice,
 * or no such wrapper parses.
 *
 * Usage: node cut_plugin.js <ckeditor.js> <plugin name> <out plugin.js>
 */
'use strict';

const fs = require('fs');

const [source, name, out] = process.argv.slice(2);
if (!source || !name || !out) {
    console.error('Usage: node cut_plugin.js <ckeditor.js> <plugin name> <out plugin.js>');
    process.exit(2);
}

const text = fs.readFileSync(source, 'utf8');
const marker = 'CKEDITOR.plugins.add("' + name + '"';
const at = text.indexOf(marker);
if (at < 0 || text.indexOf(marker, at + 1) >= 0) {
    console.error(name + ': found ' + (at < 0 ? 'nowhere' : 'twice') + ' in ' + source);
    process.exit(1);
}

const end = text.indexOf('})();', at);
let start = at;
let code = null;
for (let tries = 0; tries < 40 && end >= 0; tries++) {
    start = text.lastIndexOf('(function(){', start - 1);
    if (start < 0) {
        break;
    }
    const candidate = text.slice(start, end + 5);
    try {
        // Parsed only, never run.
        new Function(candidate);
        code = candidate;
        break;
    } catch (e) {
        // A wrapper that opens inside another one: try the one before it.
    }
}
if (code === null) {
    console.error(name + ': no wrapper around the plugin parses in ' + source);
    process.exit(1);
}

fs.writeFileSync(out, code + '\n');
console.log(name + ': ' + code.length + ' bytes cut from ' + source);
