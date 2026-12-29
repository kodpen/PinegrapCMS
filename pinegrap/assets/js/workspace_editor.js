/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the writing box of a channel, and the windows that design a
 * table, a checklist or a block of code for it.
 *
 * The box stays a chat box: one field, Enter sends, Shift+Enter starts a new
 * line. What it knows about formatting shows only when asked for: select a
 * few words and a small bar offers bold, italic, strikethrough, highlight,
 * code and a link; double-click a link to change or remove it. People and
 * records picked with @ and # sit in the text as chips, and a table, a
 * checklist or a block of code sits in it as a card that opens its window
 * again when clicked.
 *
 * Messages are still stored as the light markup the server draws
 * (includes/workspace/render.php): **bold**, _italic_, ~~struck~~,
 * ==highlighted==, `code`, [text](address), tables with pipes, "- [ ]"
 * items, ``` fences, and tags as <@user:12> / <#order:1045>. This file turns the box into that text and back.
 *
 * The marks are made here on the nodes themselves (format()), never with
 * document.execCommand(), and the rows of tools under a box (the channel's,
 * a note's, a task's) are built here from the names of their tools
 * (toolbar()), so every box formats, undoes and labels its buttons alike.
 *
 * assets/js/workspace.js asks for the box through window.PGWsEditor; every
 * text comes from the #ws-config block.
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var configNode = document.getElementById('ws-config');
    var CFG = {};

    try {
        CFG = JSON.parse((configNode && configNode.textContent) || '{}');
    } catch (error) {
        CFG = {};
    }

    var S = CFG.strings || {};
    var OBJECT = '￼';

    // Templates and function names for sums (includes/workspace/calc.php).
    var CALC = CFG.calc || {};

    // One reading of a calculation or a table (ws_calc), through the page's
    // renewal of a stale form token (window.pgTokenFetch, backend.src.js);
    // a page without the panel's scripts sends the token it was drawn with.
    function calcAsk(fields) {
        if (window.pgTokenFetch) {
            return window.pgTokenFetch(Object.assign({ action: 'ws_calc' }, fields));
        }

        return fetch(CFG.api_url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ action: 'ws_calc', token: CFG.token }, fields))
        }).then(function (response) {
            return response.json();
        });
    }

    // How many steps back Ctrl+Z goes in a writing box.
    var HISTORY_MAX = 100;

    // ── Small helpers ──────────────────────────────────────────────────

    function t(key) {
        var text = Object.prototype.hasOwnProperty.call(S, key) ? String(S[key]) : key;
        var values = Array.prototype.slice.call(arguments, 1);

        values.forEach(function (value, index) {
            text = text.split('{' + (index + 1) + '}').join(String(value));
            // {s1}: the English plural's ending beside the count {1}.
            text = text.split('{s' + (index + 1) + '}').join((String(value) === '1') ? '' : 's');
        });

        return text;
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if ((text !== undefined) && (text !== null) && (text !== '')) {
            node.textContent = String(text);
        }

        return node;
    }

    function icon(name, extra) {
        var node = el('i', 'bi ' + name + (extra ? ' ' + extra : ''));
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    function button(className, label, iconName, title) {
        var node = el('button', className);
        node.type = 'button';

        if (iconName) {
            // A button of the look's recipes (.pg-button, .pg-icon-button) spaces
            // its icon with its own gap; an older one with a margin.
            node.appendChild(icon(iconName, (label && !/(^| )pg-/.test(className)) ? 'me-1' : ''));
        }

        if (label) {
            node.appendChild(document.createTextNode(label));
        }

        if (title) {
            node.title = title;
            node.setAttribute('aria-label', title);
        }

        return node;
    }

    function touchScreen() {
        return !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
    }

    // A field of a tip or of a block's window: full size (16px) on a touch
    // screen, where iOS Safari zooms the page in on a smaller field taking
    // the focus and leaves it zoomed; the small one under a mouse.
    function tipFieldClass(touch) {
        return touch ? 'pg-input ws-tip-touch' : 'pg-input pg-input-sm';
    }

    // The browser's own editing commands, for what behaves as typing does
    // (text, a line break, a chip or a card at the caret): the caret lands
    // where the browser puts it after typing. Marks never come this way.
    function command(name, value) {
        try {
            return document.execCommand(name, false, (value === undefined) ? null : value);
        } catch (error) {
            return false;
        }
    }

    // Web and mail addresses only; a bare domain gets https:// in front.
    function cleanUrl(value) {
        var url = String(value || '').trim();

        if (url === '') {
            return '';
        }

        if (/^mailto:[^\s]+@[^\s]+$/i.test(url)) {
            return url;
        }

        if (/^[^\s@\/]+@[^\s@\/]+\.[a-z]{2,}$/i.test(url)) {
            return 'mailto:' + url;
        }

        if (!/^https?:\/\//i.test(url)) {
            if (!/^[a-z0-9.-]+\.[a-z]{2,}([\/?#].*)?$/i.test(url)) {
                return '';
            }

            url = 'https://' + url;
        }

        return /^https?:\/\/[^\s<>"']+$/i.test(url) ? urlParens(url) : '';
    }

    // An address with its brackets written as %28 and %29, the same address
    // to a browser: the markup's [text](address) ends at the first ")" on
    // the server and in the box (ws_text_address_char('()')), so a page like
    // .../wiki/Mercury_(planet) would leave "[text](" on screen.
    function urlParens(url) {
        return String(url).replace(/\(/g, '%28').replace(/\)/g, '%29');
    }

    // ── Markup → nodes ─────────────────────────────────────────────────

    var TOKEN = /<([@#])([a-z_]+):([0-9]{1,10})>/g;

    // The names of the tags the boxes of this page were given, token → name:
    // a card (a checklist, a table) keeps its text as markup, and its summary
    // and its window name the tags in it from here.
    var tagNames = {};

    // A tag's words: its name behind the sigil, the tag itself when nothing
    // named it. A message pointed at reads as the channel draws it ("Message
    // #5"), without a sigil in front.
    function tagWords(token, shown) {
        var sigil = token.charAt(1);

        if (shown && shown !== token) {
            tagNames[token] = shown;
        } else {
            shown = tagNames[token] || '';
        }

        return ((token.slice(2, 10) === 'message:') && shown) || ((String(shown || '').charAt(0) === sigil) ? shown : sigil + (shown || token));
    }

    function chipNode(token, shown, iconName) {
        var type = token.slice(2, token.indexOf(':'));
        var chip = el('span', 'ws-chip ws-rich-chip ws-chip-' + type);

        chip.contentEditable = 'false';
        chip.setAttribute('data-token', token);

        if (iconName) {
            chip.appendChild(icon(iconName));
        }

        chip.appendChild(document.createTextNode(tagWords(token, shown)));

        return chip;
    }

    // The message pasted words point at: its tag <#message:N>, or the
    // address Copy link gives (this site's workspace page with message=).
    // The id, 0 for anything else. Pure
    // (tests/workspace_message_ref_js_test.php).
    function pastedMessageRef(text, workspaceUrl, origin) {
        var words = String(text || '').trim();
        var token = /^<#message:([0-9]{1,10})>$/.exec(words);

        if (token) {
            return parseInt(token[1], 10);
        }

        if (!workspaceUrl || !/^https?:\/\/\S+$/i.test(words)) {
            return 0;
        }

        var url;
        var home;

        try {
            url = new URL(words);
            home = new URL(workspaceUrl, origin);
        } catch (error) {
            return 0;
        }

        if ((url.origin !== home.origin) || (url.pathname !== home.pathname)) {
            return 0;
        }

        var id = url.searchParams.get('message') || '';

        return /^[0-9]{1,10}$/.test(id) ? parseInt(id, 10) : 0;
    }

    // One line of text as nodes: tags, code, links, emphasis.
    //
    // A link's words hold no ], or square brackets in pairs
    // ([New_Image[1].mp4](address)): the shape of pg_markdown_words_nested()
    // (includes/fn/markdown.php).
    //
    // An address ends where a quote, an angle bracket or an apostrophe
    // starts, as ws_text_address_char() reads it on the server: a Turkish
    // suffix (kodpen.com'da) is never part of the link.
    //
    // A highlight is the server's pair rule, (?<!=)==(?=\S)([^=\n]{1,300}?)
    // (?<=\S)==(?!=): its words hold no =, so the first = after them closes
    // it. The sign before it is a group of its own rather than a lookbehind,
    // which older browsers cannot read (a syntax error stops the whole
    // bundle); the start of what is left of the line is never after a =.
    function inlineNodes(text, labels, parent) {
        var pattern = /(<[@#][a-z_]+:[0-9]{1,10}>)|`([^`\n]{1,300})`|\[([^\]\n]{1,300}|[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}\](?!\()[^[\]\n]{0,300}){0,4}\](?!\()[^[\]\n]{0,300}){1,5})\]\(((?:https?:\/\/|mailto:)[^\s()<>"']{1,1000})\)|\*\*([^*\n]{1,300})\*\*|~~([^~\n]{1,300})~~|(^|[^\p{L}\p{N}_])_([^_\n]{1,300}?)_(?![\p{L}\p{N}_])|(^|[^=])==([^=\s](?:[^=\n]{0,298}[^=\s])?)==(?!=)/u;
        var rest = String(text || '');
        var guard = 0;

        while (rest !== '' && guard++ < 2000) {
            var match = pattern.exec(rest);

            if (!match) {
                parent.appendChild(document.createTextNode(rest));
                break;
            }

            var lead = (match[7] !== undefined) ? match[7] : ((match[9] !== undefined) ? match[9] : '');
            var before = rest.slice(0, match.index) + lead;

            if (before !== '') {
                parent.appendChild(document.createTextNode(before));
            }

            if (match[1]) {
                parent.appendChild(chipNode(match[1], (labels || {})[match[1]] || match[1], ''));
            } else if (match[2] !== undefined) {
                parent.appendChild(el('code', '', match[2]));
            } else if (match[3] !== undefined) {
                var link = el('a');
                link.href = match[4];
                inlineNodes(match[3], labels, link);
                parent.appendChild(link);
            } else if (match[5] !== undefined) {
                var strong = el('b');
                inlineNodes(match[5], labels, strong);
                parent.appendChild(strong);
            } else if (match[6] !== undefined) {
                var struck = el('s');
                inlineNodes(match[6], labels, struck);
                parent.appendChild(struck);
            } else if (match[10] !== undefined) {
                var marked = el('mark');
                inlineNodes(match[10], labels, marked);
                parent.appendChild(marked);
            } else {
                var italic = el('i');
                inlineNodes(match[8], labels, italic);
                parent.appendChild(italic);
            }

            rest = rest.slice(match.index + match[0].length);
        }

        return parent;
    }

    // The opening line of a fenced block, read as CommonMark reads a fence
    // (the twin of ws_code_fence_parts(), includes/workspace/render.php):
    // three or more backticks or tildes, then an info string whose first
    // word is the language; a backtick fence's info string holds no backtick.
    var CALC_LANGUAGES = ['hesap', 'calc', 'math'];

    function fenceParts(line) {
        var match = /^\s*(`{3,}|~{3,})[ \t]*([^\r\n]*?)\s*$/.exec(line || '');

        if (!match || (match[1].charAt(0) === '`' && match[2].indexOf('`') !== -1)) {
            return null;
        }

        return { mark: match[1], words: match[2].split(/[ \t]+/) };
    }

    // Its language ('' for none), or null when the line opens nothing.
    function fenceOpen(line) {
        var parts = fenceParts(line);

        return parts ? parts.words[0].slice(0, 40) : null;
    }

    // The settings after the language (```hesap ondalık=2).
    function fenceInfo(line) {
        var parts = fenceParts(line);

        return parts ? parts.words.slice(1).join(' ').slice(0, 80) : '';
    }

    // Does this line close the block opened by its opening line: the same
    // sign alone, at least as long?
    function fenceClose(line, open) {
        var parts = fenceParts(open || '```');
        var mark = parts ? parts.mark : '```';

        return new RegExp('^\\s*\\' + mark.charAt(0) + '{' + mark.length + ',}\\s*$').test(line || '');
    }

    // A table cell is a formula when it starts with =, unless it starts with
    // a highlight (==x==, the pair rule of inlineNodes()): the twin of
    // ws_calc_is_formula() (includes/workspace/calc.php).
    function isFormula(value) {
        var text = String((value === undefined || value === null) ? '' : value).trim();

        return (text.charAt(0) === '=') && !/^==[^=\s](?:[^=\n]{0,298}[^=\s])?==(?!=)/.test(text);
    }

    function tableRow(line) {
        return /^\s*\|.*\|\s*$/.test(line);
    }

    function tableAlignments(line) {
        if (!/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/.test(line) || line.indexOf('-') === -1) {
            return null;
        }

        return tableCells(line).map(function (cell) {
            var left = cell.charAt(0) === ':';
            var right = cell.charAt(cell.length - 1) === ':';

            return (left && right) ? 'center' : (right ? 'right' : (left ? 'left' : ''));
        });
    }

    function tableCells(line) {
        var inner = String(line).trim().replace(/^\|/, '').replace(/(^|[^\\])\|$/, '$1');
        var cells = [];
        var current = '';

        for (var i = 0; i < inner.length; i++) {
            if (inner.charAt(i) === '\\' && inner.charAt(i + 1) === '|') {
                current += '|';
                i++;
            } else if (inner.charAt(i) === '|') {
                cells.push(current.trim());
                current = '';
            } else {
                current += inner.charAt(i);
            }
        }

        cells.push(current.trim());

        return cells;
    }

    var CHECK = /^\s*[-*]\s\[( |x|X)\]\s+(.+)$/;

    // A block may carry a title: a line "::: Title" right above it
    // (includes/workspace/blocks.php). The title goes with the block's card.
    var TITLE = /^\s*:::\s+(\S.*)$/;

    function startsBlock(lines, index) {
        var line = lines[index];

        if (line === undefined) {
            return false;
        }

        return (fenceOpen(line) !== null) || (tableRow(line) && (index + 1) < lines.length && !!tableAlignments(lines[index + 1])) || CHECK.test(line);
    }

    function titleSplit(markup) {
        var text = String(markup || '');
        var lines = text.split('\n');
        var match = TITLE.exec(lines[0] || '');

        return (match && lines.length > 1) ? { title: match[1].trim(), markup: lines.slice(1).join('\n') } : { title: '', markup: text };
    }

    // The title field at the head of a block's window, and the answer that
    // puts the title back above the block. A window whose head carries the
    // title as its name keeps it with set() and draws no field.
    function titled(markup, done) {
        var parts = (typeof markup === 'string') ? titleSplit(markup) : { title: '', markup: markup };
        var field = null;

        return {
            markup: parts.markup,
            title: parts.title,
            attach: function (win) {
                var wrap = el('div', 'ws-block-title-field mb-3');
                var label = el('label', 'pg-field-label', t('block_title'));

                field = el('input', tipFieldClass(touchScreen()));
                field.maxLength = 160;
                field.value = parts.title;
                field.placeholder = t('block_title_help');
                // A narrow window cuts the help: the tooltip holds it whole.
                field.title = t('block_title_help');
                field.id = 'ws-block-title-' + Date.now();
                label.htmlFor = field.id;
                wrap.appendChild(label);
                wrap.appendChild(field);
                win.body.insertBefore(wrap, win.body.firstChild);
                win.titleField = field;
            },
            set: function (title) {
                parts.title = String(title || '').slice(0, 160);
            },
            value: function () {
                return field ? field.value : parts.title;
            },
            done: function (result) {
                var title = (field ? field.value : parts.title).replace(/\s+/g, ' ').trim();

                done((result === '' || !title) ? result : '::: ' + title + '\n' + result);
            }
        };
    }

    // Lists and quotes: blocks of the box (<ul>, <ol>, <blockquote> straight
    // in it), an item a line (<li>, a <div> in a quote). One level: an item
    // holds no list. An item read from a stored text keeps the mark it was
    // written with (data-ws-mark), so a line nobody touched is written back
    // as it was ("* " stays "* ", its indentation stays).
    var LISTS = {
        bullet: { tool: 'bullets', tag: 'UL', item: 'LI', className: 'ws-list', mark: '- ' },
        number: { tool: 'numbers', tag: 'OL', item: 'LI', className: 'ws-list', mark: '1. ' },
        quote: { tool: 'quote', tag: 'BLOCKQUOTE', item: 'DIV', className: 'ws-quote', mark: '> ' }
    };

    // One line as an item of a list or a line of a quote, or null: the twin
    // of ws_list_line() (includes/workspace/render.php). mark is the line
    // up to its words, words the rest as written. [^\n] and the explicit
    // white space stand for PCRE's "." and "\S", which JavaScript reads
    // wider.
    function listLine(line) {
        var text = String(line || '');
        var rtrim = function (words) { return words.replace(/[ \t\n\r\0\x0B]+$/, ''); };
        var shape = function (kind, number, indent, words) {
            return { kind: kind, number: number, indent: indent.length, text: rtrim(words), mark: text.slice(0, text.length - words.length), words: words };
        };
        var match = /^([ \t]*)>(?:[ \t]+([^\n]*))?$/.exec(text);

        if (match) {
            return shape('quote', 0, match[1], match[2] || '');
        }

        if (/^[ \t]*[-*][ \t]\[[ xX]\](?:[ \t]|$)/.test(text) || /^[ \t]*([-*_])(?:[ \t]*\1){2,}[ \t]*$/.test(text)) {
            return null;
        }

        match = /^([ \t]*)[-*][ \t]+([^ \t\n\x0B\f\r][^\n]*)$/.exec(text);

        if (match) {
            return shape('bullet', 0, match[1], match[2]);
        }

        match = /^([ \t]*)([1-9][0-9]{0,2})\.[ \t]+([^ \t\n\x0B\f\r][^\n]*)$/.exec(text);

        return match ? shape('number', parseInt(match[2], 10), match[1], match[3]) : null;
    }

    // Autoformat: the list a line's words before the caret open once a space
    // ends them: "- " or "* " a bullet, "1. " a number, "> " a quote; null
    // for any other line. Only an unindented first item: an indent or a
    // number other than 1 makes a list the server draws as text.
    function autoList(line) {
        var match = /^([-*]|1\.|>)[  ]$/.exec(String(line || ''));

        if (!match) {
            return null;
        }

        return (match[1] === '>') ? 'quote' : ((match[1] === '1.') ? 'number' : 'bullet');
    }

    // A note's heading, "# " to "### " at the very start of a line, as
    // { level, text }, or null; a rule, a line of three dashes or more. The
    // twins of ws_heading_line() and ws_rule_line() (includes/workspace/
    // render.php); only a box with options.headings (a note's) reads them.
    function headingLine(line) {
        var match = /^(#{1,3})[ \t]+([^ \t\n\x0B\f\r][^\n]*)$/.exec(String(line || ''));

        return match ? { level: match[1].length, text: match[2].replace(/[ \t\n\r\0\x0B]+$/, '') } : null;
    }

    function ruleLine(line) {
        return /^[ \t]*-{3,}[ \t]*$/.test(String(line || ''));
    }

    // Autoformat: the heading level "# ", "## " or "### " alone on a line
    // opens once its space is typed, or 0.
    function autoHeading(line) {
        var match = /^(#{1,3})[ \u00a0]$/.exec(String(line || ''));

        return match ? match[1].length : 0;
    }

    // Autoformat: the highlight a line's words before the caret have just
    // closed, as { length, words } (length: the pair with its signs), or
    // null. The pairs are read from the line's start as inlineNodes() reads
    // them, so only a pair the server draws becomes a mark: in "==a==b=="
    // the first pair is the highlight and the "==" typed last stays text.
    // next: the character after the caret; a third "=" makes no pair.
    function autoMark(line, next) {
        var text = String(line || '');
        var pattern = /(^|[^=])==([^=\s](?:[^=\n]{0,298}[^=\s])?)==(?!=)/g;
        var match;
        var last = null;

        if (next === '=') {
            return null;
        }

        while ((match = pattern.exec(text)) !== null) {
            last = match;
        }

        if (!last || (last.index + last[0].length !== text.length)) {
            return null;
        }

        return { length: last[0].length - last[1].length, words: last[2] };
    }

    // Whether autoformat is on for the viewer: on unless they turned it off
    // in the shortcut sheet, kept in this browser as the other Workspace
    // view choices are.
    var AUTOFORMAT_KEY = 'ws-autoformat';
    var autoformatHeld = null;

    function autoformatOn() {
        if (autoformatHeld !== null) {
            return autoformatHeld;
        }

        try {
            return window.localStorage.getItem(AUTOFORMAT_KEY) !== 'off';
        } catch (error) {
            return true;
        }
    }

    function autoformatSet(on) {
        autoformatHeld = !!on;

        try {
            if (on) {
                window.localStorage.removeItem(AUTOFORMAT_KEY);
            } else {
                window.localStorage.setItem(AUTOFORMAT_KEY, 'off');
            }
        } catch (error) {
            // Storage refused (a private window): the choice lasts this page.
        }
    }

    // Whether the viewer writes messages in the "Aa" expanded box (Enter a
    // new line, Ctrl+Enter sends): off unless they switched it on, kept in
    // this browser as autoformat is.
    var EXPANDED_KEY = 'ws-composer-expanded';
    var expandedHeld = null;

    function expandedOn() {
        if (expandedHeld !== null) {
            return expandedHeld;
        }

        try {
            return window.localStorage.getItem(EXPANDED_KEY) === 'on';
        } catch (error) {
            return false;
        }
    }

    function expandedSet(on) {
        expandedHeld = !!on;

        try {
            if (on) {
                window.localStorage.setItem(EXPANDED_KEY, 'on');
            } else {
                window.localStorage.removeItem(EXPANDED_KEY);
            }
        } catch (error) {
            // Storage refused (a private window): the choice lasts this page.
        }
    }

    // Whether Enter sends in a box that sends (onEnter), from the keys held
    // with it: in the expanded box only Ctrl+Enter (Cmd+Enter on a Mac)
    // sends and Enter is a new line; in the one-line box Enter sends,
    // Shift+Enter is a new line, and so is Enter on a touch screen.
    function enterSends(keys, expanded, touch) {
        if (keys.shiftKey) {
            return false;
        }

        if (expanded) {
            return !!(keys.ctrlKey || keys.metaKey);
        }

        return !touch;
    }

    // The lines of running text grouped into text and lists: the twin of
    // ws_text_blocks(). Only a shape that cannot have meant anything else is
    // a list; every other shape stays text, as the server draws it. lines:
    // each line, or null for one that ends a paragraph (a block's).
    function textBlocks(lines) {
        var out = [];
        var count = lines.length;
        var blank = function (line) { return (line === null) || (String(line).trim() === ''); };
        var text = function (index) {
            var last = out[out.length - 1];

            if (last && (last.kind === 'text')) {
                last.lines.push(index);
            } else {
                out.push({ kind: 'text', lines: [index] });
            }
        };
        var i = 0;

        while (i < count) {
            if (blank(lines[i])) {
                text(i++);
                continue;
            }

            var end = i;

            while ((end + 1 < count) && !blank(lines[end + 1])) {
                end++;
            }

            var first = null;
            var items = [];
            var k;

            for (k = i; (k <= end) && (first === null); k++) {
                if (listLine(lines[k])) {
                    first = k;
                }
            }

            if (first !== null) {
                var lead = listLine(lines[first]);

                for (k = first; k <= end; k++) {
                    var item = listLine(lines[k]);

                    if (!item || (item.kind !== lead.kind) || ((lead.kind !== 'quote') && (item.indent !== lead.indent))
                        || ((item.kind === 'number') && (item.number !== items.length + 1))) {
                        items = [];
                        break;
                    }

                    items.push(item);
                }

                if (((lead.kind === 'number') && (items.length < 2))
                    || ((lead.kind === 'quote') && (items.map(function (one) { return one.text; }).join('') === ''))) {
                    items = [];
                }
            }

            if (!items.length) {
                first = end + 1;
            }

            for (k = i; k < first; k++) {
                text(k);
            }

            if (items.length) {
                var at = [];

                for (k = first; k <= end; k++) {
                    at.push(k);
                }

                out.push({ kind: items[0].kind, lines: at, items: items });
            }

            i = end + 1;
        }

        return out;
    }

    // A list written back, an item a line. items: { mark, words }, words as
    // markup. An item keeps its mark; one the box made takes the mark of the
    // item before it (its indent too, which the server needs to see one
    // list), numbers are counted again from 1, an empty item is left out, a
    // line break in an item makes an item of its own. In a quote an empty
    // line stays between two lines with words.
    function listMarkup(kind, items) {
        var lines = [];
        var model = '';

        (items || []).forEach(function (item) {
            if (item.mark) {
                model = model || item.mark;
            }
        });

        model = model || LISTS[kind].mark;

        items.forEach(function (item) {
            var mark = item.mark || model;

            String(item.words).replace(/\n+$/, '').split('\n').forEach(function (words) {
                if (words.trim() === '') {
                    if (kind === 'quote') {
                        lines.push({ empty: item.mark || '>' });
                    }

                    return;
                }

                if (kind === 'number') {
                    var parts = /^([ \t]*)([0-9]+)\.([ \t]+)$/.exec(mark) || ['', '', '1', ' '];
                    var number = lines.length + 1;

                    mark = (parseInt(parts[2], 10) === number) ? mark : parts[1] + number + '.' + parts[3];
                }

                // A lone ">" read from a quote takes a space before words.
                lines.push(mark + (/[ \t]$/.test(mark) ? '' : ' ') + words);
                model = mark;
            });
        });

        while (lines.length && lines[0].empty) {
            lines.shift();
        }

        while (lines.length && lines[lines.length - 1].empty) {
            lines.pop();
        }

        return lines.map(function (line) { return line.empty || line; }).join('\n');
    }

    // A text split into lines of words and the blocks among them; the lines
    // of a list or a quote one block. headings: a note's text, whose
    // headings and rules are blocks too. media: a note box's reader of a line
    // linking only to a file of this site (Editor's mediaOf), which makes
    // that line a media card.
    function parseBlocks(markup, headings, media) {
        var lines = String(markup || '').replace(/\r\n?/g, '\n').split('\n');
        var out = [];

        for (var i = 0; i < lines.length; i++) {
            var line = lines[i];
            var heading = '';

            // A title right above a block goes with it.
            if (TITLE.test(line) && startsBlock(lines, i + 1)) {
                heading = line.trim() + '\n';
                i++;
                line = lines[i];
            }

            var language = fenceOpen(line);

            if (language !== null) {
                var code = [];
                var j = i + 1;

                while (j < lines.length && !fenceClose(lines[j], line)) {
                    code.push(lines[j]);
                    j++;
                }

                // Kept as written, so a ~~~ or ```` block, and the words
                // after its language, come back the same.
                out.push({ kind: 'code', markup: heading + line.trim() + '\n' + code.join('\n') + '\n' + ((j < lines.length) ? lines[j].trim() : fenceParts(line).mark) });
                i = j;
                continue;
            }

            if (tableRow(line) && (i + 1) < lines.length && tableAlignments(lines[i + 1])) {
                var rows = [line, lines[i + 1]];
                var k = i + 2;

                while (k < lines.length && tableRow(lines[k])) {
                    rows.push(lines[k]);
                    k++;
                }

                out.push({ kind: 'table', markup: heading + rows.join('\n') });
                i = k - 1;
                continue;
            }

            if (CHECK.test(line)) {
                var items = [];

                while (i < lines.length && CHECK.test(lines[i])) {
                    items.push(lines[i]);
                    i++;
                }

                i--;
                out.push({ kind: 'checklist', markup: heading + items.join('\n') });
                continue;
            }

            var head = headings ? headingLine(line) : null;

            if (head) {
                out.push({ kind: 'heading', level: head.level, markup: head.text });
                continue;
            }

            if (headings && ruleLine(line)) {
                out.push({ kind: 'rule', markup: '---' });
                continue;
            }

            if (media && media(line)) {
                out.push({ kind: 'media', markup: line.trim() });
                continue;
            }

            out.push({ kind: 'text', markup: line });
        }

        var lines = out.map(function (block) { return (block.kind === 'text') ? block.markup : null; });
        var grouped = [];

        textBlocks(lines).forEach(function (group) {
            if (group.kind === 'text') {
                group.lines.forEach(function (index) { grouped.push(out[index]); });
                return;
            }

            grouped.push({
                kind: 'list',
                list: group.kind,
                markup: group.lines.map(function (index) { return lines[index]; }).join('\n'),
                items: group.items
            });
        });

        return grouped;
    }

    // ── Pasted HTML → markup ───────────────────────────────────────────
    //
    // What another program puts on the clipboard as HTML (a page, Word,
    // Google Docs, a sheet) is read in a detached document and walked here:
    // only its words and the marks the box stores come over, written as the
    // stored markup, which the box then reads as it reads a saved text. No
    // element, attribute or style of the HTML reaches the box; a link keeps
    // only an http(s) or mailto address. The walk reads nodeType, nodeName,
    // nodeValue, childNodes and getAttribute() only, so a test can hand it
    // any tree.

    // Elements whose content is no words of the text: dropped whole.
    var PASTE_DROP = /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT|IFRAME|FRAME|FRAMESET|OBJECT|EMBED|HEAD|TITLE|META|LINK|BASE|SVG|MATH|CANVAS|AUDIO|VIDEO|IMG|PICTURE|SOURCE|INPUT|BUTTON|SELECT|TEXTAREA|OPTION)$/;

    // Elements that stand on lines of their own.
    var PASTE_BLOCKS = /^(P|DIV|H[1-6]|LI|BLOCKQUOTE|TR|TD|TH|CAPTION|THEAD|TBODY|TFOOT|SECTION|ARTICLE|ASIDE|HEADER|FOOTER|NAV|MAIN|ADDRESS|FIGURE|FIGCAPTION|DL|DT|DD|HR|BODY|HTML|CENTER|DETAILS|SUMMARY|FIELDSET|LEGEND|FORM)$/;

    // The addresses a link may keep: the link rule of inlineNodes().
    var PASTE_LINK = /^(?:https?:\/\/|mailto:)[^\s()<>"']{1,1000}$/;

    var PASTE_MARKS = ['bold', 'italic', 'strike', 'highlight'];

    // Elements whose background is the ground of what they hold, never a
    // highlight: the blocks, lists, tables, quotes and code blocks.
    var PASTE_GROUNDS = /^(P|DIV|H[1-6]|LI|BLOCKQUOTE|TR|TD|TH|CAPTION|THEAD|TBODY|TFOOT|SECTION|ARTICLE|ASIDE|HEADER|FOOTER|NAV|MAIN|ADDRESS|FIGURE|FIGCAPTION|DL|DT|DD|HR|BODY|HTML|CENTER|DETAILS|SUMMARY|FIELDSET|LEGEND|FORM|UL|OL|TABLE|PRE)$/;

    // Background colours that paint nothing: no highlight, no page colour.
    var PASTE_NO_COLOUR = ['transparent', 'none', 'inherit', 'initial', 'unset', 'white', 'window', '#fff', '#ffffff', 'rgb(255,255,255)', 'rgba(0,0,0,0)', 'rgba(255,255,255,1)'];

    // What an element's style attribute says of the marks: Google Docs marks
    // with font-weight and font-style on spans (its outer <b> says normal),
    // Word with mso-highlight, and Word's list paragraphs carry mso-list
    // (their bullet in a span of mso-list:Ignore). colour is the background
    // the element paints, '' for none: a browser's copy writes the computed
    // background on every span, so it is only a highlight where pasteMarks()
    // finds it on a run and not on what holds it.
    function pasteStyle(node) {
        var style = String((node.getAttribute && node.getAttribute('style')) || '').toLowerCase();
        var read = function (name) {
            var match = new RegExp('(?:^|;)\\s*' + name + '\\s*:\\s*([^;]+)').exec(style);

            return match ? match[1].trim() : '';
        };
        var weight = read('font-weight');
        var slant = read('font-style');
        var space = read('white-space');
        var list = read('mso-list');
        var colour = (read('background-color') || read('background')).replace(/\s*([(),])\s*/g, '$1').split(/\s+/)[0];
        var marker = read('mso-highlight');

        return {
            bold: /^(bold|bolder|[6-9]00)$/.test(weight) ? true : (/^(normal|lighter|[1-5]00)$/.test(weight) ? false : null),
            italic: /^(italic|oblique)/.test(slant) ? true : ((slant === 'normal') ? false : null),
            strike: /line-through/.test(read('text-decoration') + ' ' + read('text-decoration-line')),
            highlight: !!marker && marker !== 'none',
            colour: (/^(#|rgb|hsl|[a-z]+$)/.test(colour) && PASTE_NO_COLOUR.indexOf(colour) === -1) ? colour : '',
            keep: space ? /^pre/.test(space) : null,
            ignore: list === 'ignore',
            list: !!list && list !== 'ignore'
        };
    }

    // The marks an element puts on what it holds; its style wins over its
    // tag (Google Docs' <b style="font-weight:normal"> holds the whole text).
    // A background colour is a highlight only on a run (an inline element)
    // whose colour differs from the ground it stands on: the colour of the
    // blocks around it, or the one the whole pasted piece shares (ctx.shared,
    // the page's own: a dark theme, a tinted card).
    function pasteMarks(name, style, ctx) {
        var next = { bold: ctx.bold, italic: ctx.italic, strike: ctx.strike, highlight: ctx.highlight, keep: ctx.keep, href: ctx.href, ground: ctx.ground || '', shared: ctx.shared || '' };
        var colour = style.colour || '';

        if (colour && name && !PASTE_GROUNDS.test(name)) {
            next.highlight = next.highlight || ((colour !== next.ground) && (colour !== next.shared));
        } else if (colour) {
            next.ground = colour;
        }

        if (/^(B|STRONG|H[1-6])$/.test(name)) {
            next.bold = true;
        }

        if (/^(I|EM|CITE|DFN|VAR)$/.test(name)) {
            next.italic = true;
        }

        next.bold = (style.bold === null) ? next.bold : style.bold;
        next.italic = (style.italic === null) ? next.italic : style.italic;
        next.strike = next.strike || style.strike || /^(S|STRIKE|DEL)$/.test(name);
        next.highlight = next.highlight || style.highlight || (name === 'MARK');
        next.keep = (style.keep === null) ? next.keep : style.keep;

        return next;
    }

    // The words of an element as written: white space kept, a <br> or a
    // block a new line (code, a Word list's bullet).
    function pasteWords(node) {
        if (node.nodeType === 3) {
            return String(node.nodeValue || '').replace(/ /g, ' ').replace(/\r\n?/g, '\n');
        }

        var name = (node.nodeType === 1) ? String(node.nodeName).toUpperCase() : '';

        if (!name || PASTE_DROP.test(name)) {
            return '';
        }

        if (name === 'BR') {
            return '\n';
        }

        var words = '';

        Array.prototype.forEach.call(node.childNodes || [], function (child) {
            words += pasteWords(child);
        });

        return (PASTE_BLOCKS.test(name) && words !== '' && words.slice(-1) !== '\n') ? words + '\n' : words;
    }

    // Runs side by side with the same marks and link written as one, then
    // each link around the marked words it holds.
    function pasteRunsMarkup(runs) {
        var merged = [];

        runs.forEach(function (run) {
            var last = merged[merged.length - 1];
            var same = !!last && !last.code && !run.code && (last.href === run.href) && PASTE_MARKS.every(function (key) { return last[key] === run[key]; });

            if (same) {
                last.text += run.text;
            } else {
                merged.push({ text: run.text, code: run.code, href: run.href, bold: run.bold, italic: run.italic, strike: run.strike, highlight: run.highlight });
            }
        });

        var out = '';
        var i = 0;

        while (i < merged.length) {
            var href = merged[i].href;
            var inner = '';

            for (; i < merged.length && merged[i].href === href; i++) {
                inner += pasteRunMarkup(merged[i]);
            }

            out += href ? pasteLink(inner, href) : inner;
        }

        return out;
    }

    // One run's words in its marks. A mark whose sign is in the words is
    // left off, as serializeNode() does for a highlight: the stored text
    // could not be read back.
    function pasteRunMarkup(run) {
        var text = run.text;

        if (run.code) {
            var core = text.trim();
            var lead = /^\s*/.exec(text)[0];

            if (core !== '' && core.length <= 300 && !/[`\n]/.test(core)) {
                return lead + '`' + core + '`' + text.slice(lead.length + core.length);
            }

            return text;
        }

        if (/^\s*$/.test(text)) {
            return text;
        }

        var signs = { highlight: ['=', '=='], strike: ['~', '~~'], italic: ['_', '_'], bold: ['*', '**'] };

        ['highlight', 'strike', 'italic', 'bold'].forEach(function (key) {
            if (run[key] && text.indexOf(signs[key][0]) === -1) {
                text = wrapLines(text, signs[key][1]);
            }
        });

        return text;
    }

    function pasteLink(inner, href) {
        var lead = /^\s*/.exec(inner)[0];
        var core = inner.replace(/\s+/g, ' ').trim();

        if (core === '' || core.length > 300 || /[[\]]/.test(core)) {
            return inner;
        }

        return lead + '[' + core + '](' + href + ')' + (/\s$/.test(inner) ? ' ' : '');
    }

    // The words gathered so far as lines. Runs of white space alone (the
    // gaps between the source's tags) make no line; a no-break space or a
    // <br> does (Word's empty paragraph).
    function pasteFlush(out) {
        var runs = out.runs;
        var keep = out.keep;

        out.runs = [];
        out.keep = false;

        if (!runs.some(function (run) { return run.solid; })) {
            return;
        }

        pasteRunsMarkup(runs).replace(/\n$/, '').split('\n').forEach(function (line) {
            out.lines.push(keep ? line.replace(/\s+$/, '') : line.trim());
        });

        out.wordList = null;
    }

    function pasteOut() {
        return { lines: [], runs: [], keep: false, wordList: null };
    }

    // The words of a part (an item, a cell) on one line.
    function pasteLine(nodes, ctx) {
        var sub = pasteOut();

        nodes.forEach(function (node) { pasteWalk(node, sub, ctx); });
        pasteFlush(sub);

        return sub.lines.join(' ').replace(/\s+/g, ' ').trim();
    }

    // The note heading level (1 to 3) of a pasted <h1>-<h6>: <h4> and below
    // are "###"; a heading of a box (ws-heading, drawn one level down by
    // headingNode()) keeps its own level.
    function pasteHeading(node, name) {
        var level = parseInt(name.charAt(1), 10);

        if ((level > 1) && /(^|\s)ws-heading(\s|$)/.test(String(node.getAttribute('class') || ''))) {
            level -= 1;
        }

        return Math.min(level, 3);
    }

    function pasteWalk(node, out, ctx) {
        if (node.nodeType === 3) {
            var raw = String(node.nodeValue || '');
            var text = raw.replace(/ /g, ' ');

            text = ctx.keep ? text.replace(/\r\n?/g, '\n') : text.replace(/\s+/g, ' ');

            if (text !== '') {
                out.runs.push({ text: text, solid: /[^\s]| /.test(raw), code: false, href: ctx.href, bold: ctx.bold, italic: ctx.italic, strike: ctx.strike, highlight: ctx.highlight });
                out.keep = out.keep || ctx.keep;
            }

            return;
        }

        var name = (node.nodeType === 1) ? String(node.nodeName).toUpperCase() : '';

        if (!name || PASTE_DROP.test(name)) {
            return;
        }

        var style = pasteStyle(node);

        if (style.ignore) {
            return;
        }

        if (name === 'BR') {
            out.runs.push({ text: '\n', solid: true, code: false, href: ctx.href, bold: false, italic: false, strike: false, highlight: false });
            return;
        }

        // Only a note's box has headings, and only its own lines: an item, a
        // quote or a cell walks into an output of its own, where a heading
        // stays a bold line.
        if (out.headings && /^H[1-6]$/.test(name)) {
            pasteFlush(out);

            var title = pasteLine(Array.prototype.slice.call(node.childNodes || []), pasteMarks('', style, ctx));

            if (title !== '') {
                out.lines.push('###'.slice(0, pasteHeading(node, name)) + ' ' + title);
            }

            return;
        }

        var inner = pasteMarks(name, style, ctx);
        var children = Array.prototype.slice.call(node.childNodes || []);

        if (name === 'A') {
            var href = urlParens(String(node.getAttribute('href') || '').trim());

            inner.href = PASTE_LINK.test(href) ? href : ctx.href;
        }

        if (/^(CODE|KBD|SAMP|TT)$/.test(name)) {
            var code = pasteWords(node).replace(/\s+/g, ' ');

            if (code !== '') {
                out.runs.push({ text: code, solid: /\S/.test(code), code: true, href: inner.href, bold: false, italic: false, strike: false, highlight: false });
            }

            return;
        }

        if (name === 'PRE') {
            pasteFlush(out);

            var lines = pasteWords(node).replace(/\n+$/, '').split('\n');

            if (lines.join('') !== '') {
                Array.prototype.push.apply(out.lines, lines.some(function (line) { return /^\s*```/.test(line); }) ? lines : ['```'].concat(lines, ['```']));
            }

            return;
        }

        if (name === 'UL' || name === 'OL') {
            pasteFlush(out);
            pasteItems(node, out, inner, { numbered: name === 'OL', count: 0 });
            return;
        }

        if (name === 'BLOCKQUOTE') {
            pasteFlush(out);

            var quote = pasteOut();

            children.forEach(function (child) { pasteWalk(child, quote, inner); });
            pasteFlush(quote);
            quote.lines.forEach(function (line) { out.lines.push(line === '' ? '>' : '> ' + line); });
            return;
        }

        if (name === 'TABLE') {
            pasteFlush(out);

            var table = pasteTableRows(pasteRows(node, inner));

            if (table !== '') {
                Array.prototype.push.apply(out.lines, table.split('\n'));
                return;
            }
        }

        // A Word list paragraph: its bullet tells a numbered list from a
        // bulleted one; paragraphs one after another make one list.
        if (style.list) {
            pasteFlush(out);

            var bullet = '';

            (function find(at) {
                Array.prototype.forEach.call(at.childNodes || [], function (child) {
                    if (!bullet && child.nodeType === 1) {
                        if (pasteStyle(child).ignore) {
                            bullet = pasteWords(child).trim() || ' ';
                        } else {
                            find(child);
                        }
                    }
                });
            })(node);

            var numbered = /^\(?[0-9A-Za-z]{1,3}[.)]/.test(bullet);
            var words = pasteLine(children, inner);
            var list = (out.wordList && out.wordList.numbered === numbered) ? out.wordList : { numbered: numbered, count: 0 };

            if (words !== '') {
                out.lines.push((numbered ? (++list.count) + '. ' : '- ') + words);
            }

            out.wordList = list;
            return;
        }

        if (name === 'LI') {
            pasteFlush(out);
            pasteItem(node, out, inner, { numbered: false, count: 0 });
            return;
        }

        var block = PASTE_BLOCKS.test(name);

        if (block) {
            pasteFlush(out);
        }

        children.forEach(function (child) { pasteWalk(child, out, inner); });

        if (block) {
            pasteFlush(out);
        }
    }

    // A list's items, one level: a list inside an item goes on as items of
    // the same list (the box keeps one level).
    function pasteItems(node, out, ctx, list) {
        Array.prototype.forEach.call(node.childNodes || [], function (child) {
            var name = (child.nodeType === 1) ? String(child.nodeName).toUpperCase() : '';

            if (name === 'LI') {
                pasteItem(child, out, pasteMarks(name, pasteStyle(child), ctx), list);
            } else if (name === 'UL' || name === 'OL') {
                pasteItems(child, out, ctx, list);
            }
        });
    }

    function pasteItem(item, out, ctx, list) {
        var check = pasteCheck(item);
        var part = [];
        var emit = function () {
            var words = pasteLine(part, ctx);

            part = [];

            if (words === '') {
                return;
            }

            if (check !== null) {
                out.lines.push('- [' + (check ? 'x' : ' ') + '] ' + words);
            } else {
                out.lines.push((list.numbered ? (++list.count) + '. ' : '- ') + words);
            }
        };

        Array.prototype.forEach.call(item.childNodes || [], function (child) {
            var name = (child.nodeType === 1) ? String(child.nodeName).toUpperCase() : '';

            if (name === 'UL' || name === 'OL') {
                emit();
                pasteItems(child, out, ctx, list);
            } else {
                part.push(child);
            }
        });

        emit();
    }

    // An item of a checklist: aria-checked on the item (Google Docs), or a
    // checkbox in it before any list inside it (GitHub, Notion, the web).
    // null for an ordinary item.
    function pasteCheck(item) {
        var aria = item.getAttribute('aria-checked');

        if (aria === 'true' || aria === 'false') {
            return aria === 'true';
        }

        var found = null;

        (function find(at) {
            Array.prototype.forEach.call(at.childNodes || [], function (child) {
                var name = (child.nodeType === 1) ? String(child.nodeName).toUpperCase() : '';

                if (found !== null || !name || name === 'UL' || name === 'OL') {
                    return;
                }

                if (name === 'INPUT' && String(child.getAttribute('type') || '').toLowerCase() === 'checkbox') {
                    found = child.getAttribute('checked') !== null;
                } else {
                    find(child);
                }
            });
        })(item);

        return found;
    }

    // The rows of a table, each a list of its cells' words.
    function pasteRows(table, ctx) {
        var rows = [];

        (function find(at) {
            Array.prototype.forEach.call(at.childNodes || [], function (child) {
                var name = (child.nodeType === 1) ? String(child.nodeName).toUpperCase() : '';

                if (name === 'TR') {
                    var cells = [];

                    Array.prototype.forEach.call(child.childNodes || [], function (cell) {
                        var kind = (cell.nodeType === 1) ? String(cell.nodeName).toUpperCase() : '';

                        if (kind === 'TD' || kind === 'TH') {
                            cells.push(pasteLine(Array.prototype.slice.call(cell.childNodes || []), pasteMarks(kind, pasteStyle(cell), ctx)));
                        }
                    });

                    rows.push(cells);
                } else if (/^(THEAD|TBODY|TFOOT)$/.test(name)) {
                    find(child);
                }
            });
        })(table);

        return rows;
    }

    // Rows of cells as the box's table, its first row the head; '' when it
    // is no table the table window can hold (a layout table of one column,
    // one row, or more than the window's 12 columns and 200 rows).
    function pasteTableRows(rows) {
        rows = rows.filter(function (row) { return row.some(function (cell) { return cell !== ''; }); });

        var width = rows.reduce(function (most, row) { return Math.max(most, row.length); }, 0);

        if (rows.length < 2 || rows.length > 201 || width < 2 || width > 12) {
            return '';
        }

        var line = function (cells) {
            var all = cells.slice();

            while (all.length < width) {
                all.push('');
            }

            return '| ' + all.map(function (cell) { return String(cell).replace(/\s+/g, ' ').trim().replace(/\|/g, '\\|'); }).join(' | ') + ' |';
        };
        var rule = [];

        while (rule.length < width) {
            rule.push('---');
        }

        return [line(rows[0]), '| ' + rule.join(' | ') + ' |'].concat(rows.slice(1).map(line)).join('\n');
    }

    // The background colour every word of a pasted piece stands on, '' when
    // the words differ (some on none, or on another colour): the page's own,
    // which a browser's copy writes on each span of a dark or tinted page.
    function pasteShared(root) {
        var seen = null;
        var mixed = false;

        (function walk(node, colour) {
            if (mixed) {
                return;
            }

            if (node.nodeType === 3) {
                if (/[^\s\u00a0]/.test(String(node.nodeValue || ''))) {
                    mixed = (seen !== null) && (seen !== colour);
                    seen = colour;
                }

                return;
            }

            var name = (node.nodeType === 1) ? String(node.nodeName).toUpperCase() : '';

            if (!name || PASTE_DROP.test(name)) {
                return;
            }

            var style = pasteStyle(node);

            if (style.ignore) {
                return;
            }

            Array.prototype.forEach.call(node.childNodes || [], function (child) {
                walk(child, style.colour || colour);
            });
        })(root, '');

        return (!mixed && seen) ? seen : '';
    }

    // A whole pasted document (its body) as the stored markup: empty lines
    // run together, an empty line after a list that words follow (the
    // server draws a list only where nothing follows it in its paragraph).
    function pasteMarkup(root, headings) {
        var out = pasteOut();

        out.headings = !!headings;

        pasteWalk(root, out, { bold: false, italic: false, strike: false, highlight: false, keep: false, href: '', ground: '', shared: pasteShared(root) });
        pasteFlush(out);

        var lines = [];
        var fence = '';

        out.lines.forEach(function (line) {
            var last = lines.length ? lines[lines.length - 1] : null;

            if (fence || (fenceOpen(line) !== null)) {
                fence = !fence ? line : (fenceClose(line, fence) ? '' : fence);
                lines.push(line);
                return;
            }

            if (line === '' && (last === null || last === '')) {
                return;
            }

            if (line !== '' && last && listLine(last) && !listLine(line)) {
                lines.push('');
            }

            lines.push(line);
        });

        while (lines.length && lines[lines.length - 1] === '') {
            lines.pop();
        }

        return lines.join('\n');
    }

    // A range copied from a sheet (Excel, Google Sheets, LibreOffice): rows
    // of tab-separated cells (a quoted cell read as one, tableClipboardRows()),
    // two rows at least, every row as wide; as the box's table, or '' for any
    // other text.
    function pasteSheet(text) {
        var rows = tableClipboardRows(text);
        var width = rows.length ? rows[0].length : 0;

        if (rows.length < 2 || width < 2 || rows.some(function (row) { return row.length !== width; })) {
            return '';
        }

        return pasteTableRows(rows);
    }

    // A pasted text that is one address alone, which links the words it is
    // pasted over; '' for any other text.
    function pastedUrl(text) {
        var url = urlParens(String(text || '').trim());

        return PASTE_LINK.test(url) ? url : '';
    }

    // The blocks of a stored text (parseBlocks()) as the box's nodes.
    function markupNodes(blocks, labels, removeLabel) {
        var fragment = document.createDocumentFragment();

        Object.keys(labels || {}).forEach(function (token) { tagWords(token, labels[token]); });

        blocks.forEach(function (block, index) {
            if (block.kind === 'text') {
                inlineNodes(block.markup, labels, fragment);

                if (index < blocks.length - 1) {
                    fragment.appendChild(el('br'));
                }
            } else if (block.kind === 'list') {
                // A list ends its line itself: no break after it.
                var list = el(LISTS[block.list].tag.toLowerCase(), LISTS[block.list].className);

                block.items.forEach(function (one) {
                    list.appendChild(fillEmpty(inlineNodes(one.words, labels, itemNode(block.list, one.mark))));
                });

                fragment.appendChild(list);
            } else if (block.kind === 'heading') {
                // A heading and a rule are lines of their own, ended by a
                // break as a card is.
                fragment.appendChild(inlineNodes(block.markup, labels, headingNode(block.level)));
                fragment.appendChild(el('br'));
            } else if (block.kind === 'rule') {
                fragment.appendChild(el('hr', 'ws-rule'));
                fragment.appendChild(el('br'));
            } else {
                fragment.appendChild(blockNode(block.kind, block.markup, removeLabel));
                fragment.appendChild(el('br'));
            }
        });

        return fragment;
    }

    // ── Nodes → markup ─────────────────────────────────────────────────

    var BLOCKS = /^(DIV|P|LI|UL|OL|H[1-6]|BLOCKQUOTE|PRE|TABLE|TR|HR)$/;

    // A note's heading in the box: "#" an <h2>, "##" an <h3>, "###" an <h4>,
    // as ws_heading_html() draws them.
    function headingNode(level) {
        return el('h' + (level + 1), 'ws-heading h' + (level + 3));
    }

    // The level (1 to 3) of a heading of the box, or 0.
    function headingLevel(node) {
        return (node && (node.nodeType === 1) && /^H[234]$/.test(node.tagName) && node.classList.contains('ws-heading')) ? parseInt(node.tagName.charAt(1), 10) - 1 : 0;
    }

    // A heading or a rule: a line of its own, which ends itself.
    function lineBlock(node) {
        return !!headingLevel(node) || (!!node && (node.nodeType === 1) && (node.tagName === 'HR'));
    }

    // The length of words once the server has escaped them (h()), which its
    // 300-character limits of a mark, a code and a link's words count.
    function escapedLength(text) {
        return String(text).replace(/&/g, '&amp;').replace(/[<>]/g, '&lt;').replace(/["']/g, '&quot;').length;
    }

    // The words of an element as markup. Emphasis wraps each line on its
    // own, since the markup does not carry it across a line break, and each
    // run between tags on its own: the server draws a tag apart from the
    // words around it (ws_render_inline()), so signs around one would show
    // as characters. A run longer than the server reads stays without them.
    // close: the closing signs when they differ from the opening ones.
    function wrapLines(text, mark, close) {
        var end = (close === undefined) ? mark : close;

        return text.split('\n').map(function (line) {
            return line.split(/(<[@#][a-z_]+:[0-9]{1,10}>)/).map(function (piece, index) {
                var lead = /^\s*/.exec(piece)[0];
                var trail = /\s*$/.exec(piece.slice(lead.length))[0];
                var core = piece.slice(lead.length, piece.length - trail.length);

                return ((index % 2 === 1) || (core === '') || (escapedLength(core) > 300)) ? piece : lead + mark + core + end + trail;
            }).join('');
        }).join('\n');
    }

    // A mark's words with its signs, or without them when its own sign is in
    // the words: "**5*3**" or "_snake_case_" cannot be read back as one mark
    // and would show its signs as characters.
    function markWords(inner, mark) {
        return (inner.indexOf(mark.charAt(0)) === -1) ? wrapLines(inner, mark) : inner;
    }

    // Whether an italic's underscores can stand around its words: the server
    // reads them only with no letter, figure or underscore touching them
    // outside (un_believ_able stays text). sofar: what its parent has
    // written before it; the next node's markup gives the character after.
    function italicFits(node, sofar, inner, singleLine) {
        var word = /[\p{L}\p{N}_]/u;

        if (inner.indexOf('_') !== -1) {
            return false;
        }

        if (/^\S/.test(inner) && word.test(sofar.slice(-1))) {
            return false;
        }

        if (!/\S$/.test(inner)) {
            return true;
        }

        var next = node.nextSibling;

        while (next && (((next.nodeType === 3) && (next.nodeValue.replace(/\u200b/g, '') === '')) || ((next.nodeType === 1) && next.hasAttribute('data-ws-skip')))) {
            next = next.nextSibling;
        }

        return !next || !word.test(serializeNode(next, sofar + inner, singleLine).charAt(0));
    }

    function serializeChildren(node, singleLine) {
        var out = '';

        Array.prototype.forEach.call(node.childNodes, function (child) {
            out += serializeNode(child, out, singleLine);
        });

        return out;
    }

    function serializeNode(node, sofar, singleLine) {
        if (node.nodeType === 3) {
            return node.nodeValue.replace(/ /g, ' ').replace(/​/g, '');
        }

        if (node.nodeType !== 1) {
            return '';
        }

        // Shown beside the text, not part of it: the result of a line.
        if (node.hasAttribute('data-ws-skip')) {
            return '';
        }

        if (node.hasAttribute('data-token')) {
            return node.getAttribute('data-token');
        }

        if (node.classList.contains('ws-rich-block')) {
            var block = node.getAttribute('data-markup') || '';
            var lead = (sofar === '' || /\n$/.test(sofar)) ? '' : '\n';

            return singleLine ? '' : lead + block + '\n';
        }

        var kind = listKind(node);

        if (kind && !singleLine) {
            var items = Array.prototype.map.call(node.childNodes, function (item) {
                return { mark: (item.nodeType === 1) ? (item.getAttribute('data-ws-mark') || '') : '', words: serializeNode(item, '', false) };
            });
            var written = listMarkup(kind, items);
            var start = (sofar === '' || /\n$/.test(sofar)) ? '' : '\n';

            // Words straight after a list would end it on the server, which
            // draws a list only where nothing follows it in its paragraph:
            // an empty line keeps it one.
            return (written === '') ? start : start + written + '\n' + (wordsAfter(node) ? '\n' : '');
        }

        var tag = node.tagName;
        var level = headingLevel(node);

        // A heading's words stay on its one line; an empty one is an empty line.
        if ((level || (tag === 'HR')) && !singleLine) {
            var own = (sofar === '' || /\n$/.test(sofar)) ? '' : '\n';
            var said = level ? serializeChildren(node, false).replace(/\s*\n\s*/g, ' ').trim() : '';

            return own + ((tag === 'HR') ? '---' : (said ? new Array(level + 1).join('#') + ' ' + said : '')) + '\n';
        }

        if (tag === 'BR') {
            // The line break after a card, a heading or a rule ends its own
            // line, which it already did.
            var previous = node.previousSibling;

            while (previous && previous.nodeType === 3 && previous.nodeValue.replace(/[\u200b]/g, '') === '') {
                previous = previous.previousSibling;
            }

            if (!singleLine && previous && previous.nodeType === 1 && (previous.classList.contains('ws-rich-block') || lineBlock(previous))) {
                return '';
            }

            return singleLine ? ' ' : '\n';
        }

        var inner = serializeChildren(node, singleLine);

        if (tag === 'B' || tag === 'STRONG') {
            return markWords(inner, '**');
        }

        if (tag === 'I' || tag === 'EM') {
            return italicFits(node, sofar, inner, singleLine) ? wrapLines(inner, '_') : inner;
        }

        if (tag === 'S' || tag === 'STRIKE' || tag === 'DEL') {
            return markWords(inner, '~~');
        }

        if (tag === 'MARK') {
            return markWords(inner, '==');
        }

        // Spaces at either end stay outside the marks, as with emphasis.
        if (tag === 'CODE') {
            var code = (node.textContent || '').replace(/[\n\u00a0]/g, ' ').replace(/\u200b/g, '').replace(/`/g, '\'');
            var codeCore = code.trim();

            return ((codeCore === '') || (escapedLength(codeCore) > 300)) ? code : /^\s*/.exec(code)[0] + '`' + codeCore + '`' + /\s*$/.exec(code)[0];
        }

        // A code inside a link's words ends the link on the server, which
        // sets code aside first: its words stay in the link without the code.
        if (tag === 'A') {
            var url = cleanUrl(node.getAttribute('href'));
            var words = inner.replace(/\n/g, ' ');

            // Square brackets stay where inlineNodes() reads them back:
            // in pairs, two levels deep.
            if (!/^[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}\](?!\()[^[\]\n]{0,300}){0,4}\](?!\()[^[\]\n]{0,300}){1,5}$/.test(words)) {
                words = words.replace(/[\[\]]/g, '');
            }

            if (!url || words.trim() === '' || url.length > 1000) {
                return inner;
            }

            return wrapLines(words.replace(/`([^`\n]{1,300})`/g, '$1'), '[', '](' + url + ')');
        }

        if (!singleLine && BLOCKS.test(tag)) {
            var before = (sofar === '' || /\n$/.test(sofar)) ? '' : '\n';
            return before + inner + (/\n$/.test(inner) ? '' : '\n');
        }

        return inner;
    }

    // Which list an element of the box is (bullet, number, quote), or ''.
    function listKind(node) {
        if (!node || (node.nodeType !== 1)) {
            return '';
        }

        for (var kind in LISTS) {
            if (Object.prototype.hasOwnProperty.call(LISTS, kind) && (LISTS[kind].tag === node.tagName)) {
                return kind;
            }
        }

        return '';
    }

    // The next line-filling node after a list: a line break, a card or
    // nothing ends its line anyway.
    function wordsAfter(list) {
        var next = list.nextSibling;

        while (next && (((next.nodeType === 3) && (next.nodeValue.replace(/\u200b/g, '') === '')) || ((next.nodeType === 1) && next.hasAttribute('data-ws-skip')))) {
            next = next.nextSibling;
        }

        return !!next && !((next.nodeType === 1) && ((next.tagName === 'BR') || next.classList.contains('ws-rich-block') || lineBlock(next)));
    }

    function serialize(root, singleLine) {
        var text = serializeChildren(root, singleLine);

        return singleLine ? text.replace(/\s+/g, ' ').trim() : text.replace(/\n{3,}/g, '\n\n').replace(/^\n+|\s+$/g, '');
    }

    // The plain text of a piece of the box, a placeholder for each chip or
    // card, for the pickers to read what was just typed.
    function plainOf(node) {
        var out = '';

        Array.prototype.forEach.call(node.childNodes, function (child) {
            if (child.nodeType === 3) {
                out += child.nodeValue.replace(/ /g, ' ');
            } else if (child.nodeType === 1) {
                if (child.hasAttribute('data-ws-skip')) {
                    return;
                }

                if (child.hasAttribute('data-token') || child.classList.contains('ws-rich-block')) {
                    out += OBJECT;
                } else if (child.tagName === 'BR') {
                    out += '\n';
                } else {
                    if (BLOCKS.test(child.tagName) && out !== '' && !/\n$/.test(out)) {
                        out += '\n';
                    }

                    out += plainOf(child);
                }
            }
        });

        return out;
    }

    // ── Files of this site on a note line of their own ────────────────

    // What a file is, for the way it is shown (twin of ws_file_kind()).
    function fileKind(name) {
        var extension = (/\.([^.]+)$/.exec(String(name || '')) || ['', ''])[1].toLowerCase();

        if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'].indexOf(extension) !== -1) {
            return 'image';
        }

        if (['mp4', 'webm', 'mov', 'm4v', 'ogv'].indexOf(extension) !== -1) {
            return 'video';
        }

        if (['mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'aac', 'weba'].indexOf(extension) !== -1) {
            return 'audio';
        }

        return (extension === 'pdf') ? 'pdf' : 'file';
    }

    // A note line holding only a link to a file of this site (twin of
    // ws_note_media_line()): label, url, name, kind; null for any other
    // line. base: where the site serves its files (CFG.urls.files), with or
    // without its scheme.
    function mediaLine(line, base) {
        var site = String(base || '').replace(/^https?:\/\//i, '').toLowerCase();
        var match = /^[ \t]*\[([^\]\n]{1,300}|[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}\](?!\()[^[\]\n]{0,300}){0,4}\](?!\()[^[\]\n]{0,300}){1,5})\]\((https?:\/\/([^\s()<>"']{1,1000}))\)[ \t]*$/i.exec(String(line || ''));

        if (site === '' || !match || match[3].slice(0, site.length).toLowerCase() !== site) {
            return null;
        }

        var rest = match[3].slice(site.length);

        // One name, no folder, query or fragment: that is how a file is served.
        if (!/^[^\/?#\\]{1,255}$/.test(rest)) {
            return null;
        }

        var name = rest;

        try {
            name = decodeURIComponent(rest);
        } catch (error) {
            // A broken escape stays as written, as rawurldecode() leaves it.
            name = rest;
        }

        if (name === '' || name.charAt(0) === '.' || /[\/\\\x00-\x1f\x7f]/.test(name) || name.indexOf('.') === -1) {
            return null;
        }

        return { label: match[1].trim(), url: match[2], name: name, kind: fileKind(name) };
    }

    var MEDIA_ICONS = { image: 'bi-file-earmark-image', video: 'bi-file-earmark-play', audio: 'bi-file-earmark-music', pdf: 'bi-file-earmark-pdf', file: 'bi-file-earmark' };

    // ── Cards for tables, checklists and code ─────────────────────────

    function blockSummary(kind, markup) {
        var parts = titleSplit(markup);
        var summary = blockSummaryOf(kind, parts.markup);

        if (parts.title) {
            summary.label = parts.title + ' · ' + summary.label;
        }

        return summary;
    }

    function blockSummaryOf(kind, markup) {
        if (kind === 'media') {
            var link = /^\s*\[([^\n]+?)\]\(([^)\s]+)\)/.exec(markup) || ['', markup, ''];

            return { icon: MEDIA_ICONS[fileKind(link[2].split(/[?#]/)[0])] || MEDIA_ICONS.file, label: link[1].trim(), preview: '' };
        }

        if (kind === 'table') {
            var lines = markup.split('\n');
            var columns = tableCells(lines[0] || '').length;

            return { icon: 'bi-table', label: t('block_table', columns, Math.max(0, lines.length - 2)), preview: tableCells(lines[0] || '').join(' · ') };
        }

        if (kind === 'checklist') {
            var items = markup.split('\n').filter(function (line) { return CHECK.test(line); });
            var first = CHECK.exec(items[0] || '');

            return { icon: 'bi-ui-checks', label: t('block_checklist', items.length), preview: first ? first[2] : '' };
        }

        var body = markup.split('\n').slice(1, -1);
        var language = fenceOpen(markup.split('\n')[0]) || '';

        if (isCalcBlock(markup)) {
            var filled = body.filter(function (line) { return line.trim() !== ''; });

            return { icon: 'bi-calculator', label: t('block_calc', filled.length), preview: (filled[filled.length - 1] || '').trim() };
        }

        return { icon: 'bi-code-slash', label: t('block_code', body.length) + (language ? ' · ' + language : ''), preview: (body[0] || '').trim() };
    }

    // A ```hesap block: lines of "Name = expression", worked out.
    function isCalcBlock(markup) {
        var language = (fenceOpen(titleSplit(markup).markup.split('\n')[0]) || '').toLowerCase();

        return CALC_LANGUAGES.indexOf(language) !== -1;
    }

    function blockNode(kind, markup, removeLabel) {
        var summary = blockSummary(kind, markup);
        var card = el('span', 'ws-rich-block ws-rich-block-' + kind);

        card.contentEditable = 'false';
        card.setAttribute('data-kind', kind);
        card.setAttribute('data-markup', markup);
        card.title = (kind === 'media') ? summary.label : t('block_edit');
        card.appendChild(icon(summary.icon));

        var words = el('span', 'ws-rich-block-text');
        words.appendChild(el('b', '', summary.label));

        if (summary.preview) {
            words.appendChild(el('span', '', summary.preview.replace(TOKEN, function (token) {
                return tagNames[token] ? tagWords(token, '') : token;
            })));
        }

        card.appendChild(words);

        var remove = button('ws-rich-block-remove', '', 'bi-x-lg', removeLabel || t('block_remove'));
        remove.setAttribute('data-block-remove', '1');
        card.appendChild(remove);

        return card;
    }

    // A card drawn as what it holds, with the HTML the server made of it (a
    // note's writing box). Nothing in it can be used or focused: a click
    // anywhere on it opens its window, as on a card.
    function previewBlock(card, html) {
        if (String(html || '').trim() === '') {
            return;
        }

        var view = card.querySelector('.ws-rich-block-view');

        if (!view) {
            view = el('span', 'ws-rich-block-view ws-msg-body');
            card.insertBefore(view, card.querySelector('.ws-rich-block-remove'));
        }

        view.innerHTML = html;

        Array.prototype.forEach.call(view.querySelectorAll('a, input, button, select, textarea, [tabindex]'), function (node) {
            node.tabIndex = -1;

            if (/^(INPUT|BUTTON|SELECT|TEXTAREA)$/.test(node.tagName)) {
                node.disabled = true;
            }
        });

        card.classList.add('ws-rich-block-shown');
    }

    // ── Marks: bold, italic, strikethrough, highlight, code, links ─────
    //
    // Made on the nodes themselves rather than with document.execCommand():
    // the browsers' commands differ (<b> or <strong>, spans with styles),
    // keep undo steps of their own that the box's history cannot follow, and
    // are deprecated. Only what the markup carries is made: <b>, <i>, <s>,
    // <mark>, <code> and <a href>; <strong>, <em>, <del> from elsewhere are read as
    // the same marks.

    var MARKS = {
        bold: { tag: 'b', match: /^(B|STRONG)$/ },
        italic: { tag: 'i', match: /^(I|EM)$/ },
        strike: { tag: 's', match: /^(S|STRIKE|DEL)$/ },
        highlight: { tag: 'mark', match: /^MARK$/ },
        code: { tag: 'code', match: /^CODE$/ },
        link: { tag: 'a', match: /^A$/ }
    };

    // The marks a caret with nothing selected keeps for what is typed next.
    var TYPED_MARKS = ['bold', 'italic', 'strike', 'highlight'];

    function markName(node) {
        if (!node || node.nodeType !== 1) {
            return '';
        }

        for (var name in MARKS) {
            if (Object.prototype.hasOwnProperty.call(MARKS, name) && MARKS[name].match.test(node.tagName)) {
                return name;
            }
        }

        return '';
    }

    // The element of a mark around a node (or the node itself), within the
    // surface.
    function markOf(node, surface, name) {
        for (var at = (node && node.nodeType === 1) ? node : (node ? node.parentNode : null); at && at !== surface; at = at.parentNode) {
            if (at.nodeType === 1 && MARKS[name].match.test(at.tagName)) {
                return at;
            }
        }

        return null;
    }

    // Chips, cards and the results drawn beside a line are no text to mark.
    function sealed(node, surface) {
        var element = (node.nodeType === 1) ? node : node.parentNode;
        var found = (element && element.closest) ? element.closest('[data-token], .ws-rich-block, [data-ws-skip], [contenteditable="false"]') : null;

        return !!(found && (found !== surface) && surface.contains(found));
    }

    // The part of a text node a range covers.
    function pickedText(node, range) {
        var value = String(node.nodeValue || '');
        var end = (node === range.endContainer) ? range.endOffset : value.length;

        return value.slice((node === range.startContainer) ? range.startOffset : 0, end);
    }

    // Something worth keeping in a piece cut out of a mark: words, a line
    // break, a chip or a card (an emptied copy of a mark is not).
    function filled(piece) {
        return (piece.textContent || '').replace(/\u200b/g, '') !== ''
            || !!(piece.querySelector && piece.querySelector('br, [data-token], .ws-rich-block'));
    }

    // The text nodes a range covers, without the ones it only touches at an
    // end and the sealed ones.
    function textsIn(surface, range) {
        var root = range.commonAncestorContainer;
        var found = [];

        if (root.nodeType === 3) {
            return ((range.startOffset < range.endOffset) && !sealed(root, surface)) ? [root] : [];
        }

        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);

        while (walker.nextNode()) {
            var node = walker.currentNode;

            if ((node.nodeValue === '') || !range.intersectsNode(node)) {
                continue;
            }

            if (((node === range.startContainer) && (range.startOffset >= node.nodeValue.length)) || ((node === range.endContainer) && (range.endOffset === 0))) {
                continue;
            }

            if (!sealed(node, surface)) {
                found.push(node);
            }
        }

        return found;
    }

    // The ends of a range moved to the edges of the text nodes they fall in,
    // so that whole nodes are marked or unmarked.
    function splitEdges(range) {
        var end = range.endContainer;

        if ((end.nodeType === 3) && (range.endOffset > 0) && (range.endOffset < end.nodeValue.length)) {
            end.splitText(range.endOffset);
        }

        var start = range.startContainer;

        if ((start.nodeType === 3) && (range.startOffset > 0) && (range.startOffset < start.nodeValue.length)) {
            range.setStart(start.splitText(range.startOffset), 0);
        }
    }

    // backward: the selection is put back the way it was made, its focus at
    // the start, so that Shift+Arrow goes on moving the end it moved before.
    function select(startNode, startOffset, endNode, endOffset, backward) {
        var range = document.createRange();
        var selection = window.getSelection();

        range.setStart(startNode, startOffset);
        range.setEnd(endNode, endOffset);

        if (backward && selection.setBaseAndExtent) {
            selection.setBaseAndExtent(endNode, endOffset, startNode, startOffset);
            return range;
        }

        selection.removeAllRanges();
        selection.addRange(range);

        return range;
    }

    // Whether the selection was made backwards: its focus (the end that
    // Shift+Arrow moves) stands before its anchor. A Range has no direction,
    // so a selection rebuilt from one would turn forwards.
    function selectionBackward() {
        var selection = window.getSelection();

        if (!selection || !selection.rangeCount || selection.isCollapsed || !selection.anchorNode || !selection.focusNode) {
            return false;
        }

        var range = document.createRange();

        range.setStart(selection.anchorNode, selection.anchorOffset);
        // An end set before the start collapses the range onto it.
        range.setEnd(selection.focusNode, selection.focusOffset);

        return range.collapsed;
    }

    // A text node taken out of a mark around it: the mark is cut in two where
    // the node stands, and the marks between the two stay on the node.
    function liftOut(node, mark) {
        var head = document.createRange();
        var tail = document.createRange();
        var parent = mark.parentNode;

        head.setStart(mark, 0);
        head.setEndBefore(node);
        tail.setStartAfter(node);
        tail.setEnd(mark, mark.childNodes.length);

        var before = head.extractContents();
        var after = tail.extractContents();

        if (filled(before)) {
            var first = mark.cloneNode(false);
            first.appendChild(before);
            parent.insertBefore(first, mark);
        }

        if (filled(after)) {
            var last = mark.cloneNode(false);
            last.appendChild(after);
            parent.insertBefore(last, mark.nextSibling);
        }

        while (mark.firstChild) {
            parent.insertBefore(mark.firstChild, mark);
        }

        parent.removeChild(mark);
    }

    function wrapIn(node, name, href) {
        var mark = document.createElement(MARKS[name].tag);

        if (href) {
            mark.setAttribute('href', href);
        }

        node.parentNode.insertBefore(mark, node);
        mark.appendChild(node);

        return mark;
    }

    function sameMark(a, b) {
        return !!(a && b && (a.nodeType === 1) && (b.nodeType === 1) && (a.tagName === b.tagName) && markName(a)
            && (a.attributes.length === b.attributes.length) && ((a.getAttribute('href') || '') === (b.getAttribute('href') || '')));
    }

    // A new mark joined with the same mark beside it: <b>a</b><b>b</b> is
    // one <b>ab</b>, as the markup will read it anyway. Answers the mark
    // that is left.
    function joinMark(mark) {
        if (!mark.parentNode) {
            return mark;
        }

        while (mark.previousSibling && (mark.previousSibling.nodeType === 3) && (mark.previousSibling.nodeValue === '')) {
            mark.previousSibling.remove();
        }

        var previous = mark.previousSibling;

        if (sameMark(previous, mark)) {
            while (mark.firstChild) {
                previous.appendChild(mark.firstChild);
            }

            mark.remove();
            mark = previous;
        }

        while (mark.nextSibling && (mark.nextSibling.nodeType === 3) && (mark.nextSibling.nodeValue === '')) {
            mark.nextSibling.remove();
        }

        var next = mark.nextSibling;

        if (sameMark(mark, next)) {
            while (next.firstChild) {
                mark.appendChild(next.firstChild);
            }

            next.remove();
        }

        return mark;
    }

    // Every pair of same marks side by side under a node joined, inner marks
    // too. Letters typed into a mark of their own and a mark lifted off part
    // of a run both leave <i>y</i><i>def</i>, which the markup would write as
    // _y__def_ and every reader would show as underscores.
    function joinMarks(root) {
        for (var child = root.firstChild; child; child = child.nextSibling) {
            if (child.nodeType !== 1) {
                continue;
            }

            if (markName(child)) {
                child = joinMark(child);
            }

            joinMarks(child);
        }
    }

    // ── Marks waiting for what is typed next ──
    //
    // A mark turned on or off with nothing selected changes nothing yet: it
    // waits for the next letters typed at that caret, which are put in it
    // (or out of it), or for the next word composed there. A caret moved
    // elsewhere forgets it. One surface at a time holds a caret, so one
    // surface at a time has marks waiting.

    var waitingIn = null;

    function caretCount(surface, range) {
        var head = document.createRange();

        head.setStart(surface, 0);
        head.setEnd(range.startContainer, range.startOffset);

        return plainOf(head.cloneContents()).length;
    }

    function waiting(surface, range) {
        var held = surface.wsMarks;

        if (!held || !range || !surface.contains(range.startContainer)) {
            return null;
        }

        // A word being composed (an IME, the dead keys of a Mac, a phone's
        // keyboard, which composes every word) moves the caret on with each
        // letter: the marks wait for the whole word, until composedMarked().
        if (surface.wsComposing) {
            return held.marks;
        }

        if (!range.collapsed || (caretCount(surface, range) !== held.at)) {
            return null;
        }

        return held.marks;
    }

    function forgetWaiting() {
        var surface = waitingIn;

        waitingIn = null;

        if (surface) {
            surface.wsMarks = null;

            if (surface.wsEditor) {
                surface.wsEditor.notify();
            }
        }
    }

    function toggleWaiting(surface, range, name) {
        var marks = waiting(surface, range) || {};
        var around = !!markOf(range.startContainer, surface, name);
        var now = Object.prototype.hasOwnProperty.call(marks, name) ? marks[name] : around;

        if (waitingIn && (waitingIn !== surface)) {
            forgetWaiting();
        }

        marks[name] = !now;

        // Back to what the caret has anyway: nothing waits for that.
        if (marks[name] === around) {
            delete marks[name];
        }

        surface.wsMarks = Object.keys(marks).length ? { marks: marks, at: caretCount(surface, range) } : null;
        waitingIn = surface.wsMarks ? surface : null;
    }

    // The letters typed at a caret with marks waiting: put in the marks
    // wanted, out of the ones turned off. true when they were put in.
    function typeMarked(surface, text) {
        var range = selectionRange();
        var marks = waiting(surface, range);

        forgetWaiting();

        if (!marks) {
            return false;
        }

        var want = {};

        TYPED_MARKS.forEach(function (name) {
            want[name] = Object.prototype.hasOwnProperty.call(marks, name) ? marks[name] : !!markOf(range.startContainer, surface, name);
        });

        // The outermost mark around the caret that is turned off: the letters
        // go between its two halves.
        var outer = null;

        for (var at = (range.startContainer.nodeType === 1) ? range.startContainer : range.startContainer.parentNode; at && (at !== surface); at = at.parentNode) {
            var name = markName(at);

            if ((TYPED_MARKS.indexOf(name) !== -1) && !want[name]) {
                outer = at;
            }
        }

        var spot = range.cloneRange();
        var lastItem = (range.startContainer === surface) ? boundaryItem(surface, range.startContainer, range.startOffset) : null;

        // A caret straight after a list that ends the box types into its
        // last item.
        if (lastItem) {
            spot.selectNodeContents(lastItem);
            spot.collapse(false);

            if (isBreak(lastItem.lastChild)) {
                spot.setStartBefore(lastItem.lastChild);
                spot.collapse(true);
            }
        }

        if (outer) {
            var tail = document.createRange();

            tail.setStart(range.startContainer, range.startOffset);
            tail.setEnd(outer, outer.childNodes.length);

            var rest = tail.extractContents();

            if (filled(rest)) {
                var copy = outer.cloneNode(false);
                copy.appendChild(rest);
                outer.parentNode.insertBefore(copy, outer.nextSibling);
            }

            spot = document.createRange();
            spot.setStartAfter(outer);
            spot.collapse(true);

            if (!filled(outer)) {
                outer.remove();
            }
        }

        // A plain space at the edge of its own node collapses, and the
        // browser then types the next letters into the mark beside it: the
        // space is kept as a no-break one, which the box writes as a space.
        var typed = document.createTextNode(text.replace(/^ | $/g, '\u00a0'));
        var top = typed;

        TYPED_MARKS.forEach(function (name) {
            if (want[name] && !markOf(spot.startContainer, surface, name)) {
                var mark = document.createElement(MARKS[name].tag);

                mark.appendChild(top);
                top = mark;
            }
        });

        spot.insertNode(top);
        joinMarks(surface);
        select(typed, typed.nodeValue.length, typed, typed.nodeValue.length);

        return true;
    }

    // The place just before the character that stands a count of characters
    // from the start of a surface, counted as caretCount() counts them
    // (plainOf(): chips, cards and line breaks one each, a line before a
    // block, results beside a line none); null when none stands there.
    function placeOf(surface, count) {
        var seen = 0;
        var spot = null;

        function walk(parent) {
            var level = { length: 0, last: '' };

            for (var i = 0; (i < parent.childNodes.length) && !spot; i++) {
                var child = parent.childNodes[i];

                if (child.nodeType === 3) {
                    var size = child.nodeValue.length;

                    if (count < seen + size) {
                        spot = [child, count - seen];
                    } else if (size) {
                        seen += size;
                        level.length += size;
                        level.last = child.nodeValue.charAt(size - 1);
                    }

                    continue;
                }

                if ((child.nodeType !== 1) || child.hasAttribute('data-ws-skip')) {
                    continue;
                }

                var one = child.hasAttribute('data-token') || child.classList.contains('ws-rich-block') || (child.tagName === 'BR');
                var line = !one && BLOCKS.test(child.tagName) && (level.length > 0) && (level.last !== '\n');

                if ((one || line) && (count === seen)) {
                    spot = [parent, i];
                    continue;
                }

                if (one || line) {
                    seen += 1;
                    level.length += 1;
                    level.last = (one && (child.tagName !== 'BR')) ? OBJECT : '\n';
                }

                if (!one) {
                    var inner = walk(child);

                    level.length += inner.length;
                    level.last = inner.length ? inner.last : level.last;
                }
            }

            return level;
        }

        walk(surface);

        return spot;
    }

    // The word a composition has just left where marks waited for it: taken
    // out and typed again by typeMarked(), so that it carries the marks as
    // letters typed one by one would. It stays part of the typing around it
    // in the undo history. true when it was typed again.
    function composedMarked(surface) {
        var held = surface.wsMarks;
        var range = selectionRange();

        if (!held) {
            return false;
        }

        if (!range || !range.collapsed || !surface.contains(range.startContainer)) {
            forgetWaiting();
            return false;
        }

        var end = caretCount(surface, range);

        // Nothing came of it (the composition was cancelled): the marks go on
        // waiting at the caret.
        if (end === held.at) {
            return false;
        }

        var start = (end > held.at) ? placeOf(surface, held.at) : null;
        var run = document.createRange();

        if (start) {
            run.setStart(start[0], start[1]);
            run.setEnd(range.startContainer, range.startOffset);
        }

        // Only words: a composition makes no line break, chip or card, and
        // a result drawn beside a line is no part of it.
        var text = start ? run.toString() : '';

        if ((text === '') || (text.length !== end - held.at) || (plainOf(run.cloneContents()) !== text.replace(/\u00a0/g, ' '))) {
            forgetWaiting();
            return false;
        }

        run.deleteContents();
        select(run.startContainer, run.startOffset, run.startContainer, run.startOffset);

        return typeMarked(surface, text);
    }

    // ── Putting marks on and off ──

    // Which marks a caret or a selection has: a caret by the marks around it
    // and the ones waiting there, a selection by whether all its words carry
    // them.
    function marksAt(surface, range) {
        var state = { bold: false, italic: false, strike: false, highlight: false, code: false, link: false };

        if (!surface || !range || !surface.contains(range.startContainer) || !surface.contains(range.endContainer)) {
            return state;
        }

        if (range.collapsed) {
            var marks = waiting(surface, range) || {};

            Object.keys(state).forEach(function (name) {
                state[name] = Object.prototype.hasOwnProperty.call(marks, name) ? !!marks[name] : !!markOf(range.startContainer, surface, name);
            });

            return state;
        }

        // Only the selected part of each text node counts, and a part of
        // spaces alone does not: a double-click takes the word and the space
        // after it, which starts the next, unmarked node.
        var texts = textsIn(surface, range).filter(function (node) {
            return /[^\s\u200b]/.test(pickedText(node, range));
        });

        Object.keys(state).forEach(function (name) {
            state[name] = (texts.length > 0) && texts.every(function (node) { return !!markOf(node, surface, name); });
        });

        return state;
    }

    // Code holds its words as they are: the selection's text in one <code>
    // a line, or the code the selection is in back to plain text.
    function toggleCode(surface, range, backward) {
        var code = insideCode(range);

        if (code && (code !== surface) && surface.contains(code)) {
            var plain = document.createTextNode(code.textContent);

            code.parentNode.replaceChild(plain, code);
            select(plain, 0, plain, plain.nodeValue.length, backward);

            return true;
        }

        // One <code> holds no line: none is made over two items.
        if (range.collapsed || (itemAt(surface, range.startContainer) !== itemAt(surface, range.endContainer))) {
            return false;
        }

        var lines = [range];

        if (/\n/.test(range.toString()) || range.cloneContents().querySelector('br, div, p')) {
            ownLines(surface);
            range = selectionRange();
            lines = lineRanges(surface, range);

            // Every line's words in code already: all of them plain again.
            if (marksAt(surface, range).code) {
                var texts = textsIn(surface, range);

                texts.forEach(function (node) { liftOut(node, markOf(node, surface, 'code')); });
                select(texts[0], 0, texts[texts.length - 1], texts[texts.length - 1].nodeValue.length, backward);

                return true;
            }
        }

        var made = lines.map(codeIn).filter(Boolean);

        if (!made.length) {
            return false;
        }

        // Still selected, so the bar can take it off again.
        var last = made[made.length - 1].firstChild;

        select(made[0].firstChild, 0, last, last.nodeValue.length, backward);

        return true;
    }

    // The part of a selection in each line of the box's own words: items,
    // cards and headings between them are left out.
    function lineRanges(surface, range) {
        return boxLines(surface).filter(function (line) {
            return line.nodes && line.nodes.length && !line.fixed && line.nodes.some(function (node) { return range.intersectsNode(node); });
        }).map(function (line) {
            var part = document.createRange();

            part.setStartBefore(line.nodes[0]);
            part.setEndAfter(line.nodes[line.nodes.length - 1]);

            if (part.compareBoundaryPoints(Range.START_TO_START, range) < 0) {
                part.setStart(range.startContainer, range.startOffset);
            }

            if (part.compareBoundaryPoints(Range.END_TO_END, range) > 0) {
                part.setEnd(range.endContainer, range.endOffset);
            }

            return part;
        });
    }

    // The words of a range on one line put in one <code>; null without words.
    function codeIn(range) {
        var text = range.toString().replace(/\n/g, ' ');
        var core = text.trim();

        if (core === '') {
            return null;
        }

        // A double-click takes the space after the word too; it stays outside.
        var working = range.cloneRange();
        var piece = document.createDocumentFragment();
        var fresh = el('code', '', core);
        var lead = /^\s*/.exec(text)[0];
        var trail = /\s*$/.exec(text)[0];

        if (lead !== '') {
            piece.appendChild(document.createTextNode(lead));
        }

        piece.appendChild(fresh);

        if (trail !== '') {
            piece.appendChild(document.createTextNode(trail));
        }

        working.deleteContents();
        working.insertNode(piece);

        return fresh;
    }

    // A mark on the selection, or off it when all its words have it already.
    // With nothing selected the mark waits for what is typed next; code takes
    // off the code around the caret. true when the surface changed.
    function applyMark(surface, name) {
        var range = selectionRange();

        if (!range || !MARKS[name] || (name === 'link') || !surface.contains(range.startContainer) || !surface.contains(range.endContainer)) {
            return false;
        }

        var backward = selectionBackward();

        if (name === 'code') {
            return toggleCode(surface, range, backward);
        }

        if (range.collapsed) {
            toggleWaiting(surface, range, name);
            return false;
        }

        var off = marksAt(surface, range)[name];

        range = range.cloneRange();
        splitEdges(range);

        var texts = textsIn(surface, range);

        if (!texts.length) {
            return false;
        }

        if (off) {
            texts.forEach(function (node) {
                var mark;

                while ((mark = markOf(node, surface, name))) {
                    liftOut(node, mark);
                }
            });

            joinMarks(surface);
        } else {
            var made = [];

            texts.forEach(function (node) {
                if (markOf(node, surface, name)) {
                    return;
                }

                // Words in code: the mark goes around the code.
                var code = markOf(node, surface, 'code');

                if (code && (made.indexOf(code.parentNode) !== -1)) {
                    return;
                }

                made.push(wrapIn(code || node, name));
            });

            made.forEach(joinMark);
        }

        var last = texts[texts.length - 1];

        select(texts[0], 0, last, last.nodeValue.length, backward);

        return true;
    }

    // A link over a selection: the links inside it are taken off first, then
    // each piece of its words is linked; chips and cards stay as they are.
    function linkRange(surface, range, url, backward) {
        var working = range.cloneRange();

        splitEdges(working);

        var texts = textsIn(surface, working);

        if (!texts.length) {
            return false;
        }

        texts.forEach(function (node) {
            var mark;

            while ((mark = markOf(node, surface, 'link'))) {
                liftOut(node, mark);
            }
        });

        var made = [];

        texts.forEach(function (node) {
            var code = markOf(node, surface, 'code');

            if (code && (made.indexOf(code.parentNode) !== -1)) {
                return;
            }

            made.push(wrapIn(code || node, 'link', url));
        });

        made.forEach(joinMark);
        joinMarks(surface);

        var last = texts[texts.length - 1];

        select(texts[0], 0, last, last.nodeValue.length, backward);

        return true;
    }

    // The link the caret or the selection starts in.
    function anchorAt(surface) {
        var range = selectionRange();
        var element = range ? ((range.startContainer.nodeType === 1) ? range.startContainer : range.startContainer.parentNode) : null;
        var anchor = (element && element.closest) ? element.closest('a') : null;

        return (anchor && surface.contains(anchor)) ? anchor : null;
    }

    // A change the marks made: a step of its own in a box's undo, and the
    // box's owner hears of it (a note saves, the composer grows).
    function changed(surface, apply) {
        if (surface.wsEditor) {
            return surface.wsEditor.change(apply);
        }

        var done = apply();

        if (done) {
            surface.dispatchEvent(new Event('input', { bubbles: true }));
        }

        return done;
    }

    // A mark asked for by a button or a key, on any surface of this file.
    function formatSurface(surface, name) {
        if (surface.wsEditor) {
            return surface.wsEditor.format(name);
        }

        if (name === 'link') {
            openLink(surface, anchorAt(surface));
            return true;
        }

        return changed(surface, function () { return applyMark(surface, name); });
    }

    // ── Lists and quotes in the box ────────────────────────────────────
    //
    // A line of the box is an item, or the box's own children up to a <br>;
    // ownLines() makes a <br> of a pressed Enter, which the browser types as
    // "\n" into the text, before the lines are asked for.
    // Lists are made and taken apart on the nodes, never with execCommand():
    // the browsers' list commands nest, restyle and keep undo steps of their
    // own.

    function itemNode(kind, mark) {
        var item = el(LISTS[kind].item.toLowerCase());

        if (mark) {
            item.setAttribute('data-ws-mark', mark);
        }

        return item;
    }

    function isBreak(node) {
        return !!node && (node.nodeType === 1) && (node.tagName === 'BR');
    }

    function indexIn(node) {
        return Array.prototype.indexOf.call(node.parentNode.childNodes, node);
    }

    // Words, a chip or a card in a piece of the box.
    function hasWords(node) {
        return ((node.textContent || '').replace(/[\s ​]/g, '') !== '')
            || !!(node.querySelector && node.querySelector('[data-token], .ws-rich-block'));
    }

    // An item with nothing in it keeps a line break for the caret to stand on.
    function fillEmpty(item) {
        if (!hasWords(item) && !item.querySelector('br')) {
            item.appendChild(el('br'));
        }

        return item;
    }

    // The item of a list a node is in, or null.
    function itemAt(surface, node) {
        for (var at = node; at && (at !== surface); at = at.parentNode) {
            if ((at.nodeType === 1) && at.parentNode && (at.parentNode.parentNode === surface) && listKind(at.parentNode)) {
                return at;
            }
        }

        return null;
    }

    // The item a boundary stands in. One right after a list that ends the box
    // is drawn, and typed into, at the end of its last item.
    function boundaryItem(surface, container, offset) {
        var item = itemAt(surface, container);

        if (item || (container !== surface)) {
            return item;
        }

        var before = surface.childNodes[offset - 1];

        return (listKind(before) && !surface.childNodes[offset]) ? before.lastElementChild : null;
    }

    function atItemStart(item, range) {
        if (!item.contains(range.startContainer)) {
            return false;
        }

        var head = document.createRange();

        head.setStart(item, 0);
        head.setEnd(range.startContainer, range.startOffset);

        return plainOf(head.cloneContents()).replace(/​/g, '') === '';
    }

    // A break taken out of the marks around it, up to a child of top: each
    // mark is cut in two where it stands. A half without words goes, unless
    // the caret stands in it.
    function raiseBreak(line, top, held) {
        var keeps = function (half) {
            return filled(half) || [held.start, held.end].some(function (one) { return !!one.node && half.contains(one.node); });
        };

        while (line.parentNode !== top) {
            var mark = line.parentNode;
            var rest = mark.cloneNode(false);

            while (line.nextSibling) {
                rest.appendChild(line.nextSibling);
            }

            mark.parentNode.insertBefore(line, mark.nextSibling);

            if (keeps(rest)) {
                line.parentNode.insertBefore(rest, line.nextSibling);
            }

            if (!keeps(mark)) {
                mark.remove();
            }
        }
    }

    // A paragraph of the browser's own (a <div> or a <p> straight in the box:
    // Enter while a phone's keyboard composes a word) as a line of the box.
    // Answers whether there was one.
    function unwrapLines(surface, ends) {
        var plain = function (node) {
            return (node.nodeType === 1) && /^(DIV|P)$/.test(node.tagName) && !node.classList.contains('ws-rich-block') && !node.hasAttribute('data-ws-skip');
        };
        var done = false;
        var block;

        while ((block = Array.prototype.filter.call(surface.childNodes, plain)[0])) {
            var before = block.previousSibling;

            if (before && !isBreak(before) && !listKind(before)) {
                surface.insertBefore(el('br'), block);
            }

            if (!block.lastChild || (block.nextSibling && !isBreak(block.lastChild))) {
                block.appendChild(el('br'));
            }

            var first = block.firstChild;
            var last = block.lastChild;

            while (block.firstChild) {
                surface.insertBefore(block.firstChild, block);
            }

            ends.forEach(function (one) {
                if ((one.node === block) || (!one.node && (one.parent === block))) {
                    one.node = one.node ? first : last;
                    one.offset = 0;
                }
            });

            block.remove();
            done = true;
        }

        return done;
    }

    // Every line of the box ended by a <br> of its own, as a stored text is
    // opened, so that boxLines() tells them apart: the browser types Enter
    // and a pasted line break as "\n" into the text, inside a mark too. An
    // item holding several lines becomes as many items. Cards, chips and
    // headings stay as they are, and so does the selection.
    function ownLines(surface) {
        var held = holdSelection() || { start: {}, end: {} };
        var ends = [held.start, held.end];
        var moved = false;

        // The end of a mark as the end of its text: the mark may be cut.
        ends.forEach(function (one) {
            while (one.parent && !one.node && (one.parent !== surface) && one.parent.lastChild && !isBreak(one.parent.lastChild)) {
                if (one.parent.lastChild.nodeType === 3) {
                    one.node = one.parent.lastChild;
                    one.offset = one.node.nodeValue.length;
                } else {
                    one.parent = one.parent.lastChild;
                }
            }
        });

        var cut = function (text) {
            var at;

            while ((at = text.nodeValue.indexOf('\n')) !== -1) {
                var rest = document.createTextNode(text.nodeValue.slice(at + 1));
                var line = el('br');

                text.parentNode.insertBefore(line, text.nextSibling);
                text.parentNode.insertBefore(rest, line.nextSibling);
                text.nodeValue = text.nodeValue.slice(0, at);

                ends.forEach(function (one) {
                    if ((one.node === text) && (one.offset > at)) {
                        one.node = rest;
                        one.offset -= at + 1;
                    }
                });

                [text, rest].forEach(function (piece) {
                    if ((piece.nodeValue === '') && !ends.some(function (one) { return one.node === piece; })) {
                        piece.remove();
                    }
                });

                moved = true;
                text = rest;
            }
        };

        // The breaks under a node, those in its marks too.
        var breaksIn = function (parent, found) {
            Array.prototype.slice.call(parent.childNodes).forEach(function (child) {
                if (child.nodeType === 3) {
                    cut(child);
                }
            });

            Array.prototype.forEach.call(parent.childNodes, function (child) {
                if (isBreak(child)) {
                    found.push(child);
                } else if ((child.nodeType === 1) && !listKind(child) && !BLOCKS.test(child.tagName) && !child.classList.contains('ws-rich-block')
                    && !child.hasAttribute('data-token') && !child.hasAttribute('data-ws-skip')) {
                    breaksIn(child, found);
                }
            });

            return found;
        };

        var raise = function (top) {
            var found = breaksIn(top, []);

            found.forEach(function (line) {
                if (line.parentNode !== top) {
                    raiseBreak(line, top, held);
                    moved = true;
                }
            });

            return found;
        };

        moved = unwrapLines(surface, ends);
        raise(surface);

        Array.prototype.slice.call(surface.childNodes).filter(listKind).forEach(function (list) {
            Array.prototype.slice.call(list.children).forEach(function (item) {
                raise(item).forEach(function (line) {
                    // The break an item ends with is no line of its own.
                    if (!line.nextSibling) {
                        return;
                    }

                    var next = item.cloneNode(false);

                    while (line.nextSibling) {
                        next.appendChild(line.nextSibling);
                    }

                    ends.forEach(function (one) {
                        if (one.node === line) {
                            one.node = null;
                            one.parent = item;
                        }
                    });

                    line.remove();
                    list.insertBefore(next, item.nextSibling);
                    fillEmpty(item);
                    item = fillEmpty(next);
                    moved = true;
                });
            });
        });

        if (moved) {
            putSelection(surface, held, null);
        }
    }

    // The lines of the box in order (after ownLines()): { item }, or { nodes, br } for a line
    // of its own children (fixed when it holds a card or a block of the
    // browser's, which no list takes); after a final break an empty line.
    function boxLines(surface) {
        var all = [];
        var line = null;

        Array.prototype.forEach.call(surface.childNodes, function (child) {
            if (listKind(child)) {
                line = null;
                Array.prototype.forEach.call(child.children, function (item) { all.push({ item: item }); });
                return;
            }

            if (!line) {
                line = { nodes: [], br: null };
                all.push(line);
            }

            if (isBreak(child)) {
                line.br = child;
                line = null;
                return;
            }

            if ((child.nodeType === 1) && (child.classList.contains('ws-rich-block') || BLOCKS.test(child.tagName))) {
                line.fixed = true;
            }

            line.nodes.push(child);
        });

        if (!line && (!all.length || !all[all.length - 1].item)) {
            all.push({ nodes: [], br: null });
        }

        return all;
    }

    // Which of boxLines() a boundary of the selection stands on.
    function lineIndex(surface, all, container, offset) {
        var item = boundaryItem(surface, container, offset);
        var node = container;

        if (!item && (container === surface)) {
            var before = surface.childNodes[offset - 1];

            node = (before && !isBreak(before) && !listKind(before)) ? before : (surface.childNodes[offset] || null);
            item = listKind(node) ? node.firstElementChild : null;
        }

        for (var i = 0; i < all.length; i++) {
            var line = all[i];

            if (item ? (line.item === item) : (line.nodes && node && line.nodes.concat(line.br ? [line.br] : []).some(function (one) { return one === node || one.contains(node); }))) {
                return i;
            }
        }

        return all.length - 1;
    }

    // The selection by its nodes, put back once they have moved: a range
    // inside a node taken out of the box would be lost.
    function holdSelection() {
        var range = selectionRange();
        var end = function (container, offset) {
            return (container.nodeType === 3) ? { node: container, offset: offset } : { node: container.childNodes[offset] || null, parent: container };
        };

        return range ? { start: end(range.startContainer, range.startOffset), end: end(range.endContainer, range.endOffset), backward: selectionBackward() } : null;
    }

    function putSelection(surface, held, fallback) {
        var spot = function (one) {
            if (one.node) {
                if (!surface.contains(one.node) || (one.node === surface)) {
                    return null;
                }

                return (one.node.nodeType === 3) ? [one.node, Math.min(one.offset, one.node.nodeValue.length)] : [one.node.parentNode, indexIn(one.node)];
            }

            return (surface.contains(one.parent) && ((one.parent === surface) || one.parent.parentNode)) ? [one.parent, one.parent.childNodes.length] : null;
        };
        var start = held ? spot(held.start) : null;
        var end = held ? spot(held.end) : null;

        if (!start || !end) {
            start = end = fallback;
        }

        if (start) {
            select(start[0], start[1], end[0], end[1], held && held.backward);
        }
    }

    // A line made an item: it joins a list of its kind just before it, and
    // one just after it joins too. Answers the item.
    function toItem(surface, line, kind) {
        var spot = document.createTextNode('');
        var item = itemNode(kind, '');

        surface.insertBefore(spot, line.nodes[0] || line.br || null);
        line.nodes.forEach(function (node) { item.appendChild(node); });

        if (line.br) {
            line.br.remove();
        }

        var list = spot.previousSibling;

        if (listKind(list) !== kind) {
            list = el(LISTS[kind].tag.toLowerCase(), LISTS[kind].className);
            surface.insertBefore(list, spot);
        }

        list.appendChild(fillEmpty(item));

        var next = spot.nextSibling;

        if (listKind(next) === kind) {
            while (next.firstChild) {
                list.appendChild(next.firstChild);
            }

            next.remove();
        }

        spot.remove();

        return item;
    }

    // An item taken out of its list as a line of the box, the items after it
    // a list of their own below it. Answers the line ({ nodes, br }).
    function liftItem(surface, item) {
        var list = item.parentNode;

        if (item.nextElementSibling) {
            var rest = list.cloneNode(false);

            while (item.nextSibling) {
                rest.appendChild(item.nextSibling);
            }

            surface.insertBefore(rest, list.nextSibling);
        }

        var next = list.nextSibling;
        var nodes = hasWords(item) ? Array.prototype.slice.call(item.childNodes) : [];

        // The break an item ends with is no line of its own.
        while (nodes.length && isBreak(nodes[nodes.length - 1])) {
            nodes.pop();
        }

        nodes.forEach(function (node) { surface.insertBefore(node, next); });
        item.remove();

        if (!list.children.length) {
            list.remove();
        }

        // A break ends the line before it and this one, unless a list ends
        // it; an empty line is a break of its own.
        var first = nodes[0] || next;
        var before = first ? first.previousSibling : surface.lastChild;
        var br = null;

        if (before && !isBreak(before) && !listKind(before)) {
            surface.insertBefore(el('br'), first || null);
        }

        if (!nodes.length || (next && !listKind(next))) {
            br = el('br');
            surface.insertBefore(br, next);
        }

        return { nodes: nodes, br: br };
    }

    function lineStart(surface, line) {
        var first = line.nodes[0] || line.br;

        return first ? [surface, indexIn(first)] : null;
    }

    // The toolbar's bullets, numbers and quote: the lines the selection
    // touches made items of that kind, or, when all of them are already,
    // lines again. Cards and blocks stay as they are.
    function toggleList(surface, kind) {
        var range = selectionRange();

        if (!range || !surface.contains(range.startContainer) || !surface.contains(range.endContainer)) {
            return false;
        }

        ownLines(surface);
        range = selectionRange();

        var all = boxLines(surface);
        var from = lineIndex(surface, all, range.startContainer, range.startOffset);
        var to = range.collapsed ? from : lineIndex(surface, all, range.endContainer, range.endOffset);
        var lines = all.slice(from, to + 1).filter(function (line) { return !line.fixed; });
        var same = function (line) { return !!line.item && (listKind(line.item.parentNode) === kind); };
        var off = lines.length && lines.every(same);
        var held = holdSelection();
        var fallback = null;

        if (!lines.length) {
            return false;
        }

        lines.forEach(function (line) {
            if (same(line) && !off) {
                return;
            }

            var lifted = line.item ? liftItem(surface, line.item) : line;

            if (off) {
                fallback = fallback || lineStart(surface, lifted);
                return;
            }

            var item = toItem(surface, lifted, kind);

            fallback = fallback || [item, 0];
        });

        putSelection(surface, held, fallback);

        return true;
    }

    // The heading of the box a node is in, or null.
    function headingAt(surface, node) {
        for (var at = node; at && (at !== surface); at = at.parentNode) {
            if (headingLevel(at) && (at.parentNode === surface)) {
                return at;
            }
        }

        return null;
    }

    // The heading a line of boxLines() is, or null.
    function lineHeading(line) {
        return (line.nodes || []).filter(function (node) { return !!headingLevel(node); })[0] || null;
    }

    // The note row's H1, H2 and H3: the lines the selection touches made
    // headings of that level, or, when all of them are already, lines again.
    // An item leaves its list first; cards, blocks and rules stay as they are.
    function toggleHeading(surface, level) {
        var range = selectionRange();

        if (!range || !surface.contains(range.startContainer) || !surface.contains(range.endContainer)) {
            return false;
        }

        ownLines(surface);
        range = selectionRange();

        var all = boxLines(surface);
        var from = lineIndex(surface, all, range.startContainer, range.startOffset);
        var to = range.collapsed ? from : lineIndex(surface, all, range.endContainer, range.endOffset);
        var lines = all.slice(from, to + 1).filter(function (line) { return !line.fixed || !!lineHeading(line); });
        var off = lines.length && lines.every(function (line) { return headingLevel(lineHeading(line)) === level; });
        var held = holdSelection();
        var fallback = null;

        if (!lines.length) {
            return false;
        }

        lines.forEach(function (line) {
            var head = lineHeading(line);
            var made;

            if (head && off) {
                // Back to a line: its words before the break that ends it.
                if (!hasWords(head)) {
                    head.innerHTML = '';
                }

                while (isBreak(head.lastChild)) {
                    head.removeChild(head.lastChild);
                }

                var next = head.nextSibling;

                while (head.firstChild) {
                    surface.insertBefore(head.firstChild, head);
                }

                head.remove();
                fallback = fallback || [surface, next ? indexIn(next) : surface.childNodes.length];
                return;
            }

            made = headingNode(level);

            if (head) {
                while (head.firstChild) {
                    made.appendChild(head.firstChild);
                }

                surface.replaceChild(made, head);
            } else {
                var lifted = line.item ? liftItem(surface, line.item) : line;

                surface.insertBefore(made, lifted.nodes[0] || lifted.br || null);
                lifted.nodes.forEach(function (node) { made.appendChild(node); });

                if (!lifted.br) {
                    surface.insertBefore(el('br'), made.nextSibling);
                }
            }

            fallback = fallback || [fillEmpty(made), 0];
        });

        putSelection(surface, held, fallback);

        return true;
    }

    // Enter in a heading: the words after the caret go on a line of their
    // own below it, as words, not a second heading.
    function headingEnter(surface) {
        var range = selectionRange();
        var head = range ? headingAt(surface, range.startContainer) : null;

        if (!head || (headingAt(surface, range.endContainer) !== head)) {
            return false;
        }

        range.deleteContents();

        var tail = document.createRange();
        var end = head.nextSibling;

        tail.setStart(range.startContainer, range.startOffset);
        tail.setEnd(head, head.childNodes.length);

        var words = tail.extractContents();

        fillEmpty(head);

        if (!isBreak(end)) {
            end = el('br');
            surface.insertBefore(end, head.nextSibling);
        }

        var at = indexIn(end) + 1;
        var after = end.nextSibling;

        if (hasWords(words)) {
            surface.insertBefore(words, after);
        }

        surface.insertBefore(el('br'), after);
        select(surface, at, surface, at);

        return true;
    }

    // The note row's rule: a line of its own below the caret's line, or in
    // its place when that line is empty. The caret goes on below it.
    function insertRule(surface) {
        var range = selectionRange();

        if (!range || !surface.contains(range.startContainer)) {
            return false;
        }

        ownLines(surface);
        range = selectionRange();

        var all = boxLines(surface);
        var line = all[lineIndex(surface, all, range.startContainer, range.startOffset)];
        var rule = el('hr', 'ws-rule');
        var end = el('br');
        var before;

        if (line.item) {
            before = line.item.parentNode.nextSibling;
        } else if (!line.fixed && !line.nodes.some(hasWords) && !line.nodes.some(function (node) { return node.nodeType === 1 && !isBreak(node); })) {
            line.nodes.forEach(function (node) { node.remove(); });
            before = line.br || null;

            if (line.br) {
                end = line.br;
                before = line.br;
            }
        } else if (line.br) {
            before = line.br.nextSibling;
        } else {
            surface.appendChild(el('br'));
            before = null;
        }

        surface.insertBefore(rule, before);

        if (end !== before) {
            surface.insertBefore(end, rule.nextSibling);
        }

        if (!end.nextSibling) {
            surface.appendChild(el('br'));
        }

        select(surface, indexIn(end) + 1, surface, indexIn(end) + 1);

        return true;
    }

    // Enter in an item: the words after the caret go on in a new item of
    // the same mark; an empty item ends the list there. A selection goes
    // first: over two items it leaves both, the caret at the later one.
    function itemEnter(surface) {
        ownLines(surface);

        var range = selectionRange();
        var item = range ? boundaryItem(surface, range.startContainer, range.startOffset) : null;

        if (!item) {
            return false;
        }

        if (!range.collapsed) {
            var last = boundaryItem(surface, range.endContainer, range.endOffset);

            range.deleteContents();

            if (last && (last !== item) && last.parentNode && item.parentNode) {
                fillEmpty(item);
                select(fillEmpty(last), 0, last, 0);
                return true;
            }

            range = selectionRange();
        }

        if (!hasWords(item)) {
            var line = liftItem(surface, item);
            var spot = lineStart(surface, line);

            select(spot[0], spot[1], spot[0], spot[1]);
            return true;
        }

        var tail = document.createRange();
        var next = item.cloneNode(false);

        if (item.contains(range.startContainer)) {
            tail.setStart(range.startContainer, range.startOffset);
        } else {
            tail.setStart(item, item.childNodes.length);
        }

        tail.setEnd(item, item.childNodes.length);
        next.appendChild(tail.extractContents());
        item.parentNode.insertBefore(fillEmpty(next), item.nextSibling);
        fillEmpty(item);
        select(next, 0, next, 0);

        return true;
    }

    // The caret taken out of the marks around it, the mark split there, so
    // that what goes in next (a person or record picked) stands between its
    // halves: in <code> a chip was lost, in bold its mark showed as
    // characters. Answers where to insert: { parent, before }.
    function outOfMarks(surface, range) {
        var node = range.startContainer;
        var offset = range.startOffset;
        var outer = null;

        for (var at = node; at && (at !== surface) && !(at.parentNode && listKind(at.parentNode)); at = at.parentNode) {
            if (markName(at)) {
                outer = at;
            }
        }

        if (outer) {
            var tail = document.createRange();
            var copy = outer.cloneNode(false);
            var parent = outer.parentNode;

            tail.setStart(node, offset);
            tail.setEnd(outer, outer.childNodes.length);
            copy.appendChild(tail.extractContents());

            if (filled(copy)) {
                parent.insertBefore(copy, outer.nextSibling);
            }

            var after = outer.nextSibling;

            if (!filled(outer)) {
                outer.remove();
            }

            return { parent: parent, before: after };
        }

        if (node.nodeType === 3) {
            return { parent: node.parentNode, before: (offset === 0) ? node : ((offset < node.nodeValue.length) ? node.splitText(offset) : node.nextSibling) };
        }

        return { parent: node, before: node.childNodes[offset] || null };
    }

    // A selection from the box's first words to its last.
    function wholeBox(surface, range) {
        if (!range || range.collapsed || !surface.contains(range.startContainer) || !surface.contains(range.endContainer)) {
            return false;
        }

        var head = document.createRange();
        var tail = document.createRange();

        head.setStart(surface, 0);
        head.setEnd(range.startContainer, range.startOffset);
        tail.setStart(range.endContainer, range.endOffset);
        tail.setEnd(surface, surface.childNodes.length);

        return !hasWords(head.cloneContents()) && !hasWords(tail.cloneContents());
    }

    // ── The format bar and the link tip ────────────────────────────────

    var bar = null;
    var tip = null;
    var barTimer = null;

    function surfaceOf(node) {
        var element = node && (node.nodeType === 1 ? node : node.parentNode);

        return element && element.closest ? element.closest('.ws-rich-surface') : null;
    }

    function selectionRange() {
        var selection = window.getSelection();

        return (selection && selection.rangeCount) ? selection.getRangeAt(0) : null;
    }

    // Kept in the modal when a surface is in one: its focus trap would take
    // the focus back from a box outside it.
    function floatingHost(surface) {
        var modal = surface ? surface.closest('.dialog') : null;

        return modal || document.body;
    }

    function place(box, rect, below) {
        var width = box.offsetWidth;
        var height = box.offsetHeight;
        var left = rect.left + (rect.width / 2) - (width / 2);
        var top = below ? rect.bottom + 8 : rect.top - height - 8;

        // The other side when there is no room: the writing box sits at the
        // foot of the window, the cells of a table near its head.
        if (below && (top + height > window.innerHeight - 8) && (rect.top - height - 8 >= 8)) {
            top = rect.top - height - 8;
        } else if (!below && (top < 8)) {
            top = rect.bottom + 8;
        }

        box.style.left = Math.max(8, Math.min(left, window.innerWidth - width - 8)) + 'px';
        box.style.top = Math.max(8, Math.min(top, window.innerHeight - height - 8)) + 'px';
    }

    function hideBar() {
        if (bar) {
            bar.remove();
            bar = null;
        }
    }

    function hideTip() {
        if (tip) {
            // Matches painted by the find bar go with it.
            if (tip.wsFindSurface) {
                findPaint(null, null);
            }

            tip.remove();
            tip = null;
        }
    }

    function insideCode(range) {
        var node = range.commonAncestorContainer;
        var element = node.nodeType === 1 ? node : node.parentNode;

        return element && element.closest ? element.closest('code') : null;
    }

    function showBar() {
        var range = selectionRange();
        var surface = range ? surfaceOf(range.commonAncestorContainer) : null;

        if (!range || range.collapsed || !surface || tip) {
            hideBar();
            return;
        }

        var rect = range.getBoundingClientRect();

        if (!rect || (rect.width === 0 && rect.height === 0)) {
            hideBar();
            return;
        }

        hideBar();
        bar = el('div', 'ws-format-bar shadow');
        bar.setAttribute('role', 'toolbar');

        var state = marksAt(surface, range);

        [
            ['bold', 'bi-type-bold', t('fmt_bold')],
            ['italic', 'bi-type-italic', t('fmt_italic')],
            ['strike', 'bi-type-strikethrough', t('fmt_strike')],
            ['highlight', 'bi-highlighter', t('fmt_highlight')],
            ['code', 'bi-code', t('fmt_code')],
            ['link', 'bi-link-45deg', t('fmt_link')]
        ].forEach(function (entry) {
            var tool = button('ws-format-tool', '', entry[1], entry[2]);
            var active = (entry[0] !== 'link') && state[entry[0]];

            tool.classList.toggle('active', active);

            if (entry[0] !== 'link') {
                tool.setAttribute('aria-pressed', active ? 'true' : 'false');
            }

            // mousedown is prevented, so the selection stays where it is;
            // the tool acts on click, so a press can still be slid off and
            // a click-only activation (a screen reader's) works.
            tool.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });

            tool.addEventListener('click', function (event) {
                event.preventDefault();

                // A new link over the selection, even where it starts in one.
                if (entry[0] === 'link') {
                    openLink(surface, null);
                    return;
                }

                formatSurface(surface, entry[0]);
                window.setTimeout(showBar, 0);
            });

            bar.appendChild(tool);
        });

        floatingHost(surface).appendChild(bar);
        place(bar, rect, touchScreen());
    }

    function scheduleBar() {
        window.clearTimeout(barTimer);
        barTimer = window.setTimeout(showBar, 140);
    }

    // The words a link shows, from the tip's Text field (typed), the words
    // it was filled with (shown: the selection's or the link's own, '' at a
    // caret) and the address. null when the shown words are kept as they
    // are, with their marks and chips; else what is typed on one line, or
    // the address when the field is left empty.
    function linkText(typed, shown, url) {
        var text = String(typed).replace(/\s+/g, ' ').trim();
        var before = String(shown).replace(/\s+/g, ' ').trim();

        if ((before !== '') && (text === before)) {
            return null;
        }

        return text || String(url).replace(/^mailto:/, '');
    }

    // Where the selection or the caret is drawn. A caret on an empty line
    // has no box of its own: the letter or the node beside it gives the
    // place, and the first line of an empty box its top.
    function caretRect(surface, range) {
        var rect = range ? range.getBoundingClientRect() : null;

        if (rect && rect.height) {
            return rect;
        }

        var at = range ? range.startContainer : null;
        var length = at ? ((at.nodeType === 3) ? at.nodeValue.length : at.childNodes.length) : 0;

        if (at && length && surface.contains(at)) {
            var beside = document.createRange();
            var from = Math.min(range.startOffset, length - 1);

            beside.setStart(at, from);
            beside.setEnd(at, from + 1);
            rect = beside.getBoundingClientRect();

            if (rect.height) {
                return rect;
            }
        }

        var box = surface.getBoundingClientRect();

        return { left: box.left, width: box.width, top: box.top, bottom: Math.min(box.bottom, box.top + 28) };
    }

    // The link tip: for a new link over the selection, or for the link that
    // was double-clicked. Its Text field holds the words the link shows.
    function openLink(surface, anchor) {
        var range = selectionRange();
        var saved = range ? range.cloneRange() : null;
        var backward = selectionBackward();
        var rect = anchor ? anchor.getBoundingClientRect() : caretRect(surface, range);
        var shown = anchor ? anchor.textContent : ((saved && surface.contains(saved.commonAncestorContainer)) ? saved.toString() : '');

        hideBar();
        hideTip();

        tip = el('div', 'ws-link-tip shadow');

        var form = el('form', 'd-flex flex-column gap-1');
        var words = el('input', tipFieldClass(touchScreen()));
        var line = el('div', 'd-flex align-items-center gap-1');
        var input = el('input', tipFieldClass(touchScreen()));

        words.type = 'text';
        words.placeholder = t('link_text');
        words.setAttribute('aria-label', t('link_text'));
        words.value = shown.replace(/\s+/g, ' ').trim();
        form.appendChild(words);

        input.type = 'text';
        input.placeholder = t('link_placeholder');
        input.setAttribute('aria-label', t('fmt_link'));
        input.value = anchor ? (anchor.getAttribute('href') || '') : '';
        line.appendChild(input);
        form.appendChild(line);

        var save = button('pg-button pg-button-fill pg-button-sm', '', 'bi-check2', t('link_save'));
        save.type = 'submit';
        line.appendChild(save);

        if (anchor) {
            var open = button('pg-icon-button pg-icon-button-sm', '', 'bi-box-arrow-up-right', t('link_open'));
            open.addEventListener('click', function () {
                var url = cleanUrl(anchor.getAttribute('href'));

                if (url) {
                    window.open(url, '_blank', 'noopener');
                }
            });
            line.appendChild(open);

            var unlink = button('pg-icon-button pg-icon-button-sm', '', 'bi-link', t('link_remove'));
            unlink.addEventListener('click', function () {
                changed(surface, function () {
                    if (!anchor.parentNode) {
                        return false;
                    }

                    anchor.replaceWith.apply(anchor, Array.prototype.slice.call(anchor.childNodes));
                    return true;
                });
                hideTip();
                surface.focus();
            });
            line.appendChild(unlink);
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var url = cleanUrl(input.value);

            if (!url) {
                input.classList.add('is-invalid');
                input.title = t('link_invalid');
                input.focus();
                return;
            }

            var text = linkText(words.value, shown, url);

            changed(surface, function () {
                if (anchor) {
                    if (!anchor.parentNode) {
                        return false;
                    }

                    anchor.setAttribute('href', url);

                    if (text !== null) {
                        anchor.textContent = text;
                    }

                    return true;
                }

                if (!saved) {
                    return false;
                }

                surface.focus();

                var selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(saved);

                if (!saved.collapsed && (text === null)) {
                    return linkRange(surface, saved, url, backward);
                }

                // New words replace the selection, if any, as one link.
                var link = el('a', '', text);
                link.href = url;
                saved.deleteContents();
                saved.insertNode(link);
                saved.setStartAfter(link);
                saved.collapse(true);
                selection.removeAllRanges();
                selection.addRange(saved);

                return true;
            });

            hideTip();
            surface.focus();
        });

        form.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                hideTip();
                surface.focus();

                // Back where it was: the fields took the selection, and the
                // focus alone puts the caret at the start of the text.
                if (saved && surface.contains(saved.startContainer) && surface.contains(saved.endContainer)) {
                    select(saved.startContainer, saved.startOffset, saved.endContainer, saved.endOffset, backward);
                }
            }
        });

        tip.appendChild(form);
        floatingHost(surface).appendChild(tip);
        place(tip, rect, true);

        // After a resize the text has moved: the link or the caret is asked
        // again where it stands.
        var mine = tip;

        mine.wsPlace = function () {
            var at = (anchor && anchor.isConnected) ? anchor.getBoundingClientRect() : caretRect(surface, saved);

            place(mine, at, true);
        };
        window.setTimeout(function () { input.focus(); input.select(); }, 0);
    }

    document.addEventListener('selectionchange', function () {
        if (!tip) {
            scheduleBar();
        }

        // Each writing box remembers its caret as it moves, for what a button
        // or a window inserts later: by the time the box hears its blur, a
        // window that took the focus has already moved the selection into it.
        var range = selectionRange();
        var element = range ? (range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentNode) : null;
        var box = (element && element.closest) ? element.closest('.ws-rich') : null;

        // Marks waiting at a caret are forgotten once the caret moves on.
        if (waitingIn && !waiting(waitingIn, range)) {
            forgetWaiting();
        }

        if (box && box.wsEditor) {
            box.wsEditor.savedRange = range.cloneRange();
            box.wsEditor.savedBackward = selectionBackward();
            notifySoon(box.wsEditor);
        }
    });

    // The rows of tools hear of the caret once a frame, however often the
    // selection moves while a word is typed or dragged over.
    var notifyQueue = [];
    var notifyFrame = 0;

    function notifySoon(editor) {
        if (notifyQueue.indexOf(editor) === -1) {
            notifyQueue.push(editor);
        }

        if (notifyFrame) {
            return;
        }

        var flush = function () {
            var queued = notifyQueue;

            notifyQueue = [];
            notifyFrame = 0;
            queued.forEach(function (one) { one.notify(); });
        };

        notifyFrame = window.requestAnimationFrame ? window.requestAnimationFrame(flush) : window.setTimeout(flush, 16);
    }

    // The find bar stays while its box's text is clicked: it is part of the
    // box.
    document.addEventListener('mousedown', function (event) {
        if (tip && !tip.contains(event.target) && !(tip.wsFindSurface && tip.wsFindSurface.contains(event.target))) {
            hideTip();
        }
    }, true);

    // Every tip stays through a resize, for what is typed in it: a tablet is
    // turned, or its keyboard opens. The find bar is placed by the style
    // sheet; the others are placed again at the text they were opened for.
    window.addEventListener('resize', function () {
        hideBar();

        if (tip && tip.wsPlace) {
            tip.wsPlace();
        }
    });

    document.addEventListener('scroll', function (event) {
        if (bar && !(event.target && event.target.closest && event.target.closest('.ws-format-bar'))) {
            hideBar();
        }
    }, true);

    // A shortcut ('Control+Shift+X') as the toolbar titles write it:
    // Ctrl+Shift+X, or ⌘Shift+X on a Mac.
    function keyLabel(keys, mac) {
        var label = String(keys).replace(/Control\+/g, 'Ctrl+');

        return mac ? label.replace(/Ctrl\+/g, '⌘').replace(/Alt\+/g, '⌥') : label;
    }

    // What the shortcut sheet lists, as [keys, label key]: the marks, undo
    // and redo, Enter as the box takes it where the box is an Editor (send:
    // true when Enter sends, as in the composer; 'ctrl' when Ctrl+Enter
    // sends, as in its expanded box), Ctrl+F in an Editor (channel: true in a
    // message box, where it searches the channel), find and replace (Ctrl+H,
    // Cmd+Option+F when mac is true) and the sheet itself.
    function shortcutRows(send, editor, channel, mac) {
        var rows = [
            ['Control+B', 'fmt_bold'],
            ['Control+I', 'fmt_italic'],
            ['Control+Shift+X', 'fmt_strike'],
            ['Control+Shift+H', 'fmt_highlight'],
            ['Control+E', 'fmt_code'],
            ['Control+K', 'fmt_link'],
            ['Control+Z', 'keys_undo'],
            ['Control+Y', 'keys_redo']
        ];

        if (editor && (send === 'ctrl')) {
            rows.push(['Enter', 'keys_newline']);
            rows.push(['Control+Enter', 'keys_send']);
        } else if (editor) {
            rows.push(['Enter', send ? 'keys_send' : 'keys_newline']);
            rows.push(['Shift+Enter', 'keys_newline']);
        }

        if (editor) {
            rows.push(['Control+F', channel ? 'find_channel' : 'find_title']);
            rows.push([mac ? 'Control+Alt+F' : 'Control+H', 'find_and_replace']);
        }

        rows.push(['Control+/', 'keys_title']);

        return rows;
    }

    // The shortcut sheet (Ctrl+/), by the surface, with the autoformat
    // switch under a writing box's keys; Escape or its close button takes
    // the focus back to the surface, at the caret it had.
    function openKeys(surface) {
        var range = selectionRange();
        var saved = (range && surface.contains(range.startContainer)) ? range.cloneRange() : null;
        var editor = surface.wsEditor || null;
        var send = (editor && editor.options.onEnter) ? (editor.expanded ? 'ctrl' : !touchScreen()) : false;
        var rows = shortcutRows(send, !!editor, !!(editor && !editor.expanded && channelHere(editor)), MAC);

        hideBar();
        hideTip();

        tip = el('div', 'ws-link-tip ws-keys-sheet shadow');
        tip.setAttribute('role', 'dialog');
        tip.setAttribute('aria-label', t('keys_title'));
        tip.tabIndex = -1;

        var back = function () {
            hideTip();
            surface.focus();

            if (saved) {
                var selection = window.getSelection();

                selection.removeAllRanges();
                selection.addRange(saved);
            }
        };

        var head = el('div', 'd-flex align-items-center justify-content-between gap-3 mb-1');
        var close = button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('keys_close'));

        head.appendChild(el('strong', 'small', t('keys_title')));
        close.addEventListener('click', back);
        head.appendChild(close);
        tip.appendChild(head);

        var table = el('table', 'table table-sm small mb-0');
        var body = el('tbody');

        rows.forEach(function (row) {
            var tr = el('tr');
            var keys = el('td', 'text-nowrap');

            keys.appendChild(el('kbd', '', keyLabel(row[0], MAC)));
            tr.appendChild(keys);
            tr.appendChild(el('td', '', t(row[1])));
            body.appendChild(tr);
        });

        table.appendChild(body);
        tip.appendChild(table);

        // The viewer's own switch for the autoformat of the writing boxes.
        if (editor) {
            var field = el('div', 'form-field mt-2 mb-0');
            var input = el('input', '');
            var caption = el('label', 'small', t('keys_autoformat'));

            input.type = 'checkbox';
            input.id = 'ws-autoformat-' + Math.random().toString(36).slice(2);
            input.setAttribute('role', 'switch');
            input.checked = autoformatOn();
            caption.htmlFor = input.id;
            input.addEventListener('change', function () { autoformatSet(input.checked); });
            field.appendChild(el('div', 'switch')).appendChild(input);
            field.appendChild(caption);
            field.appendChild(el('div', 'form-text mt-0', keyLabel(t('keys_autoformat_help'), MAC)));
            tip.appendChild(field);
        }

        tip.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                back();
            }
        });

        floatingHost(surface).appendChild(tip);
        place(tip, surface.getBoundingClientRect(), false);

        var mine = tip;

        mine.wsPlace = function () {
            place(mine, surface.getBoundingClientRect(), false);
        };
        tip.focus();
    }

    // ── Find and replace in a writing box (Ctrl+F) ─────────────────────

    // The text as a search without "Match case" compares it, one letter for
    // one: small letters, the dotted and dotless i of Turkish both as i, a
    // letter whose small form is longer (İ in some engines) kept as it is.
    function findFold(text) {
        var out = '';

        for (var i = 0; i < text.length; i++) {
            var letter = text.charAt(i);
            var small = /[Iİı]/.test(letter) ? 'i' : letter.toLowerCase();

            out += (small.length === 1) ? small : letter;
        }

        return out;
    }

    // Where the query occurs in the text, as [start, end] pairs from left to
    // right, never overlapping; none for an empty query.
    function findMatches(text, query, matchCase) {
        var found = [];
        var hay = matchCase ? String(text) : findFold(String(text));
        var needle = matchCase ? String(query) : findFold(String(query));
        var at = needle ? hay.indexOf(needle) : -1;

        while (at !== -1) {
            found.push([at, at + needle.length]);
            at = hay.indexOf(needle, at + needle.length);
        }

        return found;
    }

    // The box's text pieces (its text nodes in order, as found by
    // findSegments()) after the matches, given over the pieces joined, are
    // replaced: a match's replacement goes into the piece it starts in and
    // the rest of the match is cut from the pieces after it, so the marks
    // around each piece stay where they were.
    function findReplace(segments, matches, replacement) {
        var out = segments.slice();
        var starts = [];
        var pos = 0;

        segments.forEach(function (piece) {
            starts.push(pos);
            pos += piece.length;
        });

        // From the last match back, so the offsets before it still hold.
        for (var m = matches.length - 1; m >= 0; m--) {
            var a = matches[m][0];
            var b = matches[m][1];

            for (var i = segments.length - 1; i >= 0; i--) {
                var s0 = starts[i];
                var s1 = s0 + segments[i].length;

                if ((s1 <= a) || (s0 >= b)) {
                    continue;
                }

                var put = ((a >= s0) && (a < s1)) ? replacement : '';

                out[i] = out[i].slice(0, Math.max(a, s0) - s0) + put + out[i].slice(Math.min(b, s1) - s0);
            }
        }

        return out;
    }

    // The text nodes of a box in order, as [{ node, text }]. A line break, a
    // block's edge, a chip, a card or a shown result is a '\n' piece with no
    // node: a search (one line) never runs across it and never changes it.
    function findSegments(surface) {
        var list = [];
        var cut = function () {
            if (list.length && (list[list.length - 1].node !== null)) {
                list.push({ node: null, text: '\n' });
            }
        };
        var walk = function (parent) {
            Array.prototype.forEach.call(parent.childNodes, function (child) {
                if (child.nodeType === 3) {
                    list.push({ node: child, text: child.nodeValue });
                    return;
                }

                if (child.nodeType !== 1) {
                    return;
                }

                if ((child.tagName === 'BR') || child.hasAttribute('data-ws-skip') || child.hasAttribute('data-token') || (child.getAttribute('contenteditable') === 'false')) {
                    cut();
                    return;
                }

                var block = /^(P|DIV|LI|UL|OL|BLOCKQUOTE|H[1-6]|PRE|TABLE|TR|TD|TH)$/.test(child.tagName);

                if (block) {
                    cut();
                }

                walk(child);

                if (block) {
                    cut();
                }
            });
        };

        walk(surface);

        return list;
    }

    // A DOM range over the flat offsets [start, end] of the pieces.
    function findRange(list, match) {
        var range = document.createRange();
        var pos = 0;
        var started = false;

        for (var i = 0; i < list.length; i++) {
            var end = pos + list[i].text.length;

            if (list[i].node && !started && (match[0] >= pos) && (match[0] < end)) {
                range.setStart(list[i].node, match[0] - pos);
                started = true;
            }

            if (list[i].node && started && (match[1] > pos) && (match[1] <= end)) {
                range.setEnd(list[i].node, match[1] - pos);
                return range;
            }

            pos = end;
        }

        return null;
    }

    function findPaint(all, current) {
        if (!(window.CSS && CSS.highlights && window.Highlight)) {
            return;
        }

        CSS.highlights.delete('ws-find');
        CSS.highlights.delete('ws-find-current');

        if (all && all.length) {
            var paint = new Highlight();

            all.forEach(function (range) { paint.add(range); });
            CSS.highlights.set('ws-find', paint);
        }

        if (current) {
            CSS.highlights.set('ws-find-current', new Highlight(current));
        }
    }

    // The match to go on to after a replacement ending at the flat offset
    // at: the first that starts there or later, else the first in the box.
    // Without it a replacement that holds the query (a word's case changed,
    // "cat" to "cats") was found and replaced again on every press.
    function findAfter(matches, at) {
        for (var i = 0; i < matches.length; i++) {
            if (matches[i][0] >= at) {
                return i;
            }
        }

        return 0;
    }

    // How far a scroller whose visible part runs from top to bottom (screen
    // pixels) moves to show rect with some room around it: 0 while it is in
    // view, its top first when it is taller than the view.
    function findScrollBy(rect, top, bottom) {
        var room = 16;

        if (rect.top < top + room) {
            return rect.top - top - room;
        }

        if (rect.bottom > bottom - room) {
            return Math.min(rect.bottom - bottom + room, rect.top - top - room);
        }

        return 0;
    }

    // Brings a match into view in every scroller around it. The box's lines
    // are text nodes beside <br>s, so the node's parent is often the box
    // itself; scrolling that into view left a match below the fold hidden.
    // A sticky bar inside the scroller covers the top of its view.
    function findReveal(range, bar) {
        var node = range.startContainer.parentNode;

        while (node && (node.nodeType === 1)) {
            var style = window.getComputedStyle(node);

            if (/(auto|scroll)/.test(style.overflowY) && (node.scrollHeight > node.clientHeight)) {
                var view = node.getBoundingClientRect();
                var top = view.top + ((bar && bar.classList.contains('is-sticky') && node.contains(bar)) ? bar.offsetHeight : 0);

                node.scrollTop += findScrollBy(range.getBoundingClientRect(), top, view.bottom);
            }

            node = node.parentNode;
        }

        var by = findScrollBy(range.getBoundingClientRect(), 0, window.innerHeight);

        if (by) {
            window.scrollBy(0, by);
        }
    }

    // The channel a message box writes into, as the search palette reads it
    // (assets/js/workspace_palette.js, PGWsKit.here()): the composer is the
    // only Editor whose Enter sends. Null in a note, a drawer's box and
    // wherever the palette is not on the page.
    function channelHere(editor) {
        if (!editor || !editor.options.onEnter || !window.PGWsPalette || !window.PGWsKit || !window.PGWsKit.here) {
            return null;
        }

        var here = window.PGWsKit.here();

        return (here && here.id) ? here : null;
    }

    // Ctrl+F in a message box: the search palette narrowed to the channel
    // (its discussions included), a one-line selection as its words.
    function searchChannel(surface, words) {
        var range = selectionRange();
        var picked = (typeof words === 'string') ? words
            : ((range && !range.collapsed && surface.contains(range.commonAncestorContainer)) ? range.toString() : '');

        hideBar();
        hideTip();
        window.PGWsPalette.open((picked && (picked.indexOf('\n') === -1)) ? { scope: 'here', query: picked } : { scope: 'here' });
    }

    // The find bar of a writing box: its first row, the Find field with the
    // count inside it, previous, next, Match case, Replace (which unfolds
    // the Replace with row) and Close. Matches are painted with the CSS
    // Custom Highlight API where the browser has it, the text and its
    // selection stay untouched while the bar is open; a replacement is a
    // step of the box's undo. Escape or the close button puts the focus back
    // with the current match selected. withReplace: opened by Ctrl+H, with
    // the Replace with row unfolded.
    function openFind(surface, withReplace) {
        var editor = surface.wsEditor;
        var range = selectionRange();
        var picked = (range && !range.collapsed && surface.contains(range.commonAncestorContainer)) ? range.toString() : '';
        var here = channelHere(editor);
        var index = 0;
        var list = [];
        var matches = [];

        hideBar();
        hideTip();

        tip = el('form', 'ws-find-bar');
        tip.setAttribute('role', 'search');
        tip.setAttribute('aria-label', t('find_title'));
        tip.wsFindSurface = surface;

        var mine = tip;
        var form = tip;
        var line = el('div', 'ws-find-row');
        var field = el('div', 'ws-find-field');
        var query = el('input', tipFieldClass(touchScreen()));
        var count = el('span', 'small fg-3 text-nowrap ws-find-count');
        var prev = button('pg-icon-button pg-icon-button-sm', '', 'bi-chevron-up', t('find_prev'));
        var next = button('pg-icon-button pg-icon-button-sm', '', 'bi-chevron-down', t('find_next'));
        var caseBox = button('pg-icon-button pg-icon-button-sm', '', 'bi-alphabet-uppercase', t('find_case'));
        var inChannel = here ? button('pg-button pg-button-quiet pg-button-sm ws-find-all d-none', t('find_in_channel', here.name), 'bi-search', '') : null;
        var unfold = button('pg-button pg-button-quiet pg-button-sm ws-find-open', '', 'bi-arrow-left-right', '');
        var close = button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('find_close'));
        var swap = el('div', 'ws-find-row d-none');
        var swapField = el('div', 'ws-find-field');
        var replace = el('input', tipFieldClass(touchScreen()));
        var one = button('pg-button pg-button-quiet pg-button-sm', t('find_replace'), '', '');
        var all = button('pg-button pg-button-quiet pg-button-sm', t('find_replace_all'), '', '');

        query.type = 'text';
        query.placeholder = t('find_title');
        query.setAttribute('aria-label', t('find_title'));
        query.value = (picked.indexOf('\n') === -1) ? picked : '';

        if (!query.value && editor.findQuery) {
            query.value = editor.findQuery;
        }

        count.setAttribute('role', 'status');
        count.setAttribute('aria-live', 'polite');
        field.appendChild(icon('bi-search'));
        field.appendChild(query);
        field.appendChild(count);
        line.appendChild(field);
        line.appendChild(prev);
        line.appendChild(next);

        caseBox.setAttribute('aria-pressed', editor.findCase ? 'true' : 'false');
        line.appendChild(caseBox);
        line.appendChild(el('span', 'ws-find-rule'));

        if (inChannel) {
            line.appendChild(inChannel);
        }

        // "Replace" names the row it unfolds; on a phone only its icon shows.
        unfold.appendChild(el('span', 'ws-find-word', t('find_replace')));
        unfold.title = t('find_replace');
        line.appendChild(unfold);
        line.appendChild(close);
        form.appendChild(line);

        replace.type = 'text';
        replace.placeholder = t('find_replace_with');
        replace.setAttribute('aria-label', t('find_replace_with'));
        replace.value = editor.findReplacement || '';
        swapField.appendChild(icon('bi-arrow-return-right'));
        swapField.appendChild(replace);
        swap.appendChild(swapField);
        swap.appendChild(one);
        swap.appendChild(all);
        form.appendChild(swap);

        var showReplace = function (open) {
            swap.classList.toggle('d-none', !open);
            unfold.classList.toggle('active', open);
            unfold.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        showReplace(!!withReplace);

        // Reads the box again (it may have changed under the bar), paints the
        // matches and says how many there are.
        var refresh = function (scroll) {
            var matchCase = caseBox.getAttribute('aria-pressed') === 'true';

            list = findSegments(surface);
            matches = findMatches(list.map(function (one) { return one.text; }).join(''), query.value, matchCase);
            editor.findQuery = query.value;
            editor.findCase = matchCase;
            editor.findReplacement = replace.value;

            if (index >= matches.length) {
                index = 0;
            }

            var ranges = matches.map(function (match) { return findRange(list, match); }).filter(Boolean);
            var current = matches.length ? findRange(list, matches[index]) : null;

            findPaint(ranges, current);
            count.textContent = matches.length ? t('find_count', index + 1, matches.length) : (query.value ? t('find_none') : '');
            [prev, next, one, all].forEach(function (control) { control.disabled = !matches.length; });

            // Nothing in the box: the channel's messages are a click away.
            if (inChannel) {
                inChannel.classList.toggle('d-none', !!matches.length || !query.value.trim());
            }

            if (scroll && current) {
                findReveal(current, mine);
            }
        };

        var step = function (by) {
            refresh(false);

            if (matches.length) {
                index = (index + by + matches.length) % matches.length;
                refresh(true);
            }
        };

        // Writes the new texts of the pieces into their nodes; a node left
        // empty goes, and so does a mark it leaves empty.
        var write = function (picks) {
            var texts = findReplace(list.map(function (one) { return one.text; }), picks, replace.value);

            return editor.change(function () {
                var done = false;

                list.forEach(function (one, i) {
                    if (!one.node || (texts[i] === one.text)) {
                        return;
                    }

                    done = true;

                    if (texts[i] !== '') {
                        one.node.nodeValue = texts[i];
                        return;
                    }

                    var parent = one.node.parentNode;

                    one.node.remove();

                    while (parent && (parent !== surface) && /^(B|I|S|MARK|CODE|A|STRONG|EM|DEL)$/.test(parent.tagName) && !parent.childNodes.length) {
                        var up = parent.parentNode;

                        parent.remove();
                        parent = up;
                    }
                });

                return done;
            });
        };

        var back = function () {
            var current = matches.length ? findRange(list, matches[index]) : null;

            findPaint(null, null);
            hideTip();
            surface.focus();

            if (current) {
                var selection = window.getSelection();

                selection.removeAllRanges();
                selection.addRange(current);
            }
        };

        query.addEventListener('input', function () { index = 0; refresh(true); });
        replace.addEventListener('input', function () { editor.findReplacement = replace.value; });
        caseBox.addEventListener('click', function () {
            caseBox.setAttribute('aria-pressed', (caseBox.getAttribute('aria-pressed') === 'true') ? 'false' : 'true');
            index = 0;
            refresh(true);
        });
        prev.addEventListener('click', function () { step(-1); });
        next.addEventListener('click', function () { step(1); });
        close.addEventListener('click', back);

        unfold.addEventListener('click', function () {
            var open = swap.classList.contains('d-none');

            showReplace(open);
            (open ? replace : query).focus();
        });

        if (inChannel) {
            inChannel.addEventListener('click', function () { searchChannel(surface, query.value.trim()); });
        }

        one.addEventListener('click', function () {
            refresh(false);

            if (matches.length) {
                var at = matches[index][0] + replace.value.length;

                write([matches[index]]);
                refresh(false);
                index = findAfter(matches, at);
                refresh(true);
            }
        });

        all.addEventListener('click', function () {
            refresh(false);

            if (matches.length) {
                write(matches);
                index = 0;
                refresh(false);
            }
        });

        // Enter finds the next match, Shift+Enter the one before; Enter in
        // the Replace with field replaces the current one. On a button Enter
        // stays the button's own: kept from it, a keyboard could not press
        // Replace all, Match case or Close. Ctrl+F and Ctrl+H (Cmd+Option+F
        // on a Mac) stay the bar's while it has the focus, where the browser
        // would open its own find or its history.
        form.addEventListener('submit', function (event) {
            event.preventDefault();
        });

        form.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                back();
                return;
            }

            if (findReplaceKey(event, MAC)) {
                event.preventDefault();
                event.stopPropagation();
                showReplace(true);
                replace.focus();
                replace.select();
                return;
            }

            if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && (String(event.key || '').toLowerCase() === 'f')) {
                event.preventDefault();
                event.stopPropagation();
                query.focus();
                query.select();
                return;
            }

            if ((event.key === 'Enter') && !event.isComposing && ((event.target === replace) || (event.target === query))) {
                event.preventDefault();

                if (event.target === replace) {
                    one.click();
                } else {
                    step(event.shiftKey ? -1 : 1);
                }
            }
        });

        // The box's own edits while the bar is open keep the count true.
        var heard = function () {
            if (tip === mine) {
                refresh(false);
            } else {
                findPaint(null, null);
                surface.removeEventListener('input', heard);
            }
        };

        surface.addEventListener('input', heard);

        // The message box's first row, out to its edges; elsewhere along the
        // top of the text, kept in view while the text scrolls.
        var box = surface.parentNode;

        if (box && box.classList && box.classList.contains('ws-composer')) {
            box.insertBefore(tip, box.firstChild);
        } else if (box) {
            tip.classList.add('is-sticky');
            box.insertBefore(tip, surface);
        }

        refresh(true);
        query.focus();
        query.select();
    }

    // Is this key Ctrl+H (Cmd+Option+F on a Mac, where Cmd+H hides the
    // application and Cmd+Shift+H is the highlight)?
    function findReplaceKey(event, mac) {
        var key = String(event.key || '').toLowerCase();

        if (mac) {
            return !!event.metaKey && !!event.altKey && !event.shiftKey && !event.ctrlKey && ((event.code === 'KeyF') || (key === 'f'));
        }

        return !!event.ctrlKey && !event.altKey && !event.shiftKey && !event.metaKey && (key === 'h');
    }

    // The mark a Ctrl (Cmd) key gives, or '': B, I, E (code) and K (link)
    // without Shift, X (strike) and H (highlight) with it. Ctrl+Shift+B,
    // I, E and K stay the browser's own (bookmarks bar, developer tools,
    // the console).
    function markKey(key, shift) {
        var keys = shift ? { x: 'strike', h: 'highlight' } : { b: 'bold', i: 'italic', e: 'code', k: 'link' };

        return Object.prototype.hasOwnProperty.call(keys, key) ? keys[key] : '';
    }

    // Keyboard shortcuts in any writing surface: Ctrl+B, Ctrl+I,
    // Ctrl+Shift+X, Ctrl+Shift+H (highlight), Ctrl+E (code), Ctrl+K (link),
    // Ctrl+/ (the shortcut sheet) and, in a writing box, Ctrl+F (the
    // channel's search in a message box, find and replace elsewhere) and
    // Ctrl+H (find and replace), Cmd on a Mac.
    function shortcut(surface, event) {
        // Find and replace in a writing box, before the Alt guard: a Mac's
        // key for it holds Option.
        if (surface.wsEditor && findReplaceKey(event, MAC)) {
            event.preventDefault();
            event.stopPropagation();
            openFind(surface, true);

            return true;
        }

        if (!(event.ctrlKey || event.metaKey) || event.altKey) {
            return false;
        }

        var key = String(event.key || '').toLowerCase();

        // "/" is a shifted key on many layouts (Shift+7 on Turkish Q).
        if ((key === '/') || (event.code === 'NumpadDivide')) {
            event.preventDefault();
            event.stopPropagation();
            openKeys(surface);

            return true;
        }

        // Ctrl+F in a channel's or discussion's message box searches the
        // channel; in a note, the expanded box and a drawer's box it finds in
        // the box. Anywhere else, and in a table cell or a one-line field,
        // the browser's own find runs.
        if ((key === 'f') && !event.shiftKey && surface.wsEditor) {
            event.preventDefault();
            event.stopPropagation();

            if (channelHere(surface.wsEditor) && !surface.wsEditor.expanded) {
                searchChannel(surface);
            } else {
                openFind(surface, false);
            }

            return true;
        }

        var name = markKey(key, !!event.shiftKey);

        if (!name) {
            return false;
        }

        // Kept from the page's own shortcuts: Ctrl+K there opens the search.
        event.preventDefault();
        event.stopPropagation();
        formatSurface(surface, name);

        return true;
    }

    // The files of a paste a box takes: none when the clipboard holds words
    // (Word puts a picture of the text itself beside them, and the words are
    // pasted), else its pictures, or every file for a box that takes any
    // (the conversation's writing box, where they wait for Send).
    function pastedFiles(files, text, anyFile) {
        if (String(text || '').trim() !== '') {
            return [];
        }

        return (files || []).filter(function (file) {
            return anyFile || /^image\//.test((file && file.type) || '');
        });
    }

    // A paste into a surface. A one-line field, a table cell and Ctrl+Shift+V
    // take plain text; a writing box reads the clipboard first (pasteSmart()).
    // Files go to a box made with pasteFiles (a note attaches them, the
    // conversation's box keeps them waiting for Send); the browser's own
    // paste never runs on them, so no picture is left in a box that cannot
    // send it.
    function paste(surface, event, singleLine) {
        var data = event.clipboardData;
        var editor = singleLine ? null : (surface.wsEditor || null);
        var plain = surface.wsPlainPaste;

        surface.wsPlainPaste = false;

        if (!data) {
            return;
        }

        var text = String(data.getData('text/plain') || '').replace(/\r\n?/g, '\n');
        var files = Array.prototype.slice.call(data.files || []);

        event.preventDefault();

        if (files.length && (text.trim() === '')) {
            var take = editor ? editor.options.pasteFiles : null;
            var taken = take ? pastedFiles(files, text, !!editor.options.pasteAnyFile) : [];

            if (taken.length) {
                take(taken);
            }

            return;
        }

        if (editor && !plain && editor.pasteSmart(text, String(data.getData('text/html') || ''))) {
            return;
        }

        pastePlain(text, singleLine);
    }

    // HTML from the clipboard as the stored markup, read in a detached
    // document: DOMParser runs no script and loads nothing, and the document
    // is never put in the page.
    function pasteHtml(html, headings) {
        try {
            var doc = new DOMParser().parseFromString(html, 'text/html');

            return (doc && doc.body) ? pasteMarkup(doc.body, headings) : '';
        } catch (error) {
            return '';
        }
    }

    // What the screen adds to a drawn message and its writer did not write:
    // who ticked an item and the task made of it, a code block's head, the
    // status and details of a record's card, the card of a submitted form.
    var DRAWN_ONLY = /(?:^|\s)(?:ws-check-who|ws-check-task|ws-check-make|ws-code-head|ws-tag-card-status|ws-tag-card-meta|ws-form-card)(?:\s|$)/;

    // The tag a chip or a tag card's head stands for (data-ws-ref, "kind:id"),
    // '' for any other node. People, departments and applications are
    // mentioned with @, every record with # (ws_tokens_normalise()).
    function drawnTag(node) {
        var ref = (node.nodeType === 1) ? String(node.getAttribute('data-ws-ref') || '') : '';

        if (!/^[a-z_]+:[0-9]{1,10}$/.test(ref)) {
            return '';
        }

        return '<' + (/^(?:user|dept|app):/.test(ref) ? '@' : '#') + ref + '>';
    }

    // A node of a drawn message as the paste walk reads it: a chip becomes
    // its tag, whose name goes into labels, and what only the screen adds is
    // left out (null). Words that spell a tag lose their brackets: only a
    // chip is a tag, so a mail's or a guest's text cannot mention anybody.
    function drawnNode(node, labels) {
        var text = function (value) {
            return { nodeType: 3, nodeName: '#text', nodeValue: value, childNodes: [] };
        };

        if (node.nodeType === 3) {
            return text(String(node.nodeValue || '').replace(/<([@#][a-z_]+:[0-9]{1,10})>/g, '$1'));
        }

        if (node.nodeType !== 1) {
            return null;
        }

        var name = String(node.nodeName).toUpperCase();
        var kind = String(node.getAttribute('class') || '');
        var token = drawnTag(node);

        if (token) {
            labels[token] = pasteWords(node).replace(/\s+/g, ' ').trim();

            return text(token);
        }

        if (DRAWN_ONLY.test(kind)) {
            return null;
        }

        var children = [];

        Array.prototype.forEach.call(node.childNodes || [], function (child) {
            var read = drawnNode(child, labels);

            if (read) {
                children.push(read);
            }
        });

        // A block's title is written on a line of its own above it.
        if (/(?:^|\s)ws-block-title(?:\s|$)/.test(kind)) {
            children.unshift(text('::: '));
        }

        // An address linked as itself was written as the address alone.
        if (name === 'A' && children.length === 1 && children[0].nodeValue === node.getAttribute('href')) {
            return children[0];
        }

        return {
            nodeType: 1,
            nodeName: name,
            nodeValue: null,
            childNodes: children,
            getAttribute: function (key) { return node.getAttribute(key); }
        };
    }

    // A message as it is drawn for this reader (ws_render_body()), back as
    // stored markup with the names of its tags: nothing the reader does not
    // see already.
    function drawnMarkup(root) {
        var labels = {};
        var tree = drawnNode(root, labels);

        return { markup: tree ? pasteMarkup(tree, false) : '', labels: labels };
    }

    function fromDrawn(html) {
        try {
            var doc = new DOMParser().parseFromString(String(html || ''), 'text/html');

            return (doc && doc.body) ? drawnMarkup(doc.body) : { markup: '', labels: {} };
        } catch (error) {
            return { markup: '', labels: {} };
        }
    }

    // Plain text at the caret, line by line: given a line break, insertText
    // makes a <div> of each line, which is no line of the box.
    function pastePlain(text, singleLine) {
        if (singleLine) {
            command('insertText', text.replace(/\s*\n\s*/g, ' '));
            return;
        }

        text.split('\n').forEach(function (line, index) {
            if (index > 0) {
                lineBreak();
            }

            if (line !== '') {
                command('insertText', line);
            }
        });
    }

    function lineBreak() {
        if (command('insertLineBreak')) {
            return;
        }

        command('insertHTML', '<br>');
    }

    // The caret where a text is dropped: the browser shows it there while
    // dragging, but the selection stays where it was, and a dropped text
    // went in there, over the words selected. Not inside a tag or a card.
    function dropCaret(surface, event) {
        var range = null;

        try {
            if (document.caretPositionFromPoint) {
                var at = document.caretPositionFromPoint(event.clientX, event.clientY);

                if (at && at.offsetNode) {
                    range = document.createRange();
                    range.setStart(at.offsetNode, at.offset);
                }
            } else if (document.caretRangeFromPoint) {
                range = document.caretRangeFromPoint(event.clientX, event.clientY);
            }
        } catch (error) {
            range = null;
        }

        var node = range ? range.startContainer : null;
        var inside = node && ((node.nodeType === 1) ? node : node.parentNode);

        var locked = (inside && inside.closest) ? inside.closest('[contenteditable="false"]') : null;

        if (!inside || !surface.contains(inside) || (locked && surface.contains(locked))) {
            return false;
        }

        surface.focus();
        range.collapse(true);

        var selection = window.getSelection();

        selection.removeAllRanges();
        selection.addRange(range);

        return true;
    }

    // Any contenteditable surface of this file: shortcuts, plain paste,
    // double-click on a link.
    function bindSurface(surface, singleLine) {
        surface.classList.add('ws-rich-surface');

        surface.addEventListener('keydown', function (event) {
            // Ctrl+Shift+V (Cmd on a Mac) pastes plain text, as before.
            surface.wsPlainPaste = (event.ctrlKey || event.metaKey) && event.shiftKey && (String(event.key || '').toLowerCase() === 'v');
            shortcut(surface, event);
        });

        // Letters typed where a mark waits go into it; the browser's own
        // format commands (its menu, a key of its own) take the buttons' way.
        surface.addEventListener('beforeinput', function (event) {
            var type = event.inputType || '';
            var formats = { formatBold: 'bold', formatItalic: 'italic', formatStrikeThrough: 'strike' };

            if ((type === 'insertText') && surface.wsMarks && event.data && !event.isComposing) {
                if (typeMarked(surface, event.data)) {
                    event.preventDefault();
                    surface.dispatchEvent(new Event('input', { bubbles: true }));
                }

                return;
            }

            if (Object.prototype.hasOwnProperty.call(formats, type)) {
                event.preventDefault();
                formatSurface(surface, formats[type]);
            }
        });

        // A composed word comes as composition text, never as insertText, and
        // the browser's own composition is left to run as it is (changing the
        // nodes under it breaks the IME): marks waiting at its caret are held
        // through it and put on the word once it is done.
        surface.addEventListener('compositionstart', function () {
            if (surface.wsMarks && !waiting(surface, selectionRange())) {
                forgetWaiting();
            }

            surface.wsComposing = true;
        });

        surface.addEventListener('compositionend', function () {
            surface.wsComposing = false;

            if (surface.wsMarks && composedMarked(surface)) {
                surface.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });

        surface.addEventListener('paste', function (event) {
            paste(surface, event, singleLine);
        });

        // A drag that starts in the box itself is the box's own words: their
        // plain text would replace them where they stand, losing their marks
        // and tags, so that drop changes nothing.
        surface.addEventListener('dragstart', function () {
            surface.wsDragging = true;
        });

        surface.addEventListener('dragend', function () {
            surface.wsDragging = false;
        });

        surface.addEventListener('drop', function (event) {
            var data = event.dataTransfer;

            if (data && !(data.files && data.files.length) && data.getData('text/plain')) {
                event.preventDefault();

                if (surface.wsDragging) {
                    surface.wsDragging = false;
                    return;
                }

                dropCaret(surface, event);
                pastePlain(String(data.getData('text/plain')).replace(/\s*\n\s*/g, '\n'), singleLine);
            }
        });

        surface.addEventListener('dblclick', function (event) {
            var anchor = event.target.closest ? event.target.closest('a') : null;

            if (anchor && surface.contains(anchor)) {
                event.preventDefault();
                openLink(surface, anchor);
            }
        });

        // A link in the box is not followed on click.
        surface.addEventListener('click', function (event) {
            if (event.target.closest && event.target.closest('a')) {
                event.preventDefault();
            }
        });
    }

    // ── The channel's writing box ──────────────────────────────────────

    /**
     * options: placeholder, previews (cards drawn as what they hold, see
     * drawPreviews), onInput(), onEnter(event), onKeydown(event) → true when
     * handled, onBlockOpen(kind, markup, done), onHistory(canUndo, canRedo),
     * headings (a note's box: "# " to "### " lines are headings, "---" a
     * rule, as the server draws a note), messageRefs (a message box: a
     * pasted message tag or link of a message becomes its chip),
     * pasteFiles(files) (the files a paste with no words carries: pictures,
     * or every file with pasteAnyFile; see paste())
     *
     * A box with onEnter sends on Enter; its row of tools (toolbar()) then
     * has the "Aa" switch to the expanded box (expand()), where Enter is a
     * new line and Ctrl+Enter sends.
     *
     * The box keeps its own undo history: the browser's own cannot follow
     * the cards, chips and results the box draws into itself, and loses its
     * steps as soon as one of them is redrawn.
     */
    function Editor(options) {
        var self = this;

        self.options = options || {};
        self.savedRange = null;
        self.savedBackward = false;
        self.history = { states: [], at: -1, timer: 0, pending: false, since: 0, quiet: false };
        self.watchers = [];
        self.slash = null;
        self.slashSkip = -1;

        // A note's box with options.media: a line linking only to a file of
        // this site is a media card (parseBlocks()).
        self.mediaOf = (self.options.headings && self.options.media) ? function (line) {
            return mediaLine(line, (CFG.urls || {}).files);
        } : null;

        var node = el('div', 'ws-rich form-control');
        node.contentEditable = 'true';
        node.setAttribute('role', 'textbox');
        node.setAttribute('aria-multiline', 'true');
        node.setAttribute('spellcheck', 'true');
        node.setAttribute('data-placeholder', self.options.placeholder || '');
        node.setAttribute('aria-label', self.options.placeholder || '');
        node.classList.add('is-empty');
        self.node = node;
        node.wsEditor = self;

        self.expanded = !!(self.options.onEnter && expandedOn());
        node.classList.toggle('is-expanded', self.expanded);

        bindSurface(node, false);

        node.addEventListener('input', function (event) {
            if (!self.history.quiet) {
                self.recordLater();
            }

            self.tidy();

            // The autoformat's change has told the box's owner already.
            if (!self.history.quiet && self.autoformat(event)) {
                return;
            }

            self.fenceCheck();
            self.slashCheck(event);

            if (self.options.previews) {
                clearTimeout(self.previewTimer);
                self.previewTimer = setTimeout(function () { self.drawPreviews(); }, 250);
            }

            if (self.options.onInput) {
                self.options.onInput();
            }
        });

        // Undo and redo from the menu or the keyboard of the browser.
        node.addEventListener('beforeinput', function (event) {
            // Select all and delete in a box with a list left an empty item
            // behind: the box is emptied instead.
            if (/^delete/.test(event.inputType || '') && node.querySelector('ul, ol, blockquote') && wholeBox(node, selectionRange())) {
                event.preventDefault();
                self.change(function () {
                    node.innerHTML = '';
                    select(node, 0, node, 0);
                    return true;
                });
                return;
            }

            if (event.inputType === 'historyUndo' || event.inputType === 'historyRedo') {
                event.preventDefault();

                if (event.inputType === 'historyUndo') {
                    self.undo();
                } else {
                    self.redo();
                }
            }
        });

        node.addEventListener('keydown', function (event) {
            if (self.historyKey(event) || self.slashKey(event)) {
                return;
            }

            if (self.options.onKeydown && self.options.onKeydown(event)) {
                return;
            }

            if (self.listKey(event) || self.headingKey(event)) {
                return;
            }

            if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented) {
                return;
            }

            if (self.options.onEnter && enterSends(event, self.expanded, touchScreen())) {
                event.preventDefault();
                self.options.onEnter(event);
                return;
            }

            // In an item the list goes on: Shift+Enter in the composer, whose
            // Enter sends, Enter in its expanded box.
            event.preventDefault();

            if (self.listEnter() || self.headingEnter()) {
                return;
            }

            lineBreak();
            self.tidy();
        });

        node.addEventListener('mousedown', function () { self.slashClose(); });

        node.addEventListener('click', function (event) {
            var card = event.target.closest ? event.target.closest('.ws-rich-block') : null;

            // A recording's player in a media card is used where it is.
            if (!card || !node.contains(card) || event.target.closest('[data-ws-media-player]')) {
                return;
            }

            event.preventDefault();

            if (event.target.closest('[data-block-remove]')) {
                var after = card.nextSibling;

                if (after && after.nodeType === 1 && after.tagName === 'BR') {
                    after.remove();
                }

                card.remove();
                self.tidy();
                node.dispatchEvent(new Event('input', { bubbles: true }));
                return;
            }

            if (card.getAttribute('data-kind') === 'media') {
                var action = event.target.closest('[data-ws-media-action]');

                if (action && action.wsRun) {
                    action.wsRun();
                } else {
                    self.openMedia(card);
                }

                return;
            }

            self.editBlock(card);
        });

        // The caret is kept when the box loses the focus, for what a button
        // outside it inserts (an emoji, a table).
        node.addEventListener('blur', function () {
            var range = selectionRange();

            self.slashClose();

            if (range && node.contains(range.startContainer)) {
                self.savedRange = range.cloneRange();
                self.savedBackward = selectionBackward();
            }
        });

        self.resetHistory();
    }

    Editor.prototype = {
        focus: function () {
            this.node.focus();
        },

        isEmpty: function () {
            return (this.node.textContent || '').replace(/[\s ​]/g, '') === ''
                && !this.node.querySelector('[data-token], .ws-rich-block, ul, ol, blockquote, hr, .ws-heading');
        },

        // An emptied box keeps no stray <br>, so the placeholder shows again,
        // and no mark waits in it: neither one turned on at its caret nor the
        // browser's own style of the words just deleted (a highlight's
        // background), which the caret put back in place drops.
        tidy: function () {
            var empty = this.isEmpty();

            if (empty && this.node.innerHTML !== '') {
                this.node.innerHTML = '';
            }

            if (empty && (waitingIn === this.node) && !this.node.wsComposing) {
                forgetWaiting();
            }

            var range = empty ? selectionRange() : null;

            if (range && range.collapsed && this.node.contains(range.startContainer) && !this.node.wsComposing) {
                select(this.node, 0, this.node, 0);
            }

            this.node.classList.toggle('is-empty', empty);
        },

        clear: function () {
            this.node.innerHTML = '';
            this.savedRange = null;
            this.tidy();
            this.resetHistory();
        },

        // ── Undo history ──

        // The box as it stands, without what is drawn beside the text (the
        // results of lines, the cards' drawings) and with the caret's place.
        snapshot: function () {
            var copy = this.node.cloneNode(true);

            Array.prototype.forEach.call(copy.querySelectorAll('[data-ws-skip], .ws-rich-block-view'), function (node) {
                node.remove();
            });

            Array.prototype.forEach.call(copy.querySelectorAll('.ws-rich-block-shown'), function (node) {
                node.classList.remove('ws-rich-block-shown');
            });

            copy.normalize();

            return { html: copy.innerHTML, caret: this.caretOffset() };
        },

        // The caret as a count of characters from the start, chips, cards
        // and line breaks one each (as plainOf counts them).
        caretOffset: function () {
            var range = selectionRange();

            if (!range || !this.node.contains(range.startContainer)) {
                return null;
            }

            var head = document.createRange();

            head.setStart(this.node, 0);
            head.setEnd(range.startContainer, range.startOffset);

            return plainOf(head.cloneContents()).length;
        },

        placeCaret: function (offset) {
            if (offset === null || offset === undefined) {
                this.caretToEnd();
                return;
            }

            var left = offset;
            var spot = null;

            function walk(parent) {
                for (var i = 0; i < parent.childNodes.length && !spot; i++) {
                    var child = parent.childNodes[i];

                    if (child.nodeType === 3) {
                        if (left <= child.nodeValue.length) {
                            spot = [child, left];
                            return;
                        }

                        left -= child.nodeValue.length;
                    } else if (child.nodeType === 1 && !child.hasAttribute('data-ws-skip')) {
                        if (child.hasAttribute('data-token') || child.classList.contains('ws-rich-block') || child.tagName === 'BR') {
                            if (left === 0) {
                                spot = [parent, i];
                                return;
                            }

                            left -= 1;
                        } else {
                            walk(child);
                        }
                    }
                }
            }

            walk(this.node);

            if (!spot) {
                this.caretToEnd();
                return;
            }

            var range = document.createRange();
            var selection = window.getSelection();

            range.setStart(spot[0], spot[1]);
            range.collapse(true);
            selection.removeAllRanges();
            selection.addRange(range);
            this.savedRange = range.cloneRange();
        },

        resetHistory: function () {
            clearTimeout(this.history.timer);
            this.history.timer = 0;
            this.history.pending = false;
            this.history.states = [this.snapshot()];
            this.history.at = 0;
            this.historyChanged();
        },

        // Typing is kept as one step until it pauses, or for two seconds of
        // typing at most.
        recordLater: function () {
            var self = this;
            var history = self.history;

            if (history.pending && (Date.now() - history.since > 2000)) {
                self.record();
            }

            if (!history.pending) {
                history.pending = true;
                history.since = Date.now();
            }

            clearTimeout(history.timer);
            history.timer = setTimeout(function () { self.record(); }, 600);
            self.historyChanged();
        },

        record: function () {
            var history = this.history;
            var state = this.snapshot();
            var top = history.states[history.at];

            clearTimeout(history.timer);
            history.timer = 0;
            history.pending = false;

            if (top && top.html === state.html) {
                top.caret = state.caret;
                this.historyChanged();
                return;
            }

            history.states = history.states.slice(0, history.at + 1);
            history.states.push(state);

            if (history.states.length > HISTORY_MAX) {
                history.states.shift();
            }

            history.at = history.states.length - 1;
            this.historyChanged();
        },

        canUndo: function () {
            return this.history.pending || this.history.at > 0;
        },

        canRedo: function () {
            return !this.history.pending && this.history.at < this.history.states.length - 1;
        },

        undo: function () {
            var history = this.history;

            if (history.pending) {
                this.record();
            }

            if (history.at <= 0) {
                return false;
            }

            history.at--;
            this.applyState(history.states[history.at]);

            return true;
        },

        redo: function () {
            var history = this.history;

            if (history.pending) {
                this.record();
            }

            if (history.at >= history.states.length - 1) {
                return false;
            }

            history.at++;
            this.applyState(history.states[history.at]);

            return true;
        },

        // A step put back: the box tells its owner it changed (a note saves
        // it), without that change becoming a step of its own.
        applyState: function (state) {
            this.node.innerHTML = state.html;
            this.savedRange = null;
            this.tidy();
            this.node.focus();
            this.placeCaret(state.caret);
            this.announce();
            this.drawPreviews();
            this.historyChanged();
        },

        // The box tells its owner it changed (a note saves, the composer
        // grows) without the change becoming a step of the history: the
        // caller has kept it as one already, or it is a step put back.
        announce: function () {
            this.history.quiet = true;

            try {
                this.node.dispatchEvent(new Event('input', { bubbles: true }));
            } finally {
                this.history.quiet = false;
            }
        },

        historyChanged: function () {
            if (this.options.onHistory) {
                this.options.onHistory(this.canUndo(), this.canRedo());
            }

            this.notify();
        },

        // ── Marks and the rows of tools ──

        // Whoever shows the box's state (a row of tools) is called when it may
        // have changed: a step of the history, the caret, a mark.
        watch: function (callback) {
            this.watchers.push(callback);
        },

        notify: function () {
            var self = this;

            self.watchers.forEach(function (callback) { callback(self); });
        },

        // The "Aa" expanded box of a box that sends: a taller field with
        // every tool of its row, Enter a new line and Ctrl+Enter sends. The
        // choice is the viewer's, kept for every channel's box.
        expand: function (on) {
            if (!this.options.onEnter) {
                return;
            }

            this.expanded = !!on;
            expandedSet(this.expanded);
            this.node.classList.toggle('is-expanded', this.expanded);
            this.notify();
            // The owner fits its layout to the new height.
            this.announce();
        },

        // A change the box makes to itself (a mark, a link): what was typed
        // before it is a step, the change is another. apply() answers true
        // when it changed the box.
        change: function (apply) {
            if (this.history.pending) {
                this.record();
            }

            if (!apply()) {
                this.notify();
                return false;
            }

            this.tidy();
            this.record();
            this.announce();

            return true;
        },

        /**
         * A mark on the selection, or off it: bold, italic, strike,
         * highlight, code or link (the link tip). With nothing selected bold,
         * italic, strike and highlight wait for what is typed next at the
         * caret. Made on the nodes, never
         * with document.execCommand(), and kept as a step of the box's undo.
         */
        format: function (name) {
            var self = this;

            if (!Object.prototype.hasOwnProperty.call(MARKS, name)) {
                return false;
            }

            self.restore();

            if (name === 'link') {
                openLink(self.node, anchorAt(self.node));
                return true;
            }

            return self.change(function () { return applyMark(self.node, name); });
        },

        // Which marks the caret or the selection has ({ bold, italic, strike,
        // highlight, code, link }); where the selection is elsewhere, the caret the box
        // kept when it was left, which a button acts on.
        formatState: function () {
            var range = selectionRange();

            if (!range || !this.node.contains(range.startContainer)) {
                range = (this.savedRange && this.node.contains(this.savedRange.startContainer)) ? this.savedRange : null;
            }

            var state = marksAt(this.node, range);
            var item = range ? boundaryItem(this.node, range.startContainer, range.startOffset) : null;

            Object.keys(LISTS).forEach(function (kind) {
                var name = LISTS[kind].tool;

                state[name] = !!item && (listKind(item.parentNode) === kind);
            });

            if (this.options.headings) {
                var level = range ? headingLevel(headingAt(this.node, range.startContainer)) : 0;

                [1, 2, 3].forEach(function (one) { state['heading' + one] = (level === one); });
            }

            return state;
        },

        // A heading of a level (1 to 3) on the lines of the selection, or off
        // them, in a note's box (options.headings); a step of the box's undo.
        heading: function (level) {
            var self = this;

            if (!self.options.headings || [1, 2, 3].indexOf(level) === -1) {
                return false;
            }

            self.restore();

            return self.change(function () { return toggleHeading(self.node, level); });
        },

        // A rule below the caret's line in a note's box; a step of the undo.
        rule: function () {
            var self = this;

            if (!self.options.headings) {
                return false;
            }

            self.restore();

            return self.change(function () { return insertRule(self.node); });
        },

        // Backspace at a heading's start makes it a line of words again, as
        // it takes an item out of its list; true when handled.
        headingKey: function (event) {
            var self = this;
            var range = selectionRange();
            var head = range ? headingAt(self.node, range.startContainer) : null;

            if (!head || (event.key !== 'Backspace') || event.shiftKey || event.ctrlKey || event.metaKey || event.altKey || event.isComposing
                || !range.collapsed || !atItemStart(head, range)) {
                return false;
            }

            event.preventDefault();
            self.change(function () { return toggleHeading(self.node, headingLevel(head)); });

            return true;
        },

        // Enter in a heading (headingEnter()); true when the caret was in one.
        headingEnter: function () {
            var self = this;
            var range = selectionRange();

            if (!self.options.headings || !range || !headingAt(self.node, range.startContainer)) {
                return false;
            }

            self.change(function () { return headingEnter(self.node); });

            return true;
        },

        // A list or a quote (bullets, numbers, quote) on the lines of the
        // selection, or off them; a step of the box's undo.
        list: function (name) {
            var self = this;
            var kind = Object.keys(LISTS).filter(function (one) { return LISTS[one].tool === name; })[0];

            if (!kind) {
                return false;
            }

            self.restore();

            return self.change(function () { return toggleList(self.node, kind); });
        },

        // Shift+Tab, and Backspace at an item's start, take the item out of
        // its list; Tab puts a line straight after a list back into it.
        // Elsewhere Tab moves the focus: there is no level below an item.
        // true when handled.
        listKey: function (event) {
            var self = this;
            var range = selectionRange();

            if (!range || event.ctrlKey || event.metaKey || event.altKey || event.isComposing || !self.node.contains(range.startContainer)
                || ((event.key !== 'Tab') && (event.key !== 'Backspace'))) {
                return false;
            }

            var item = boundaryItem(self.node, range.startContainer, range.startOffset);

            if ((event.key === 'Tab') && !event.shiftKey) {
                if (!item && self.node.querySelector('ul, ol, blockquote')) {
                    ownLines(self.node);
                    range = selectionRange();
                }

                var all = boxLines(self.node);
                var line = item ? null : all[lineIndex(self.node, all, range.startContainer, range.startOffset)];
                var first = line ? (line.nodes[0] || line.br) : null;
                var list = first ? first.previousSibling : null;

                if (!line || line.fixed || !listKind(list)) {
                    return false;
                }

                event.preventDefault();
                self.change(function () {
                    var held = holdSelection();

                    putSelection(self.node, held, [toItem(self.node, line, listKind(list)), 0]);
                    return true;
                });

                return true;
            }

            if (!item || !((event.key === 'Tab') || (!event.shiftKey && range.collapsed && atItemStart(item, range)))) {
                return false;
            }

            event.preventDefault();
            self.change(function () {
                ownLines(self.node);

                var held = holdSelection();

                putSelection(self.node, held, lineStart(self.node, liftItem(self.node, item)));
                return true;
            });

            return true;
        },

        // Whether the caret stands in an item of a list or a quote.
        inListItem: function () {
            var range = selectionRange();

            return !!range && this.node.contains(range.startContainer) && !!boundaryItem(this.node, range.startContainer, range.startOffset);
        },

        // Enter in an item (itemEnter()); true when the caret was in one.
        listEnter: function () {
            var self = this;

            if (!self.inListItem()) {
                return false;
            }

            self.change(function () { return itemEnter(self.node); });

            return true;
        },

        // Ctrl+Z, Ctrl+Y and Ctrl+Shift+Z (Cmd on a Mac), whatever the
        // keyboard's letters.
        historyKey: function (event) {
            if (!(event.ctrlKey || event.metaKey) || event.altKey || event.isComposing) {
                return false;
            }

            var key = String(event.key || '').toLowerCase();

            if (!/^[a-z]$/.test(key)) {
                key = String(event.code || '').replace(/^Key/, '').toLowerCase();
            }

            if (key === 'z' && !event.shiftKey) {
                event.preventDefault();
                this.undo();
                return true;
            }

            if (key === 'y' || (key === 'z' && event.shiftKey)) {
                event.preventDefault();
                this.redo();
                return true;
            }

            return false;
        },

        markup: function () {
            return serialize(this.node, false);
        },

        // A stored text back into the box, for an edit. labels: token →
        // the name the tag had. A text that replaces what the person was
        // writing (an earlier version of a note) is a step they can undo;
        // any other starts the history afresh.
        setMarkup: function (markup, labels, asStep) {
            var node = this.node;
            var blocks = parseBlocks(markup, !!this.options.headings, this.mediaOf);

            if (asStep && this.history.pending) {
                this.record();
            }

            node.innerHTML = '';
            node.appendChild(markupNodes(blocks, labels, this.options.removeLabel));

            this.tidy();
            this.caretToEnd();
            this.drawPreviews();

            if (!asStep) {
                this.resetHistory();
                return;
            }

            this.record();
            this.announce();
        },

        // With options.previews (a note) the cards show what they hold, drawn
        // by the server as in a message: a table with its values worked out, a
        // calculation, a list, code. A card is drawn again only when what it
        // holds has changed; one that could not be drawn stays a card and is
        // tried again on the next change.
        drawPreviews: function () {
            var self = this;

            self.drawMedia();

            if (!self.options.previews || !CFG.api_url) {
                return;
            }

            var all = Array.prototype.slice.call(self.node.querySelectorAll('.ws-rich-block'));
            var cards = all.filter(function (card) {
                return card.wsShown !== (card.getAttribute('data-markup') || '');
            });

            if (!cards.length) {
                return;
            }

            // A calculation's names reach the tables and calculations around
            // it: with one in the note, every card is drawn again together.
            if (all.some(function (card) { return isCalcBlock(card.getAttribute('data-markup') || ''); })) {
                cards = all;
            }

            var wanted = cards.map(function (card) {
                card.wsShown = card.getAttribute('data-markup') || '';
                return card.wsShown;
            });

            function again() {
                cards.forEach(function (card) { card.wsShown = null; });
            }

            calcAsk({ blocks: wanted }).then(function (json) {
                var drawn = (json && (json.status === 'success') && json.data && json.data.blocks) || null;

                if (!drawn) {
                    again();
                    return;
                }

                cards.forEach(function (card, index) {
                    if (card.parentNode && ((card.getAttribute('data-markup') || '') === wanted[index])) {
                        previewBlock(card, drawn[index]);
                    }
                });
            }).catch(again);
        },

        caretToEnd: function () {
            var range = document.createRange();
            var selection = window.getSelection();

            range.selectNodeContents(this.node);
            range.collapse(false);
            this.savedRange = range.cloneRange();

            // A box filled before it is put on the page (a form's starting
            // text) keeps the range only: the selection cannot take a range
            // outside the document, and the browser warns about it.
            if (!document.documentElement.contains(this.node)) {
                return;
            }

            selection.removeAllRanges();
            selection.addRange(range);
        },

        // Puts the caret back where it was before a button took the focus.
        // A caret still in the box stays where it is: a button that does not
        // take the focus (a note's toolbar) leaves no blur to remember it by.
        // The selection is put back by its anchor and its focus, not as a
        // range, so that one made backwards stays backwards.
        restore: function () {
            var selection = window.getSelection();
            var range = selection.rangeCount ? selection.getRangeAt(0) : null;

            if (range && this.node.contains(range.startContainer)) {
                var ends = [selection.anchorNode, selection.anchorOffset, selection.focusNode, selection.focusOffset];

                this.node.focus();
                selection.setBaseAndExtent(ends[0], ends[1], ends[2], ends[3]);
                this.savedRange = range.cloneRange();
                return;
            }

            this.node.focus();

            if (this.savedRange && this.node.contains(this.savedRange.startContainer)) {
                var saved = this.savedRange;

                select(saved.startContainer, saved.startOffset, saved.endContainer, saved.endOffset, this.savedBackward);
            } else if (!selection.rangeCount || !this.node.contains(selection.getRangeAt(0).startContainer)) {
                this.caretToEnd();
            }
        },

        // What is written before the caret, chips and cards as U+FFFC.
        beforeCaret: function () {
            var range = selectionRange();

            if (!range || !this.node.contains(range.startContainer)) {
                return '';
            }

            var head = document.createRange();

            head.setStart(this.node, 0);
            head.setEnd(range.startContainer, range.startOffset);

            return plainOf(head.cloneContents());
        },

        // The markup of what is written before the caret, its last line as
        // it stands there ('' at the start of a line).
        markupBefore: function () {
            var range = selectionRange();

            if (!range || !this.node.contains(range.startContainer)) {
                return '';
            }

            var head = document.createRange();

            head.setStart(this.node, 0);
            head.setEnd(range.startContainer, range.startOffset);

            // A sign stands at the caret while the text is written out:
            // serialize() takes the empty line at an end away.
            var copy = head.cloneContents();
            var spot = copy;

            for (var up = range.startContainer; up !== this.node; up = up.parentNode) {
                if (up.nodeType === 1 && spot.lastChild) {
                    spot = spot.lastChild;
                }
            }

            spot.appendChild(document.createTextNode('\uE000'));

            return serialize(copy, false).replace(/\uE000/g, '');
        },

        // Replaces the characters just typed (a "@ay" being picked) with a
        // chip, or with text.
        replaceTyped: function (count, item) {
            var selection = window.getSelection();

            this.node.focus();

            for (var i = 0; i < count; i++) {
                selection.modify('extend', 'backward', 'character');
            }

            if (item.token) {
                var range = selectionRange();
                var chip = chipNode(item.token, item.shown, item.icon || '');
                var space = document.createTextNode('\u00a0');

                range.deleteContents();

                var spot = outOfMarks(this.node, range);

                spot.parent.insertBefore(chip, spot.before);
                spot.parent.insertBefore(space, chip.nextSibling);
                select(space, 1, space, 1);
                this.node.dispatchEvent(new Event('input', { bubbles: true }));
            } else if (item.text) {
                command('insertText', item.text);
            } else if (!selection.isCollapsed) {
                // Nothing in its place: what was typed goes away.
                command('delete');
            }

            this.tidy();
        },

        insertText: function (text) {
            this.restore();
            pastePlain(String(text), false);
            this.tidy();
            this.node.dispatchEvent(new Event('input', { bubbles: true }));
        },

        // A link at the caret (a file added to a note), apart from the words
        // around it.
        insertLink: function (text, url) {
            this.restore();

            var before = this.beforeCaret();
            var holder = el('span');
            var link = el('a', '', text);

            link.href = url;
            holder.appendChild(link);
            command('insertHTML', ((before !== '' && !/\s$/.test(before)) ? ' ' : '') + holder.innerHTML + ' ');
            this.tidy();
            this.node.dispatchEvent(new Event('input', { bubbles: true }));
        },

        // A file added to the note (attached, a canvas, a recording): in a
        // box that draws media, a card on a line of its own; else a link at
        // the caret.
        insertFile: function (name, url) {
            var markup = '[' + String(name || '').replace(/[\[\]\n]/g, '') + '](' + url + ')';

            if (this.mediaOf && this.mediaOf(markup)) {
                this.insertBlock('media', markup);
                this.drawPreviews();
                return;
            }

            this.insertLink(name, url);
        },

        // A media card clicked: the box's owner shows the file (the image
        // viewer, the file preview).
        openMedia: function (card) {
            var markup = card.getAttribute('data-markup') || '';
            var media = this.mediaOf ? this.mediaOf(markup) : null;

            if (media && this.options.media && this.options.media.open) {
                this.options.media.open(media);
            }
        },

        // A file of the note put in another's place (a canvas drawn again):
        // every card of the old file links the new one, and the box's owner
        // hears the change.
        replaceFile: function (oldUrl, name, url) {
            var self = this;
            var markup = '[' + String(name || '').replace(/[\[\]\n]/g, '') + '](' + url + ')';
            var changed = false;

            Array.prototype.forEach.call(self.node.querySelectorAll('.ws-rich-block-media'), function (card) {
                var file = self.mediaOf ? self.mediaOf(card.getAttribute('data-markup') || '') : null;

                if (file && file.url === oldUrl) {
                    card.replaceWith(blockNode('media', markup, self.options.removeLabel));
                    changed = true;
                }
            });

            if (changed) {
                self.drawPreviews();
                self.node.dispatchEvent(new Event('input', { bubbles: true }));
            }

            return changed;
        },

        // A media card whose file the box's owner plays where it is (a
        // recording, options.media.player()) holds that player instead of
        // the server's drawing. A player copied back by undo has lost its
        // listeners: it is made again.
        // A card's owner may also give it one action (options.media.action(),
        // a Promise of { icon, label, run } or null): a button beside the
        // remove one, e.g. Edit the picture on a canvas. Its icon is a
        // Bootstrap icon's name or a drawn element (the canvas's own icon).
        drawMedia: function () {
            var self = this;
            var media = self.mediaOf ? self.options.media : null;
            var player = media && media.player;
            var action = media && media.action;

            if (!player && !action) {
                return;
            }

            Array.prototype.forEach.call(self.node.querySelectorAll('.ws-rich-block-media'), function (card) {
                var markup = card.getAttribute('data-markup') || '';

                if (card.wsMedia === markup) {
                    return;
                }

                var file = self.mediaOf(markup);
                var made = (file && player) ? player(file) : null;

                Array.prototype.forEach.call(card.querySelectorAll('[data-ws-media-player], [data-ws-media-action], .ws-rich-block-view'), function (old) { old.remove(); });
                card.wsMedia = markup;

                if (file && action) {
                    Promise.resolve(action(file)).then(function (offered) {
                        if (!offered || card.wsMedia !== markup || !card.parentNode) {
                            return;
                        }

                        var drawn = offered.icon && (typeof offered.icon === 'object');
                        var go = button('ws-rich-block-action', '', drawn ? '' : (offered.icon || 'bi-pencil'), offered.label || '');

                        if (drawn) {
                            go.appendChild(offered.icon);
                        }

                        go.setAttribute('data-ws-media-action', '1');
                        go.tabIndex = -1;
                        go.wsRun = offered.run;
                        card.insertBefore(go, card.querySelector('.ws-rich-block-remove'));
                    }).catch(function () {});
                }

                if (!made) {
                    card.classList.remove('ws-rich-block-shown');
                    card.wsShown = null;
                    return;
                }

                var holder = el('span', 'ws-rich-block-player');
                holder.setAttribute('data-ws-media-player', '1');
                holder.appendChild(made);
                card.insertBefore(holder, card.querySelector('.ws-rich-block-remove'));
                card.classList.add('ws-rich-block-shown');
                // Drawn here: the server is not asked for it.
                card.wsShown = markup;
            });
        },

        // A table, a checklist or code, as a card on a line of its own.
        insertBlock: function (kind, markup) {
            this.restore();

            // A card stands on a line of its own, below a list it was put in.
            var caret = selectionRange();
            var item = caret ? boundaryItem(this.node, caret.startContainer, caret.startOffset) : null;

            if (item) {
                // As nodes: insertHTML at the box level next to a list is
                // drawn into the list.
                var list = item.parentNode;
                var card = blockNode(kind, markup, this.options.removeLabel);
                var end = el('br');

                this.node.insertBefore(card, list.nextSibling);
                this.node.insertBefore(end, card.nextSibling);
                select(this.node, indexIn(end) + 1, this.node, indexIn(end) + 1);
            } else {
                var before = this.beforeCaret();
                var holder = el('span');
                var fresh = blockNode(kind, markup, this.options.removeLabel);

                fresh.setAttribute('data-ws-new', '1');
                holder.appendChild(fresh);

                command('insertHTML', ((before !== '' && !/\n$/.test(before)) ? '<br>' : '') + holder.innerHTML + '<br>');

                // The caret on the line after the card: Chrome leaves it
                // before what a non-editable card brought in, so the next
                // words or card went above this one. A last line break draws
                // no line, so a second one holds the line to write on.
                var placed = this.node.querySelector('[data-ws-new]');

                if (placed) {
                    var next = placed.nextSibling;
                    var stop = (next && next.nodeType === 1 && next.tagName === 'BR') ? next : null;

                    placed.removeAttribute('data-ws-new');

                    if (!stop) {
                        stop = el('br');
                        placed.parentNode.insertBefore(stop, placed.nextSibling);
                    }

                    if (!stop.nextSibling) {
                        stop.parentNode.appendChild(el('br'));
                    }

                    select(stop.parentNode, indexIn(stop) + 1, stop.parentNode, indexIn(stop) + 1);
                }
            }

            // A line after the card to write on.
            if (!this.node.lastChild || this.node.lastChild.nodeType !== 1 || this.node.lastChild.tagName !== 'BR') {
                this.node.appendChild(el('br'));
            }

            // The next card or emoji goes after this one.
            var range = selectionRange();

            if (range && this.node.contains(range.startContainer)) {
                this.savedRange = range.cloneRange();
            }

            this.tidy();
            this.node.dispatchEvent(new Event('input', { bubbles: true }));
        },

        /**
         * What the clipboard holds, pasted as the box would write it: one
         * address over selected words links them, a range from a sheet or a
         * table alone opens the table window filled with it, HTML comes in
         * as the box's marks, lists, quotes, code and tables. false leaves
         * the paste to plain text.
         */
        pasteSmart: function (text, html) {
            var url = pastedUrl(text);

            if (url && this.linkSelection(url)) {
                return true;
            }

            // A message box (options.messageRefs): a message's tag or link
            // becomes the chip that opens it; selected words linked above
            // stay a link.
            var ref = this.options.messageRefs ? pastedMessageRef(text, (CFG.urls || {}).workspace, window.location.origin) : 0;

            if (ref > 0) {
                this.replaceTyped(0, { token: '<#message:' + ref + '>', shown: t('mr_label', ref), icon: 'bi-chat-quote' });
                return true;
            }

            var markup = pasteSheet(text) || (html ? pasteHtml(html, !!this.options.headings) : '');

            if (markup === '') {
                return false;
            }

            var blocks = parseBlocks(markup, !!this.options.headings, this.mediaOf);

            if (blocks.length === 1 && blocks[0].kind === 'table') {
                this.pasteTable(blocks[0].markup);
                return true;
            }

            return this.insertMarkup(blocks);
        },

        linkSelection: function (url) {
            var node = this.node;
            var range = selectionRange();

            if (!range || range.collapsed || !node.contains(range.startContainer) || !node.contains(range.endContainer) || range.toString().trim() === '') {
                return false;
            }

            var backward = selectionBackward();

            return this.change(function () { return linkRange(node, range, url, backward); });
        },

        // A pasted table, in the table window before it is put in the box.
        pasteTable: function (markup) {
            var self = this;
            var range = selectionRange();

            if (range && self.node.contains(range.startContainer)) {
                self.savedRange = range.cloneRange();
                self.savedBackward = false;
            }

            openTable(markup, function (result) {
                if (result) {
                    self.insertBlock('table', result);
                }
            }, {
                fresh: true,
                insertLabel: boxInsertLabel(self.options),
                scope: function () { return self.markup(); }
            });
        },

        // Pasted blocks in place of the selection, as the box reads a stored
        // text. Lists and cards stand on lines of their own: below the list
        // the caret is in, or after a line break when words stand before the
        // caret.
        insertMarkup: function (blocks, labels) {
            var self = this;

            return self.change(function () {
                return self.placeBlocks(blocks, labels || {});
            });
        },

        // A stored text (a saved reply) in place of the count characters
        // written before the caret, its tags as chips (labels: token → name),
        // as one step of the box's undo.
        insertStored: function (count, markup, labels) {
            var self = this;
            var blocks = parseBlocks(String(markup || ''), !!self.options.headings, self.mediaOf);

            self.restore();

            return self.change(function () {
                if (count > 0) {
                    self.replaceTyped(count, { text: '' });
                }

                return self.placeBlocks(blocks, labels || {});
            });
        },

        // The blocks at the selection, for insertMarkup() and insertStored().
        placeBlocks: function (blocks, labels) {
            var self = this;
            var node = self.node;

            var range = selectionRange();

            if (!range || !node.contains(range.startContainer)) {
                self.caretToEnd();
                range = selectionRange();
            }

            range.deleteContents();

            var words = blocks.every(function (block) { return block.kind === 'text'; });
            var fragment = markupNodes(blocks, labels || {}, self.options.removeLabel);
            var last = fragment.lastChild;
            var item = words ? null : boundaryItem(node, range.startContainer, range.startOffset);

            if (!last) {
                return false;
            }

            if (words) {
                range.insertNode(fragment);
            } else if (item) {
                node.insertBefore(fragment, item.parentNode.nextSibling);
            } else {
                var head = self.beforeCaret();
                var spot = outOfMarks(node, range);

                if (head !== '' && !/\n$/.test(head)) {
                    fragment.insertBefore(el('br'), fragment.firstChild);
                }

                if (spot.parent === node) {
                    node.insertBefore(fragment, spot.before);
                } else {
                    node.appendChild(fragment);
                }
            }

            select(last.parentNode, indexIn(last) + 1, last.parentNode, indexIn(last) + 1);

            return true;
        },

        editBlock: function (card) {
            var self = this;
            var kind = card.getAttribute('data-kind');

            open(kind, card.getAttribute('data-markup'), function (markup) {
                if (markup === '') {
                    card.remove();
                } else {
                    card.replaceWith(blockNode(kind, markup, self.options.removeLabel));
                }

                self.tidy();
                self.node.dispatchEvent(new Event('input', { bubbles: true }));
            }, { scope: function () { return self.markup(); } });
        },

        // The lines of the box as text, each with the place its result goes:
        // what a line that ends with "=" comes to is shown there. A line
        // ends at a <br>, a card, or a "\n" - the browser types Shift+Enter
        // into this box as "\n" in the text itself.
        lines: function () {
            var lines = [{ text: '', anchor: null }];

            function end() {
                if (lines[lines.length - 1].text !== '' || lines[lines.length - 1].anchor) {
                    lines.push({ text: '', anchor: null });
                }
            }

            function walk(parent) {
                Array.prototype.forEach.call(parent.childNodes, function (child) {
                    var line = lines[lines.length - 1];

                    if (child.nodeType === 3) {
                        var at = 0;

                        child.nodeValue.split('\n').forEach(function (part, index) {
                            if (index > 0) {
                                lines.push({ text: '', anchor: null });
                            }

                            var current = lines[lines.length - 1];

                            at += part.length;
                            current.text += part.replace(/[\u200b]/g, '').replace(/\u00a0/g, ' ');
                            current.anchor = child;
                            current.offset = at;
                            at += 1;
                        });

                        return;
                    }

                    if (child.nodeType !== 1 || child.hasAttribute('data-ws-skip')) {
                        return;
                    }

                    if (child.tagName === 'BR') {
                        end();
                        return;
                    }

                    if (child.classList.contains('ws-rich-block')) {
                        end();
                        lines[lines.length - 1].anchor = child;
                        lines[lines.length - 1].block = true;
                        lines.push({ text: '', anchor: null });
                        return;
                    }

                    if (child.hasAttribute('data-token')) {
                        line.text += ' ';
                        line.anchor = child;
                        line.offset = null;
                        return;
                    }

                    if (BLOCKS.test(child.tagName)) {
                        end();
                        walk(child);
                        end();
                        return;
                    }

                    walk(child);
                });
            }

            walk(this.node);

            return lines.filter(function (line) { return !line.block; });
        },

        // Shows the results of the lines that end with "=": results is a list
        // in the order of lines(), null where there is nothing to show.
        // A result inside a text goes where its line ends, the text split
        // there; the lines are taken from the last up so that a split does not
        // move the place of a line above it. The split pieces are joined again
        // on the next pass (the caret stays where it is either way).
        showResults: function (lines, results) {
            var found = this.node.querySelectorAll('[data-ws-skip]');

            Array.prototype.forEach.call(found, function (old) {
                old.remove();
            });

            if (found.length) {
                this.node.normalize();
                lines = this.lines();
            }

            for (var index = lines.length - 1; index >= 0; index--) {
                var line = lines[index];
                var result = results[index];

                if (!result || !line.anchor || !line.anchor.parentNode) {
                    continue;
                }

                var shown = el('span', 'ws-inline-result' + (result.error ? ' ws-inline-error' : ''), result.display);
                shown.contentEditable = 'false';
                shown.setAttribute('data-ws-skip', '1');
                shown.title = result.error ? result.error : result.source;

                if ((line.anchor.nodeType === 3) && (line.offset !== null) && (line.offset < line.anchor.nodeValue.length)) {
                    line.anchor.parentNode.insertBefore(shown, line.anchor.splitText(line.offset));
                } else {
                    line.anchor.parentNode.insertBefore(shown, line.anchor.nextSibling);
                }
            }
        },

        // Autoformat as the viewer types: "==words==" just closed becomes a
        // highlight, "- ", "* ", "1. " or "> " at a line's start a list or a
        // quote (autoMark(), autoList()). The typed text is kept as a step
        // first, so one undo gives it back. Only for letters typed one by
        // one: not a paste or a drop, not a word an IME is composing (its
        // nodes are left alone), not in code, a link, a cell or a card, and
        // not where the viewer turned it off. true when it formatted.
        autoformat: function (event) {
            var self = this;
            var data = event ? event.data : '';
            var range = selectionRange();

            if (!event || (event.inputType !== 'insertText') || event.isComposing || self.node.wsComposing || !autoformatOn()
                || ((data !== '=') && (data !== ' ') && (data !== '\u00a0')) || self.caretBlocked() || (range.startContainer.nodeType !== 3)) {
                return false;
            }

            var before = self.beforeCaret();
            var line = before.slice(before.lastIndexOf('\n') + 1);
            var caret = range.startContainer;
            var offset = range.startOffset;

            if (data === '=') {
                var found = autoMark(line, caret.nodeValue.charAt(offset));
                var spot = found ? placeOf(self.node, before.length - found.length) : null;

                // The pair and its words in the caret's own text, outside any
                // highlight.
                if (!spot || (spot[0] !== caret) || (offset - spot[1] !== found.length) || markOf(caret, self.node, 'highlight')) {
                    return false;
                }

                return self.change(function () {
                    caret.splitText(offset);

                    var pair = caret.splitText(spot[1]);
                    var mark = el('mark', '', found.words);

                    pair.parentNode.replaceChild(mark, pair);
                    select(mark.firstChild, found.words.length, mark.firstChild, found.words.length);

                    // What is typed next goes after the highlight, not in it.
                    toggleWaiting(self.node, selectionRange(), 'highlight');

                    return true;
                });
            }

            var kind = autoList(line);
            var level = self.options.headings ? autoHeading(line) : 0;
            var start = (kind || level) ? placeOf(self.node, before.length - line.length) : null;

            if (!start || self.inListItem() || headingAt(self.node, caret)) {
                return false;
            }

            var typed = document.createRange();

            typed.setStart(start[0], start[1]);
            typed.setEnd(caret, offset);

            if (plainOf(typed.cloneContents()) !== line.replace(/\u00a0/g, ' ')) {
                return false;
            }

            return self.change(function () {
                typed.deleteContents();
                select(typed.startContainer, typed.startOffset, typed.startContainer, typed.startOffset);

                return level ? toggleHeading(self.node, level) : toggleList(self.node, kind);
            });
        },

        // ``` typed at the start of a line opens the code window.
        fenceCheck: function () {
            var self = this;
            var before = self.beforeCaret();

            if (!/(^|\n)```$/.test(before)) {
                return;
            }

            self.replaceTyped(3, { text: '' });
            self.savedRange = selectionRange() ? selectionRange().cloneRange() : null;

            open('code', '', function (markup) {
                if (markup !== '') {
                    self.insertBlock('code', markup);
                }
            }, { insertLabel: boxInsertLabel(self.options) });
        },

        // Whether the caret stands where a typed suggestion may not go: a
        // selection, outside the box, in code, a link, a table cell or a
        // card.
        caretBlocked: function () {
            var range = selectionRange();

            if (!range || !range.collapsed || !this.node.contains(range.startContainer)) {
                return true;
            }

            var element = (range.startContainer.nodeType === 1) ? range.startContainer : range.startContainer.parentNode;

            return !!(element && element.closest && element.closest('code, a, td, th, .ws-rich-block, [data-ws-skip]'));
        },

        // "/" in a note's box (options.slashInserts) lists the inserts that
        // match the word typed after it (slashInserts()). Not while a word is
        // composed, nor in code, a link or a card; "//" leaves one "/" and no
        // list; Escape leaves the "/" as typed, a space closes it.
        slashCheck: function (event) {
            var range = selectionRange();

            if (!this.options.slashInserts || (event && event.isComposing) || this.node.wsComposing || !range) {
                this.slashClose();
                return;
            }

            var blocked = this.caretBlocked();
            var labels = {};

            SLASH.forEach(function (name) { labels[name] = t(TOOLS[name].label); });

            var found = slashInserts(this.beforeCaret(), blocked, labels);

            if (found && found.plain) {
                var open = this.slash && (this.slash.start === found.start);

                this.slashClose();

                if (open) {
                    this.slashSkip = found.start;
                    this.replaceTyped(2, { text: '/' });
                }

                return;
            }

            if (!found || (found.start === this.slashSkip)) {
                this.slashSkip = found ? this.slashSkip : -1;
                this.slashClose();
                return;
            }

            this.slashDraw(found, labels, range);
        },

        // The list under the caret: no row chosen while nothing is typed
        // after the "/", so Enter still breaks the line; the first row once
        // a word is typed.
        slashDraw: function (found, labels, range) {
            var self = this;
            var box = (self.slash && self.slash.box) || el('div', 'ws-picker ws-slash');
            var list = el('div', 'ws-picker-list');

            self.slash = { box: box, start: found.start, word: found.word, names: found.names, index: (found.word === '') ? -1 : 0, rows: [] };
            box.textContent = '';
            box.id = box.id || ('ws-slash-' + Math.random().toString(36).slice(2));
            box.setAttribute('role', 'listbox');
            box.setAttribute('aria-label', t('slash_inserts'));

            found.names.forEach(function (name, index) {
                var row = el('button', 'ws-picker-item');

                row.type = 'button';
                row.id = box.id + '-' + name;
                row.setAttribute('role', 'option');
                row.appendChild(icon(TOOLS[name].icon));
                row.appendChild(el('span', 'ws-picker-label', labels[name].replace(/\s*\(.*\)\s*$/, '')));
                row.addEventListener('mousedown', function (event) { event.preventDefault(); });
                row.addEventListener('click', function () {
                    self.slash.index = index;
                    self.slashPick();
                });
                list.appendChild(row);
                self.slash.rows.push(row);
            });

            box.appendChild(list);

            if (!box.parentNode) {
                floatingHost(self.node).appendChild(box);
            }

            self.node.setAttribute('aria-expanded', 'true');
            self.node.setAttribute('aria-controls', box.id);
            self.slashMark();

            var rect = range.getBoundingClientRect();

            if (!rect.height) {
                rect = self.node.getBoundingClientRect();
            }

            var top = rect.bottom + 4;

            if ((top + box.offsetHeight > window.innerHeight - 8) && (rect.top - box.offsetHeight - 4 >= 8)) {
                top = rect.top - box.offsetHeight - 4;
            }

            box.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - box.offsetWidth - 8)) + 'px';
            box.style.top = Math.max(8, top) + 'px';
        },

        // The chosen insert: the "/word" typed goes, then the tool acts as
        // its button does. A list or quote is one step of the box's undo
        // with the word's removal, so one Ctrl+Z brings the "/word" back;
        // the highlight waits for the next letters; the link opens its tip,
        // which asks for the words and the address; a card's window opens
        // and puts the card in where the word was.
        slashPick: function () {
            var self = this;
            var slash = self.slash;
            var name = slash ? slash.names[slash.index] : null;
            var spec = name ? TOOLS[name] : null;

            self.slashClose();

            if (!spec) {
                return;
            }

            var remove = function () {
                var selection = window.getSelection();

                self.node.focus();

                for (var i = 0; i < slash.word.length + 1; i++) {
                    selection.modify('extend', 'backward', 'character');
                }

                var range = selectionRange();

                range.deleteContents();
                select(range.startContainer, range.startOffset, range.startContainer, range.startOffset);

                return true;
            };

            if (spec.list) {
                self.change(function () {
                    remove();
                    toggleList(self.node, spec.list);
                    return true;
                });
            } else if (spec.mark === 'link') {
                self.change(remove);
                self.format('link');
            } else if (spec.mark) {
                self.change(remove);
                applyMark(self.node, spec.mark);
                self.notify();
            } else {
                self.change(remove);
                self.savedRange = selectionRange() ? selectionRange().cloneRange() : null;
                insertFrom(self, spec.block, (typeof self.options.slashInserts === 'object') ? self.options.slashInserts : {});
            }
        },

        slashMark: function () {
            var slash = this.slash;

            slash.rows.forEach(function (row, index) {
                row.classList.toggle('active', index === slash.index);
                row.setAttribute('aria-selected', (index === slash.index) ? 'true' : 'false');
            });

            if (slash.index >= 0) {
                this.node.setAttribute('aria-activedescendant', slash.rows[slash.index].id);
                slash.rows[slash.index].scrollIntoView({ block: 'nearest' });
            } else {
                this.node.removeAttribute('aria-activedescendant');
            }
        },

        slashClose: function () {
            if (this.slash) {
                this.slash.box.remove();
                this.slash = null;
                this.node.removeAttribute('aria-expanded');
                this.node.removeAttribute('aria-controls');
                this.node.removeAttribute('aria-activedescendant');
            }
        },

        // Arrows choose, Enter or Tab inserts the chosen row, Escape closes
        // and leaves the "/" as typed; a caret moved sideways closes. true
        // when handled.
        slashKey: function (event) {
            var slash = this.slash;

            if (!slash || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) {
                return false;
            }

            if ((event.key === 'ArrowDown') || (event.key === 'ArrowUp')) {
                event.preventDefault();
                slash.index = (slash.index + ((event.key === 'ArrowDown') ? 1 : slash.rows.length - 1 + ((slash.index < 0) ? 1 : 0))) % slash.rows.length;
                this.slashMark();
                return true;
            }

            if (((event.key === 'Enter') || (event.key === 'Tab')) && !event.shiftKey && (slash.index >= 0)) {
                event.preventDefault();
                this.slashPick();
                return true;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                this.slashSkip = slash.start;
                this.slashClose();
                return true;
            }

            if (['ArrowLeft', 'ArrowRight', 'Home', 'End', 'Enter', 'Tab'].indexOf(event.key) !== -1) {
                this.slashClose();
            }

            return false;
        }
    };

    // ── The rows of tools under a box ──────────────────────────────────

    // The box's own tools: icon, label key, shortcut, and what they do.
    var TOOLS = {
        undo: { icon: 'bi-arrow-counterclockwise', label: 'tool_undo', keys: 'Control+Z' },
        redo: { icon: 'bi-arrow-clockwise', label: 'tool_redo', keys: 'Control+Y' },
        bold: { icon: 'bi-type-bold', label: 'tool_bold', keys: 'Control+B', mark: 'bold' },
        italic: { icon: 'bi-type-italic', label: 'tool_italic', keys: 'Control+I', mark: 'italic' },
        strike: { icon: 'bi-type-strikethrough', label: 'tool_strike', keys: 'Control+Shift+X', mark: 'strike' },
        highlight: { icon: 'bi-highlighter', label: 'tool_highlight', keys: 'Control+Shift+H', mark: 'highlight' },
        code: { icon: 'bi-code', label: 'tool_code', keys: 'Control+E', mark: 'code' },
        link: { icon: 'bi-link-45deg', label: 'tool_link', keys: 'Control+K', mark: 'link' },
        bullets: { icon: 'bi-list-ul', label: 'tool_bullets', list: 'bullet' },
        numbers: { icon: 'bi-list-ol', label: 'tool_numbers', list: 'number' },
        quote: { icon: 'bi-quote', label: 'tool_quote', list: 'quote' },
        heading1: { icon: 'bi-type-h1', label: 'tool_heading1', heading: 1 },
        heading2: { icon: 'bi-type-h2', label: 'tool_heading2', heading: 2 },
        heading3: { icon: 'bi-type-h3', label: 'tool_heading3', heading: 3 },
        rule: { icon: 'bi-hr', label: 'tool_rule', rule: true },
        checklist: { icon: 'bi-ui-checks', label: 'tool_checklist', block: 'checklist' },
        table: { icon: 'bi-table', label: 'tool_table', block: 'table' },
        calc: { icon: 'bi-calculator', label: 'tool_calc', block: 'calc' },
        codeblock: { icon: 'bi-code-slash', label: 'tool_codeblock', block: 'code' },
        expand: { text: 'Aa', label: 'tool_expand', expand: true }
    };

    // What "/" offers in a note's box (options.slashInserts), in order: the
    // box's own tools, which do the insert. Headings and the rule have their
    // own buttons on the note's row and keys typed at a line's start.
    var SLASH = ['bullets', 'numbers', 'quote', 'checklist', 'table', 'calc', 'link', 'codeblock', 'highlight'];

    // A word in plain and in Turkish lower case: "İşaretle" and "işa" meet
    // only in Turkish, "Italic" and "ita" only in plain.
    function slashFold(text) {
        return [String(text).toLowerCase(), String(text).toLocaleLowerCase('tr')];
    }

    // The "/" list at the caret: what is written before it (chips as
    // U+FFFC), whether the caret stands where nothing may be inserted (code,
    // a link, a card), and the tools' labels. A "/" at a line's start or
    // after a space opens it; a word of a label or a tool's name beginning
    // with the word typed after it keeps an insert. Answers null (no list),
    // { start, plain: true } for "//", which types a plain "/", or
    // { start, word, names }.
    function slashInserts(before, blocked, labels) {
        if (blocked) {
            return null;
        }

        var plain = /(^|[\s\uFFFC])\/\/$/.exec(before);

        if (plain) {
            return { start: before.length - 2, plain: true };
        }

        var match = /(^|[\s\uFFFC])\/([^\s\/\uFFFC]{0,20})$/.exec(before);

        if (!match) {
            return null;
        }

        var typed = slashFold(match[2]);
        var names = SLASH.filter(function (name) {
            var words = (name + ' ' + String(labels[name] || '').replace(/\s*\(.*\)\s*$/, '')).split(/\s+/);

            return words.some(function (word) {
                var folded = slashFold(word);

                return (folded[0].indexOf(typed[0]) === 0) || (folded[1].indexOf(typed[1]) === 0);
            });
        });

        return names.length ? { start: before.length - match[2].length - 1, word: match[2], names: names } : null;
    }

    var MAC = /Mac|iPhone|iPad|iPod/.test((navigator && navigator.platform) || '');

    // A table, a checklist, a calculation or code from a row's button, as a
    // card at the caret.
    function insertFrom(editor, kind, options) {
        var scope = options.scope || function () { return editor.markup(); };
        var done = function (markup) {
            if (markup) {
                editor.insertBlock((kind === 'calc') ? 'code' : kind, markup);
            }
        };

        if (kind === 'checklist') {
            openChecklist('', done, { insertLabel: options.insertLabel });
        } else if (kind === 'table') {
            openTable({ columns: 3, rows: 3 }, done, { insertLabel: options.insertLabel, scope: scope });
        } else if (kind === 'calc') {
            openCalc('', done, { insertLabel: options.insertLabel, scope: scope });
        } else {
            openCode('', done, { insertLabel: options.insertLabel });
        }
    }

    /**
     * A row of tools for a writing box (an Editor), in the markup the rows
     * had when each screen drew its own: small icon buttons of the look
     * (.pg-icon-button) in a row of the caller's class.
     *
     * items, in order, each one of:
     *   - the name of one of the box's own tools: undo, redo, bold, italic,
     *     strike, highlight, code, link, bullets, numbers, quote, checklist, table,
     *     calc, codeblock, expand (a box that sends: the "Aa" switch, put in
     *     before the first group when the caller does not place it), and for
     *     a note's box (options.headings) heading1, heading2, heading3, rule;
     *   - a node the caller made (attach, emoji, voice, send), put in as it is;
     *   - an array of those, drawn as a group of options.groupClass.
     * options: className (the row's class), groupClass, label (the row's name
     * for a screen reader), insertLabel and scope (the table and calculation
     * windows; scope defaults to the box's own text).
     *
     * The row is a toolbar: the arrow keys, Home and End move between its
     * buttons, a click leaves the focus and the selection in the text, the
     * marks show as pressed for the caret or the selection, and undo and redo
     * are off while there is nothing to take back. Buttons the caller adds to
     * the row later take part as well.
     */
    function toolbar(editor, items, options) {
        var opts = options || {};
        var row = el('div', (opts.className || 'ws-note-actions') + ' ws-rich-tools');
        var pressed = {};
        var steps = {};
        var expander = null;
        var list = (items || []).slice();

        function named(within, name) {
            return within.some(function (item) {
                return (item === name) || (Array.isArray(item) && named(item, name));
            });
        }

        if (editor.options.onEnter && !named(list, 'expand')) {
            var first = list.findIndex(Array.isArray);

            list.splice((first === -1) ? list.length : first, 0, 'expand');
        }

        row.setAttribute('role', 'toolbar');
        row.setAttribute('aria-label', opts.label || t('tool_bar'));

        function make(name) {
            var spec = Object.prototype.hasOwnProperty.call(TOOLS, name) ? TOOLS[name] : null;

            if (!spec) {
                return null;
            }

            if (spec.expand && !editor.options.onEnter) {
                return null;
            }

            var label = t(spec.label);
            var node = button('pg-icon-button pg-icon-button-sm', spec.text || '', spec.icon, MAC ? label.replace(/Ctrl\+/g, '⌘') : label);

            node.setAttribute('data-ws-tool', name);

            if (spec.keys) {
                node.setAttribute('aria-keyshortcuts', MAC ? spec.keys.replace('Control', 'Meta') : spec.keys);
            }

            // The link opens its tip rather than switching on and off.
            if (spec.mark && (spec.mark !== 'link')) {
                node.setAttribute('aria-pressed', 'false');
                pressed[spec.mark] = node;
            }

            if (spec.list || spec.heading) {
                node.setAttribute('aria-pressed', 'false');
                pressed[name] = node;
            }

            if ((name === 'undo') || (name === 'redo')) {
                steps[name] = node;
            }

            if (spec.expand) {
                node.classList.add('ws-rich-expand');
                node.setAttribute('aria-pressed', 'false');
                expander = node;
            }

            node.addEventListener('click', function () {
                if (name === 'undo') {
                    editor.undo();
                } else if (name === 'redo') {
                    editor.redo();
                } else if (spec.mark) {
                    editor.format(spec.mark);
                } else if (spec.list) {
                    editor.list(name);
                } else if (spec.heading) {
                    editor.heading(spec.heading);
                } else if (spec.rule) {
                    editor.rule();
                } else if (spec.expand) {
                    editor.expand(!editor.expanded);
                } else {
                    insertFrom(editor, spec.block, opts);
                }
            });

            return node;
        }

        function put(parent, item) {
            if (Array.isArray(item)) {
                var group = el('div', opts.groupClass || 'ws-rich-tool-group');

                group.setAttribute('role', 'group');
                item.forEach(function (one) { put(group, one); });

                if (group.childNodes.length) {
                    parent.appendChild(group);
                }

                return;
            }

            var node = (typeof item === 'string') ? make(item) : item;

            if (node) {
                parent.appendChild(node);
            }
        }

        list.forEach(function (item) { put(row, item); });

        // mousedown, as on the bar over a selection: the text keeps the focus
        // and its selection while a button (or the row between them) is hit.
        row.addEventListener('mousedown', function (event) {
            var target = event.target;

            if (!(target.closest && target.closest('input, textarea, select, [contenteditable="true"]'))) {
                event.preventDefault();
            }
        });

        row.addEventListener('keydown', function (event) {
            var moves = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
            var current = (event.target.closest && event.target.closest('button')) || null;

            if ((moves.indexOf(event.key) === -1) || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || !current || !row.contains(current)) {
                return;
            }

            var list = Array.prototype.filter.call(row.querySelectorAll('button'), function (one) {
                return !one.disabled && (one.getClientRects().length > 0);
            });
            var index = list.indexOf(current);

            if (index === -1) {
                return;
            }

            var next = (event.key === 'Home') ? 0 : ((event.key === 'End') ? list.length - 1
                : (index + ((event.key === 'ArrowLeft') ? list.length - 1 : 1)) % list.length);

            event.preventDefault();
            list[next].focus();
        });

        function refresh() {
            var state = editor.formatState();

            Object.keys(pressed).forEach(function (name) {
                pressed[name].setAttribute('aria-pressed', state[name] ? 'true' : 'false');
            });

            if (steps.undo) {
                steps.undo.disabled = !editor.canUndo();
            }

            if (steps.redo) {
                steps.redo.disabled = !editor.canRedo();
            }

            if (expander) {
                expanded();
            }
        }

        // The expanded box shows every tool of the row (the stylesheet hides
        // the groups of a narrow one) and the composer's hint names the keys
        // that send there. A touch screen has no Ctrl key and sends with the
        // button only (enterSends()), so it names none.
        function expanded() {
            var on = !!editor.expanded;
            var hint = row.querySelector('.ws-composer-hint');

            expander.setAttribute('aria-pressed', on ? 'true' : 'false');
            row.classList.toggle('is-expanded', on);

            if (hint) {
                if (hint.wsHint === undefined) {
                    hint.wsHint = hint.textContent;
                }

                var text = (on && !touchScreen()) ? keyLabel(t('tool_expand_hint'), MAC) : hint.wsHint;

                if (hint.textContent !== text) {
                    hint.textContent = text;
                }
            }
        }

        editor.watch(refresh);
        refresh();

        return row;
    }

    // ── Design windows ─────────────────────────────────────────────────

    // The main button of a block window's head: the caller's word for a new
    // block (My Notes passes "Add to the note"), "Add to the message" when
    // it passes none, "Update" for a block opened again. Gated: dim until
    // something changed; it never asks.
    // The main button's word a writing box gives its block windows: its
    // slash inserts' word ("Add to the note" in a note's box), '' for the
    // message's own.
    function boxInsertLabel(options) {
        return (options && options.slashInserts && options.slashInserts.insertLabel) || '';
    }

    function windowMain(isNew, insertLabel) {
        return { label: isNew ? (insertLabel || t('insert_to_message')) : t('update_block'), icon: 'bi-check2', gate: true };
    }

    // The checklist head's meta: its item count.
    function checklistMeta(count) {
        return t(count === 1 ? 'checklist_count_one' : 'checklist_count', count);
    }

    // A block window. With `head` ({kind, name, meta, main}, and rename,
    // nameMax, placeholder and undo where the window has them) and the document head's
    // script loaded, the head (pgDocHead.build()) is the dialog's first
    // child and the body its second: no title bar, no foot, no Cancel; it
    // closes by its Close. Without them it keeps the title bar and the foot
    // with Cancel and the main button.
    function modal(title, size, head) {
        var headed = !!(head && window.pgDocHead);
        var node = el('dialog', 'dialog ws-designer sm-down:dialog-fullscreen ' + (size || 'dialog-lg'));
        // What the main button runs (win.onMain()).
        var onMain = null;

        if (!headed) {
            node.innerHTML = '<div class="dialog-header"><h5 class="dialog-title"></h5><button type="button" class="btn-close" data-bs-dismiss="dialog"></button></div>'
                + '<div class="dialog-body"></div><div class="dialog-footer"></div>';
            node.querySelector('.dialog-title').textContent = title;
            node.querySelector('.btn-close').setAttribute('aria-label', t('close'));
        } else {
            head = window.pgDocHead.build({
                kind: head.kind,
                name: head.name,
                rename: head.rename,
                nameMax: head.nameMax,
                placeholder: head.placeholder,
                meta: head.meta,
                undo: head.undo,
                main: {
                    label: head.main.label,
                    icon: head.main.icon,
                    gate: head.main.gate,
                    onClick: function () { if (onMain) { onMain(); } }
                },
                close: {
                    label: t('close'),
                    onClick: function () { pgUI.dialog.hide(node); }
                }
            });
            node.tabIndex = -1;
            node.setAttribute('aria-label', title);
            node.appendChild(head.root);
            node.appendChild(el('div', 'dialog-body'));
        }

        document.body.appendChild(node);

        var instance = window.pgUI ? pgUI.dialog.get(node) : null;
        // The window's state when it opened (null: nothing holds it yet),
        // and how to read it now (win.guard()); leaving once it closes by
        // its main button or after a yes.
        var read = null;
        var start = '';
        var leaving = false;
        var watchers = [];
        var api;

        function state() {
            return (api.titleField ? api.titleField.value : '') + '\u0000' + read();
        }

        // After anything done in the body: the state shows "Unsaved
        // changes" and the main button lights up while the window differs
        // from what it was when it opened; the window's own watchers redraw
        // what they show in the head.
        function refresh() {
            if (!read) {
                return;
            }

            var changed = state() !== start;

            if (headed) {
                head.setState(changed ? 'unsaved' : null);
                head.setMain({ dirty: changed });
            }

            watchers.forEach(function (watcher) { watcher(); });
        }

        if (headed) {
            ['input', 'change', 'click', 'keyup'].forEach(function (type) {
                node.querySelector('.dialog-body').addEventListener(type, refresh);
            });
        }

        // A change asks before the window drops it, whichever way it is
        // closed (its close button, Cancel, Escape, a press outside); a yes
        // closes it, anything else keeps it as it is.
        pgUI.dialog.on(node, 'hide', function (event) {
            var kit = window.PGWsKit;

            if (leaving || !read || !kit || !kit.ask || state() === start) {
                return;
            }

            event.preventDefault();
            kit.ask(t('window_close_unsaved'), t('window_close_discard'), true).then(function (yes) {
                if (yes) {
                    leaving = true;
                    pgUI.dialog.hide(node);
                }
            });
        });

        pgUI.dialog.on(node, 'hidden', function () {
            hideBar();
            hideTip();

            if (headed) {
                head.destroy();
            }

            node.remove();
        });

        api = {
            node: node,
            body: node.querySelector('.dialog-body'),
            footer: node.querySelector('.dialog-footer'),
            head: headed ? head : null,
            titleField: null,
            show: function () { if (instance) { instance.show(); } },
            hide: function () { if (instance) { instance.hide(); } },
            // What the window would hand over, read now and on each close:
            // a close asks only while it differs from what it was here. What
            // is in no text yet (unsaved) differs from the start: no state
            // is null.
            guard: function (reader, unsaved) {
                read = reader;
                start = unsaved ? null : state();
                refresh();
            },
            // Runs after each change in the body (the head's meta).
            watch: function (watcher) {
                watchers.push(watcher);
            },
            // A change made outside the body (a name renamed in the head).
            changed: function () {
                refresh();
            },
            // The main button: the head's, or without a head the foot's,
            // beside Cancel, with the head's word.
            onMain: function (callback) {
                onMain = callback;

                if (!headed) {
                    footerButtons(api, callback, head && head.main ? head.main.label : null);
                }
            },
            // Closes the window, then hands its result over: a Bootstrap 6
            // dialog stays modal until its closing animation ends, and the
            // page under it is inert till then, so a box there could take
            // neither the focus nor the text.
            finish: function (callback) {
                leaving = true;

                if (!instance) {
                    callback();
                    return;
                }

                pgUI.dialog.hide(node).then(function () { callback(); });
            }
        };

        return api;
    }

    // A small menu at the pointer (the table's cell menu).
    var menuNode = null;

    function closeMenu() {
        if (menuNode) {
            menuNode.remove();
            menuNode = null;
        }
    }

    function menu(x, y, items, host) {
        closeMenu();
        menuNode = el('div', 'ws-ctx contextmenu popover shadow-lg ws-designer-menu');

        var body = el('div', 'popover-body');

        items.forEach(function (item) {
            if (item === '-') {
                body.appendChild(el('hr', 'divider my-1'));
                return;
            }

            var entry = button('btn btn-link pg-link-body-emphasis text-start text-decoration-none ws-ctx-item' + (item.danger ? ' ws-ctx-danger' : ''), item.label, item.icon);
            entry.disabled = !!item.disabled;
            entry.addEventListener('mousedown', function (event) { event.preventDefault(); });
            entry.addEventListener('click', function () {
                closeMenu();
                item.action();
            });
            body.appendChild(entry);
        });

        menuNode.appendChild(body);
        (host || document.body).appendChild(menuNode);
        menuNode.style.left = Math.max(8, Math.min(x, window.innerWidth - menuNode.offsetWidth - 8)) + 'px';
        menuNode.style.top = Math.max(8, Math.min(y, window.innerHeight - menuNode.offsetHeight - 8)) + 'px';
    }

    document.addEventListener('mousedown', function (event) {
        if (menuNode && !menuNode.contains(event.target)) {
            closeMenu();
        }
    }, true);

    // Escape closes the menu or the format bar only, not the window they
    // were opened in.
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !(menuNode || bar)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (menuNode) {
            closeMenu();
        } else {
            window.clearTimeout(barTimer);
            hideBar();
        }
    }, true);

    // The foot of a window without the document head: Cancel and the main
    // button, named by windowMain().
    function footerButtons(win, onSave, label) {
        var cancel = button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
        cancel.setAttribute('data-bs-dismiss', 'dialog');
        win.footer.appendChild(cancel);

        var save = button('pg-button pg-button-fill pg-button-sm', label, 'bi-check2');
        save.addEventListener('click', onSave);
        win.footer.appendChild(save);
    }

    function cellSurface(markup, tag) {
        var cell = el(tag || 'div', 'ws-cell-edit');

        cell.contentEditable = 'true';
        bindSurface(cell, true);
        inlineNodes(markup || '', {}, cell);

        return cell;
    }

    // ── The table window ──

    function sheetLetter(index) {
        return String.fromCharCode(65 + index);
    }

    // The table window's head meta: its size, the header row counted.
    function tableMeta(columns, rows) {
        return t(columns === 1 ? 'table_size_one_column' : 'table_size', columns, rows);
    }

    // The table window's history: record() keeps the state before a change
    // and drops what could be redone; undo(now) and redo(now) answer the
    // state to go to and keep `now` for the other way, or null at an end.
    // The oldest steps past `limit` are dropped.
    function tableHistory(limit) {
        var back = [];
        var ahead = [];

        return {
            record: function (state) {
                back.push(state);

                if (back.length > limit) {
                    back.shift();
                }

                ahead = [];
            },
            undo: function (now) {
                if (!back.length) {
                    return null;
                }

                ahead.push(now);

                return back.pop();
            },
            redo: function (now) {
                if (!ahead.length) {
                    return null;
                }

                back.push(now);

                return ahead.pop();
            },
            canUndo: function () {
                return back.length > 0;
            },
            canRedo: function () {
                return ahead.length > 0;
            }
        };
    }

    // What a key asks of the table window's history: Ctrl+Z (Cmd on a Mac)
    // undo, Ctrl+Y and Ctrl+Shift+Z redo; '' for any other key.
    function tableHistoryKey(event) {
        if (!(event.ctrlKey || event.metaKey) || event.altKey) {
            return '';
        }

        var key = String(event.key).toLowerCase();

        if (key === 'z') {
            return event.shiftKey ? 'redo' : 'undo';
        }

        return (key === 'y') ? 'redo' : '';
    }

    // A column (with its header and alignment) or a body row of the table's
    // model swapped with its neighbour `by` (-1 or 1). The header row does
    // not move; false when the move would pass an end. Formulas keep their
    // text, as when a row or column is added or removed.
    function tableMove(model, axis, from, by) {
        var to = from + by;
        var swap = function (list) {
            var held = list[from];

            list[from] = list[to];
            list[to] = held;
        };

        if (axis === 'column') {
            if (from < 0 || to < 0 || from >= model.head.length || to >= model.head.length) {
                return false;
            }

            swap(model.head);
            swap(model.align);
            model.rows.forEach(swap);

            return true;
        }

        if (from < 0 || to < 0 || from >= model.rows.length || to >= model.rows.length) {
            return false;
        }

        swap(model.rows);

        return true;
    }

    // The rows of cells of a text copied from a sheet: tab-separated cells,
    // a line a row. Excel and Google Sheets quote a cell that holds a line
    // break, a tab or a quote ("" for a quote inside), so a field opening
    // with a quote is read up to its closing quote, its line breaks kept in
    // the cell; a quote that opens no closed field stays as written. The
    // empty line a copy ends with is not a row.
    function tableClipboardRows(text) {
        text = String(text || '').replace(/\r\n?/g, '\n');

        var rows = [];
        var cells = [];
        var at = 0;

        while (at <= text.length) {
            var value = null;

            if (text.charAt(at) === '"') {
                var close = at + 1;
                var quoted = '';

                while (close < text.length) {
                    var next = text.indexOf('"', close);

                    if (next < 0) {
                        break;
                    }

                    quoted += text.slice(close, next);

                    if (text.charAt(next + 1) === '"') {
                        quoted += '"';
                        close = next + 2;
                        continue;
                    }

                    var after = text.charAt(next + 1);

                    if (after === '' || after === '\t' || after === '\n') {
                        value = quoted;
                        at = next + 1;
                    }

                    break;
                }
            }

            if (value === null) {
                var end = at;

                while (end < text.length && text.charAt(end) !== '\t' && text.charAt(end) !== '\n') {
                    end++;
                }

                value = text.slice(at, end);
                at = end;
            }

            cells.push(value);

            if (text.charAt(at) === '\t') {
                at++;
                continue;
            }

            rows.push(cells);
            cells = [];

            if (at >= text.length) {
                break;
            }

            at++;

            if (at === text.length) {
                break;
            }
        }

        while (rows.length && rows[rows.length - 1].length === 1 && rows[rows.length - 1][0] === '') {
            rows.pop();
        }

        return rows;
    }

    // Cells copied in a sheet (rows of tab-separated cells) written into the
    // table's model from the cell at `row` (-1 the header row) and `column`,
    // right and down. Columns are added up to `maxColumns` (named by
    // `label(number)`), body rows up to `maxRows`; what does not fit is left
    // out. Answers {changed, cut}.
    function tablePaste(model, text, row, column, maxColumns, maxRows, label) {
        var cut = false;
        var changed = false;

        tableClipboardRows(text).forEach(function (line, down) {
            var at = row + down;

            if (at >= maxRows) {
                cut = true;
                return;
            }

            line.forEach(function (value, right) {
                var to = column + right;

                if (to >= maxColumns) {
                    cut = true;
                    return;
                }

                while (model.head.length <= to) {
                    model.head.push(label(model.head.length + 1));
                    model.align.push('');
                    model.rows.forEach(function (cells) { cells.push(''); });
                }

                while (model.rows.length <= at) {
                    model.rows.push(model.head.map(function () { return ''; }));
                }

                var cells = (at < 0) ? model.head : model.rows[at];

                // A cell of the table holds one line: a line break in a
                // copied cell becomes a space.
                cells[to] = value.replace(/\s*\n\s*/g, ' ').trim();
                changed = true;
            });
        });

        return { changed: changed, cut: cut };
    }

    // The table window: under the document head the Excel editor's parts,
    // a bar (rows, columns, the column's alignment, ready formulas), the
    // formula line, the grid and one status line. A cell is chosen first and
    // written in once typed into or double-clicked; Enter keeps what was
    // written, Escape puts the old text back, Tab goes on. A column's letter
    // and a row's number open their insert, move, align and delete menu.
    // Every change is a step of the window's history (Undo and Redo in the
    // head, Ctrl+Z and Ctrl+Y); cells copied in a sheet paste into the grid
    // from the chosen cell.
    function openTable(markup, done, options) {
        options = options || {};

        var titling = titled(markup, done);

        markup = titling.markup;
        done = titling.done;

        var MAX_COLUMNS = 12;
        var MAX_ROWS = 200;
        var model = { head: [], rows: [], align: [] };
        var fresh = !!options.fresh || !(typeof markup === 'string' && markup);

        if (markup && typeof markup === 'string') {
            var lines = markup.split('\n');

            model.head = tableCells(lines[0] || '');
            model.align = tableAlignments(lines[1] || '') || [];
            model.rows = lines.slice(2).filter(tableRow).map(tableCells);
        } else {
            var columns = Math.max(1, Math.min(MAX_COLUMNS, (markup && markup.columns) || 3));
            var rows = Math.max(1, Math.min(MAX_ROWS, (markup && markup.rows) || 2));

            for (var c = 0; c < columns; c++) {
                model.head.push(t('table_column', c + 1));
            }

            for (var r = 0; r < rows; r++) {
                model.rows.push(model.head.map(function () { return ''; }));
            }
        }

        var width = Math.max(1, model.head.length);

        model.rows = model.rows.map(function (row) {
            while (row.length < width) {
                row.push('');
            }

            return row.slice(0, width);
        });

        while (model.align.length < width) {
            model.align.push('');
        }

        var untitled = t('table_untitled');
        // The window's history: the grid as JSON before each change and the
        // cell chosen then; `last` is the grid as the last step left it.
        var history = tableHistory(100);
        var last = null;
        var restoring = false;
        // Head: the table's tile, its title as the name (renamed in place,
        // "Untitled table" while it has none), the size as meta.
        var win = modal(t('designer_table'), 'dialog-xl', {
            kind: { icon: 'bi-table', tone: 'teal', label: t('tool_table') },
            name: titling.title,
            nameMax: 160,
            placeholder: untitled,
            rename: function (name) {
                titling.set(name === untitled ? '' : name);
                nameTip();
                win.changed();
            },
            meta: tableMeta(width, model.rows.length + 1),
            undo: {
                onUndo: function () { walk('undo'); },
                onRedo: function () { walk('redo'); },
                canUndo: false,
                canRedo: false
            },
            main: windowMain(fresh, options.insertLabel)
        });

        // The name's tooltip tells what a title is for, as the title
        // field's help did.
        function nameTip() {
            var name = win.head ? win.head.root.querySelector('.pg-doc-head-name') : null;

            if (name) {
                name.title = t('block_title_help');
            }
        }

        win.node.classList.add('ws-table-window');

        if (win.head) {
            nameTip();
        } else {
            titling.attach(win);
        }

        var view = el('div', 'office-view');
        var book = el('div', 'office-book');
        var tools = el('div', 'office-format');
        var sheetBar = el('div', 'ws-sheet-bar');
        var refBox = el('span', 'ws-sheet-ref', 'A1');
        var formulaInput = el('input', tipFieldClass(touchScreen()) + ' ws-sheet-formula');
        var resultBox = el('span', 'ws-sheet-result');
        var pane = el('div', 'office-pane');
        var table = el('table', 'office-sheet');
        // The chosen cell (row -1 is the header row) and the one being
        // written in: {cell, before}.
        var current = { row: -1, column: 0 };
        var editing = null;
        var results = {};
        var headMenuNode = null;
        var statusLine = el('div', 'office-note office-status', t('table_status', MAX_COLUMNS, MAX_ROWS));
        // The formula line's text when it took the focus: Ctrl+Z is its own
        // while what it holds differs.
        var formulaStart = '';

        tools.setAttribute('role', 'toolbar');
        tools.setAttribute('aria-label', t('table_tools'));
        table.setAttribute('role', 'grid');
        table.setAttribute('aria-label', t('tool_table'));
        formulaInput.type = 'text';
        formulaInput.spellcheck = false;
        formulaInput.setAttribute('aria-label', t('table_formula_bar'));
        formulaInput.placeholder = t('table_formula_bar');
        sheetBar.appendChild(refBox);
        sheetBar.appendChild(formulaInput);
        sheetBar.appendChild(resultBox);
        pane.appendChild(table);
        book.appendChild(tools);
        book.appendChild(sheetBar);
        book.appendChild(pane);
        book.appendChild(statusLine);
        view.appendChild(book);
        win.body.appendChild(view);

        // A cell of the grid (its th or td) and what it holds: its formula
        // while it shows the value, its words otherwise.
        function cellAt(row, column) {
            return table.querySelector('[data-row="' + row + '"][data-column="' + column + '"]');
        }

        function cellValue(cell) {
            var surface = cell.firstChild;

            return surface.hasAttribute('data-raw') ? surface.getAttribute('data-raw') : serialize(surface, true);
        }

        // A formula cell that is not being written in shows what it comes
        // to, at the right as a figure.
        function showValue(cell) {
            if (!cell || (editing && editing.cell === cell)) {
                return;
            }

            var surface = cell.firstChild;
            var raw = cellValue(cell);
            var found = results[(+cell.getAttribute('data-row') + 1) + ':' + cell.getAttribute('data-column')];

            if (!isFormula(raw) || !found) {
                if (surface.hasAttribute('data-raw')) {
                    surface.textContent = raw;
                    surface.removeAttribute('data-raw');
                }

                cell.classList.remove('office-num');
                surface.classList.remove('ws-cell-error');
                cell.removeAttribute('title');
                return;
            }

            surface.setAttribute('data-raw', raw);
            surface.textContent = found.display;
            cell.classList.add('office-num');
            surface.classList.toggle('ws-cell-error', !!found.error);
            cell.title = raw + (found.error ? ' · ' + found.error : '');
        }

        function showValues() {
            Array.prototype.forEach.call(table.querySelectorAll('[data-column]'), showValue);
            showCurrent();
        }

        // The formula line: the chosen cell's name, its formula or words
        // and, for a formula, what it comes to.
        function showCurrent() {
            var cell = cellAt(current.row, current.column);
            var found = results[(current.row + 1) + ':' + current.column];
            var raw = cell ? cellValue(cell) : '';

            refBox.textContent = sheetLetter(current.column) + (current.row + 2);

            if (document.activeElement !== formulaInput) {
                formulaInput.value = raw;
            }

            resultBox.textContent = (isFormula(raw) && found) ? found.display : '';
            resultBox.classList.toggle('ws-sheet-error-text', !!(found && found.error));
            resultBox.title = (found && found.error) ? found.error : '';
        }

        // The formula line writes into the cell it names.
        formulaInput.addEventListener('input', function () {
            var cell = cellAt(current.row, current.column);

            if (!cell) {
                return;
            }

            cell.firstChild.removeAttribute('data-raw');
            cell.firstChild.classList.remove('ws-cell-error');
            cell.classList.remove('office-num');
            cell.firstChild.textContent = formulaInput.value;
            later();
        });

        formulaInput.addEventListener('focus', function () {
            formulaStart = formulaInput.value;
        });

        formulaInput.addEventListener('change', remember);

        formulaInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                down();
            }
        });

        // Formulas (cells starting with =, not a highlight) worked out as
        // they are typed, by the code that works them out in the message
        // itself.
        var calcTimer = 0;
        var calcSerial = 0;

        function later() {
            clearTimeout(calcTimer);
            calcTimer = setTimeout(recalc, 350);
        }

        function recalc() {
            read();

            var grid = [model.head].concat(model.rows);
            var formulas = grid.some(function (row) {
                return row.some(isFormula);
            });

            if (!formulas || !CFG.api_url) {
                results = {};
                showValues();
                return;
            }

            var mine = ++calcSerial;

            calcAsk({ grid: grid, scope: options.scope ? options.scope() : '' }).then(function (json) {
                if ((mine !== calcSerial) || !json || (json.status !== 'success')) {
                    return;
                }

                results = {};

                json.data.cells.forEach(function (cell) {
                    if (cell.formula) {
                        results[cell.r + ':' + cell.c] = cell;
                    }
                });

                showValues();
            }).catch(function () {});
        }

        // The grid as it is on the screen, back into the model.
        function read() {
            model.head = Array.prototype.map.call(table.querySelectorAll('[data-row="-1"]'), cellValue);
            model.rows = Array.prototype.map.call(table.querySelectorAll('tbody tr'), function (tr) {
                return Array.prototype.map.call(tr.querySelectorAll('[data-column]'), cellValue);
            });
        }

        // Before a change of rows, columns or cells: what is being written
        // is kept first, as a step of its own.
        function change() {
            if (editing) {
                stopEdit(true);
            }

            read();
        }

        // ── History ──

        function gridState() {
            return JSON.stringify({ head: model.head, rows: model.rows, align: model.align });
        }

        function showSteps() {
            if (win.head) {
                win.head.setUndo(history.canUndo(), history.canRedo());
            }
        }

        // After a change: the grid before it is a step back, with the cell
        // chosen when it was made.
        function remember() {
            if (restoring) {
                return;
            }

            read();

            var now = gridState();

            if (last !== null && now !== last) {
                history.record({ grid: last, row: current.row, column: current.column });
            }

            last = now;
            showSteps();
        }

        // Undo or Redo: what is being written is kept first, so that is the
        // change taken back; the grid is drawn again and its cell chosen.
        function walk(which) {
            change();
            remember();
            closeHeadMenu(false);
            closeMenu();

            var state = history[which]({ grid: gridState(), row: current.row, column: current.column });

            if (!state) {
                return;
            }

            var saved = JSON.parse(state.grid);

            model.head = saved.head;
            model.rows = saved.rows;
            model.align = saved.align;
            restoring = true;
            draw();
            restoring = false;
            last = state.grid;
            showSteps();
            select(state.row, state.column);
        }

        // Ctrl+Z and Ctrl+Y anywhere in the window. A cell being written in
        // and the formula line keep them while their text differs from the
        // one they started with; the head's name field keeps its own.
        win.node.addEventListener('keydown', function (event) {
            var which = tableHistoryKey(event);
            var target = event.target;

            if (!which || event.defaultPrevented || event.isComposing) {
                return;
            }

            if (editing && editing.cell.contains(target)) {
                if (serialize(editing.cell.firstChild, true) !== editing.before) {
                    return;
                }
            } else if (target === formulaInput) {
                if (formulaInput.value !== formulaStart) {
                    return;
                }
            } else if (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA') {
                return;
            }

            event.preventDefault();
            walk(which);
        });

        // ── Choosing and writing ──

        function caretAtEnd(node) {
            var range = document.createRange();

            range.selectNodeContents(node);
            range.collapse(false);
            window.getSelection().removeAllRanges();
            window.getSelection().addRange(range);
        }

        // Frames a cell and takes the focus to it; what was being written
        // elsewhere is kept.
        function select(row, column) {
            row = Math.max(-1, Math.min(model.rows.length - 1, row));
            column = Math.max(0, Math.min(model.head.length - 1, column));

            if (editing) {
                stopEdit(true);
            }

            remember();

            Array.prototype.forEach.call(table.querySelectorAll('.office-selected'), function (old) {
                old.classList.remove('office-selected');
                old.tabIndex = -1;
            });

            current.row = row;
            current.column = column;

            var cell = cellAt(row, column);

            if (cell) {
                cell.classList.add('office-selected');
                cell.tabIndex = 0;
                cell.focus();
            }

            drawTools();
            showCurrent();
        }

        // Writing in the chosen cell: from its words (a double click, F2)
        // or from nothing (a key typed). A formula cell shows its formula.
        function startEdit(clear) {
            var cell = cellAt(current.row, current.column);

            if (!cell || editing) {
                return;
            }

            var surface = cell.firstChild;

            editing = { cell: cell, before: cellValue(cell) };

            if (surface.hasAttribute('data-raw')) {
                surface.textContent = surface.getAttribute('data-raw');
                surface.removeAttribute('data-raw');
            }

            surface.classList.remove('ws-cell-error');
            cell.classList.remove('office-num');
            cell.classList.add('office-editing');
            surface.classList.add('office-editor');
            surface.contentEditable = 'true';

            if (clear) {
                surface.textContent = '';
            }

            surface.focus();
            caretAtEnd(surface);
            formulaInput.value = clear ? '' : editing.before;
        }

        // Done writing: `keep` false puts the old text back (Escape).
        function stopEdit(keep) {
            if (!editing) {
                return;
            }

            var cell = editing.cell;
            var surface = cell.firstChild;
            var before = editing.before;

            editing = null;
            surface.contentEditable = 'false';
            surface.classList.remove('office-editor');
            cell.classList.remove('office-editing');

            if (!keep) {
                surface.textContent = '';
                inlineNodes(before, {}, surface);
            }

            showValue(cell);
            showCurrent();
            later();
            remember();
            win.changed();
        }

        // Enter: the cell below; the last row grows one.
        function down() {
            if (current.row === model.rows.length - 1) {
                addRow(model.rows.length);
            } else {
                select(current.row + 1, current.column);
            }
        }

        // Tab: the next cell, the first of the next row at a row's end, a
        // new row after the last cell; Shift+Tab goes back.
        function across(back) {
            var row = current.row;
            var column = current.column;
            var lastColumn = model.head.length - 1;

            if (back) {
                if (column > 0) {
                    select(row, column - 1);
                } else if (row >= 0) {
                    select(row - 1, lastColumn);
                }
            } else if (column < lastColumn) {
                select(row, column + 1);
            } else if (row === model.rows.length - 1) {
                addRow(model.rows.length);
                select(model.rows.length - 1, 0);
            } else {
                select(row + 1, 0);
            }
        }

        table.addEventListener('mousedown', function (event) {
            var cell = event.target.closest('[data-column]');

            if (!cell || event.button !== 0 || (editing && editing.cell === cell)) {
                return;
            }

            event.preventDefault();
            select(+cell.getAttribute('data-row'), +cell.getAttribute('data-column'));
        });

        table.addEventListener('dblclick', function (event) {
            var cell = event.target.closest('[data-column]');

            if (cell && !(editing && editing.cell === cell)) {
                select(+cell.getAttribute('data-row'), +cell.getAttribute('data-column'));
                startEdit(false);
            }
        });

        table.addEventListener('contextmenu', function (event) {
            var cell = event.target.closest('[data-column]');

            if (!cell) {
                return;
            }

            event.preventDefault();

            var row = +cell.getAttribute('data-row');
            var column = +cell.getAttribute('data-column');

            if (!(editing && editing.cell === cell)) {
                select(row, column);
            }

            menu(event.clientX, event.clientY, cellMenuItems(row, column), win.node);
        });

        // Leaving a cell being written in (a click on the formula line, the
        // bar or elsewhere) keeps what was written.
        table.addEventListener('focusout', function (event) {
            if (editing && event.target === editing.cell.firstChild) {
                window.setTimeout(function () {
                    if (editing && !editing.cell.contains(document.activeElement)) {
                        stopEdit(true);
                    }
                }, 0);
            }
        });

        table.addEventListener('input', function (event) {
            if (editing && editing.cell.contains(event.target)) {
                formulaInput.value = serialize(editing.cell.firstChild, true);
            }

            later();
        });

        table.addEventListener('keydown', function (event) {
            var cell = event.target.closest ? event.target.closest('[data-column]') : null;

            if (!cell || event.defaultPrevented || event.isComposing || event.keyCode === 229) {
                return;
            }

            var key = event.key;

            if (editing) {
                if (key === 'Escape') {
                    // Puts the old text back; the window stays open.
                    event.preventDefault();
                    event.stopPropagation();
                    stopEdit(false);
                    cell.focus();
                } else if (key === 'Enter' && !event.shiftKey) {
                    event.preventDefault();
                    stopEdit(true);
                    down();
                } else if (key === 'Tab') {
                    event.preventDefault();
                    stopEdit(true);
                    across(event.shiftKey);
                }

                return;
            }

            var moves = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };

            if (moves[key]) {
                event.preventDefault();
                select(current.row + moves[key][0], current.column + moves[key][1]);
            } else if (key === 'Enter') {
                event.preventDefault();
                down();
            } else if (key === 'Tab') {
                event.preventDefault();
                across(event.shiftKey);
            } else if (key === 'F2') {
                event.preventDefault();
                startEdit(false);
            } else if (key === 'Delete' || key === 'Backspace') {
                event.preventDefault();
                startEdit(true);
                stopEdit(true);
                cell.focus();
            } else if (key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                // The key typed starts the cell's new text.
                event.preventDefault();
                startEdit(true);

                if (!command('insertText', key)) {
                    editing.cell.firstChild.textContent = key;
                    caretAtEnd(editing.cell.firstChild);
                }

                formulaInput.value = key;
                later();
            }
        });

        // ── Rows and columns ──

        function addRow(at) {
            change();

            if (model.rows.length >= MAX_ROWS) {
                return;
            }

            model.rows.splice(at, 0, model.head.map(function () { return ''; }));
            draw();
            select(at, Math.max(0, current.column));
        }

        function addColumn(at) {
            change();

            if (model.head.length >= MAX_COLUMNS) {
                return;
            }

            model.head.splice(at, 0, t('table_column', model.head.length + 1));
            model.align.splice(at, 0, '');
            model.rows.forEach(function (row) { row.splice(at, 0, ''); });
            draw();
            select(-1, at);
        }

        function removeRow(at) {
            change();

            if (model.rows.length <= 1 || at < 0) {
                return;
            }

            model.rows.splice(at, 1);
            draw();
            select(Math.min(at, model.rows.length - 1), current.column);
        }

        function removeColumn(at) {
            change();

            if (model.head.length <= 1) {
                return;
            }

            model.head.splice(at, 1);
            model.align.splice(at, 1);
            model.rows.forEach(function (row) { row.splice(at, 1); });
            draw();
            select(current.row, Math.min(at, model.head.length - 1));
        }

        function setAlign(column, side) {
            change();
            model.align[column] = side;
            draw();
            select(current.row, column);
        }

        // A column or a row moved by one place; the chosen cell goes with it.
        function move(axis, at, by) {
            change();

            if (!tableMove(model, axis, at, by)) {
                return;
            }

            draw();

            if (axis === 'column') {
                select(current.row, at + by);
            } else {
                select(at + by, current.column);
            }
        }

        // Cells copied in a sheet, pasted on the chosen cell (not one being
        // written in, which takes the text itself): the grid is filled from
        // it right and down, and the status line tells what did not fit.
        function pasteCells(event) {
            var active = document.activeElement;

            if (editing || !event.clipboardData || !active || !table.contains(active) || !active.closest('[data-column]')) {
                return;
            }

            var text = String(event.clipboardData.getData('text/plain') || '');

            event.preventDefault();
            change();

            var answer = tablePaste(model, text, current.row, current.column, MAX_COLUMNS, MAX_ROWS, function (number) {
                return t('table_column', number);
            });

            if (!answer.changed) {
                return;
            }

            draw();

            if (answer.cut) {
                statusLine.textContent = t('table_paste_cut', MAX_COLUMNS, MAX_ROWS);
            }

            select(current.row, current.column);
        }

        document.addEventListener('paste', pasteCells);
        pgUI.dialog.on(win.node, 'hidden', function () {
            document.removeEventListener('paste', pasteCells);
        });

        // ── Formula patterns ──

        // A formula into a cell, which then shows it for a last change.
        function setFormula(row, column, formula) {
            change();

            if (row < 0) {
                model.head[column] = formula;
            } else if (model.rows[row]) {
                model.rows[row][column] = formula;
            }

            draw();
            select(row, column);
        }

        function patternItems() {
            var row = current.row;
            var column = current.column;
            var at = row + 2;
            var body = row >= 0;
            var above = row >= 1;
            var last = model.rows.length + 1;
            var cell = function (columnIndex, rowNumber) { return sheetLetter(columnIndex) + rowNumber; };
            var left = (column >= 1) ? cell(column - 1, at) : '';
            var left2 = (column >= 2) ? cell(column - 2, at) : '';
            var columnAbove = above ? cell(column, 2) + ':' + cell(column, at - 1) : '';
            var put = function (formula) {
                return function () { setFormula(row, column, formula); };
            };

            return [
                { icon: 'bi-arrow-up', label: t('table_fx_col_sum'), disabled: !above, action: put('=' + calcName('SUM') + '(' + columnAbove + ')') },
                { icon: 'bi-arrow-up', label: t('table_fx_col_avg'), disabled: !above, action: put('=' + calcName('AVERAGE') + '(' + columnAbove + ')') },
                { icon: 'bi-arrow-up', label: t('table_fx_col_max'), disabled: !above, action: put('=' + calcName('MAX') + '(' + columnAbove + ')') },
                { icon: 'bi-arrow-up', label: t('table_fx_col_min'), disabled: !above, action: put('=' + calcName('MIN') + '(' + columnAbove + ')') },
                '-',
                { icon: 'bi-arrow-left', label: t('table_fx_row_sum'), disabled: !body || column < 1, action: put('=' + calcName('SUM') + '(' + cell(0, at) + ':' + left + ')') },
                { icon: 'bi-x-lg', label: t('table_fx_mul'), disabled: !body || column < 2, action: put('=' + left2 + '*' + left) },
                { icon: 'bi-dash-lg', label: t('table_fx_diff'), disabled: !body || column < 2, action: put('=' + left2 + '-' + left) },
                { icon: 'bi-graph-up-arrow', label: t('table_fx_change'), disabled: !body || column < 2, action: put('=' + calcName('ROUND') + '((' + left + '-' + left2 + ')/' + left2 + '*100; 1)') },
                '-',
                { icon: 'bi-percent', label: t('table_fx_add_pct'), disabled: !body || column < 1, action: put('=' + left + '*(1+20%)') },
                { icon: 'bi-tag', label: t('table_fx_discount'), disabled: !body || column < 1, action: put('=' + left + '*(1-10%)') },
                { icon: 'bi-pie-chart', label: t('table_fx_share'), disabled: !body || column < 1, action: put('=' + calcName('ROUND') + '(' + left + '/' + calcName('SUM') + '(' + sheetLetter(column - 1) + '$2:' + sheetLetter(column - 1) + '$' + last + ')*100; 1)') },
                { icon: 'bi-signpost-split', label: t('table_fx_if'), disabled: !body || column < 1, action: put('=' + calcName('IF') + '(' + left + '>1000; ' + left + '*5%; 0)') }
            ];
        }

        // A last row that adds up every column holding figures; the first
        // column names it when it holds words.
        function addTotalRow() {
            change();

            if (model.rows.length >= MAX_ROWS) {
                return;
            }

            var last = model.rows.length + 1;
            var figure = /^[-+]?[\d.,\s]*\d[\d.,\s]*%?$/;
            var row = model.head.map(function (head, column) {
                var numbers = model.rows.some(function (cells) {
                    var value = String(cells[column] || '').replace(/[₺$€£]|\bTL\b/g, '').trim();

                    return isFormula(value) || figure.test(value);
                });

                return numbers ? '=' + calcName('SUM') + '(' + sheetLetter(column) + '2:' + sheetLetter(column) + last + ')' : '';
            });

            if (row[0] === '') {
                row[0] = '**' + t('table_total') + '**';
            }

            model.rows.push(row);
            draw();
            select(model.rows.length - 1, Math.max(0, row.findIndex(isFormula)));
        }

        // The formula of the cell copied to the cells under it, its row
        // numbers moving with it ($2 stays where it is).
        function shiftRows(formula, delta) {
            return formula.replace(/(^|[^A-Za-z0-9_@$])(\$?)([A-Za-z]{1,2})(\$?)([0-9]{1,4})(?![A-Za-z0-9_(])/g, function (all, lead, columnMark, letters, rowMark, digits) {
                return lead + columnMark + letters + rowMark + (rowMark ? digits : String(Math.max(1, +digits + delta)));
            });
        }

        function fillDown() {
            change();

            var row = current.row;
            var column = current.column;
            var source = (row >= 0 && model.rows[row]) ? String(model.rows[row][column] || '') : '';

            if (!isFormula(source)) {
                return;
            }

            for (var below = row + 1; below < model.rows.length; below++) {
                model.rows[below][column] = shiftRows(source, below - row);
            }

            draw();
            select(row, column);
        }

        // The right-click menu of a cell.
        function cellMenuItems(row, column) {
            return [
                { icon: 'bi-arrow-bar-up', label: t('row_above'), action: function () { addRow(Math.max(0, row)); }, disabled: row < 0 },
                { icon: 'bi-arrow-bar-down', label: t('row_below'), action: function () { addRow(row + 1); } },
                { icon: 'bi-arrow-bar-left', label: t('col_left'), action: function () { addColumn(column); } },
                { icon: 'bi-arrow-bar-right', label: t('col_right'), action: function () { addColumn(column + 1); } },
                '-',
                { icon: 'bi-text-left', label: t('align_left'), action: function () { setAlign(column, 'left'); } },
                { icon: 'bi-text-center', label: t('align_center'), action: function () { setAlign(column, 'center'); } },
                { icon: 'bi-text-right', label: t('align_right'), action: function () { setAlign(column, 'right'); } },
                '-',
                { icon: 'bi-trash', label: t('delete_row'), danger: true, disabled: row < 0 || model.rows.length <= 1, action: function () { removeRow(row); } },
                { icon: 'bi-trash', label: t('delete_column'), danger: true, disabled: model.head.length <= 1, action: function () { removeColumn(column); } }
            ];
        }

        // ── A letter's or a number's menu, as the Excel editor draws it ──

        function closeHeadMenu(refocus) {
            if (!headMenuNode) {
                return;
            }

            headMenuNode.remove();
            headMenuNode = null;
            document.removeEventListener('pointerdown', outsideHeadMenu, true);

            if (refocus) {
                select(current.row, current.column);
            }
        }

        function outsideHeadMenu(event) {
            if (headMenuNode && !headMenuNode.contains(event.target)) {
                closeHeadMenu(false);
            }
        }

        // `items`: {icon, label, run} (run null: shut), {checked, label,
        // run} for a row with a check, '-' for a line between groups.
        function headMenu(anchor, items, label) {
            closeHeadMenu(false);
            closeMenu();

            var node = el('div', 'menu show office-head-menu');
            var buttons = [];

            node.setAttribute('role', 'menu');
            node.setAttribute('aria-label', label);

            items.forEach(function (item) {
                if (item === '-') {
                    var line = el('hr', 'menu-divider');

                    line.setAttribute('role', 'separator');
                    node.appendChild(line);
                    return;
                }

                var entry = el('button', 'menu-item pg-link-body-emphasis');

                entry.type = 'button';
                entry.tabIndex = -1;
                entry.setAttribute('role', item.checked === undefined ? 'menuitem' : 'menuitemradio');

                if (item.checked !== undefined) {
                    var check = el('span', 'bi bi-check-lg office-menu-check');

                    check.setAttribute('aria-hidden', 'true');
                    entry.setAttribute('aria-checked', item.checked ? 'true' : 'false');
                    entry.appendChild(check);
                } else if (item.icon) {
                    entry.appendChild(icon(item.icon));
                }

                entry.appendChild(el('span', '', item.label));

                if (!item.run) {
                    entry.disabled = true;
                    entry.setAttribute('aria-disabled', 'true');
                } else {
                    entry.addEventListener('click', function () {
                        closeHeadMenu(false);
                        item.run();
                    });
                    buttons.push(entry);
                }

                node.appendChild(entry);
            });

            node.addEventListener('keydown', function (event) {
                event.stopPropagation();

                var at = buttons.indexOf(document.activeElement);

                if (event.key === 'Escape' || event.key === 'Tab') {
                    event.preventDefault();
                    closeHeadMenu(true);
                } else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && buttons.length) {
                    event.preventDefault();
                    buttons[(at + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length].focus();
                }
            });

            var place = anchor.getBoundingClientRect();
            var box = book.getBoundingClientRect();

            node.style.left = Math.max(0, place.left - box.left) + 'px';
            node.style.top = (place.bottom - box.top) + 'px';
            book.appendChild(node);

            // Near the right edge (a narrow screen) it stays in the window.
            if (node.offsetLeft + node.offsetWidth > book.clientWidth) {
                node.style.left = Math.max(0, book.clientWidth - node.offsetWidth) + 'px';
            }

            headMenuNode = node;
            document.addEventListener('pointerdown', outsideHeadMenu, true);

            // The menu takes the focus, so Escape closes it and not the
            // window; the arrows go to its rows.
            node.tabIndex = -1;
            node.focus();
        }

        function columnMenu(anchor, column) {
            var full = model.head.length >= MAX_COLUMNS;
            var align = function (side) {
                return { checked: model.align[column] === side, label: t('align_' + side), run: function () { setAlign(column, model.align[column] === side ? '' : side); } };
            };

            select(current.row, column);
            headMenu(anchor, [
                { icon: 'bi-plus-lg', label: t('col_left'), run: full ? null : function () { addColumn(column); } },
                { icon: 'bi-plus-lg', label: t('col_right'), run: full ? null : function () { addColumn(column + 1); } },
                { icon: 'bi-arrow-left', label: t('move_left'), run: column < 1 ? null : function () { move('column', column, -1); } },
                { icon: 'bi-arrow-right', label: t('move_right'), run: column >= model.head.length - 1 ? null : function () { move('column', column, 1); } },
                '-',
                align('left'),
                align('center'),
                align('right'),
                '-',
                { icon: 'bi-trash', label: t('table_delete_column_named', sheetLetter(column)), run: model.head.length <= 1 ? null : function () { removeColumn(column); } }
            ], t('table_column_menu', sheetLetter(column)));
        }

        function rowMenu(anchor, row) {
            var full = model.rows.length >= MAX_ROWS;

            select(row, current.column);
            headMenu(anchor, [
                { icon: 'bi-plus-lg', label: t('row_above'), run: (full || row < 0) ? null : function () { addRow(row); } },
                { icon: 'bi-plus-lg', label: t('row_below'), run: full ? null : function () { addRow(row + 1); } },
                { icon: 'bi-arrow-up', label: t('move_up'), run: row < 1 ? null : function () { move('row', row, -1); } },
                { icon: 'bi-arrow-down', label: t('move_down'), run: (row < 0 || row >= model.rows.length - 1) ? null : function () { move('row', row, 1); } },
                '-',
                { icon: 'bi-trash', label: t('table_delete_row_named', row + 2), run: (row < 0 || model.rows.length <= 1) ? null : function () { removeRow(row); } }
            ], (row < 0) ? t('table_head_row') : t('table_row_menu', row + 2));
        }

        // ── Drawing ──

        function headButton(text, axis, at, label) {
            var mark = el('button', 'office-head', text);

            mark.type = 'button';
            mark.tabIndex = -1;
            mark.setAttribute('aria-haspopup', 'menu');
            mark.setAttribute('aria-label', label);
            mark.addEventListener('mousedown', function (event) { event.preventDefault(); });
            mark.addEventListener('click', function () {
                if (axis === 'column') {
                    columnMenu(mark, at);
                } else {
                    rowMenu(mark, at);
                }
            });

            return mark;
        }

        function makeCell(tag, markupValue, row, column) {
            var cell = el(tag);
            var side = model.align[column];
            var surface = cellSurface(markupValue);

            surface.contentEditable = 'false';
            cell.tabIndex = -1;
            cell.setAttribute('data-row', row);
            cell.setAttribute('data-column', column);

            if (side) {
                cell.style.textAlign = side;
            }

            cell.appendChild(surface);

            return cell;
        }

        function numberCell(tag, row) {
            var holder = el(tag);

            holder.appendChild(headButton(String(row + 2), 'row', row, (row < 0) ? t('table_head_row') : t('table_row_menu', row + 2)));

            return holder;
        }

        // The header row stays under the letters while the grid scrolls.
        function holdHead() {
            var letters = table.querySelector('thead tr');

            if (letters && letters.offsetHeight) {
                table.style.setProperty('--ws-sheet-head-top', letters.offsetHeight + 'px');
            }
        }

        function draw() {
            closeHeadMenu(false);
            editing = null;
            table.innerHTML = '';
            statusLine.textContent = t('table_status', MAX_COLUMNS, MAX_ROWS);

            var thead = el('thead');
            var letters = el('tr');
            var headRow = el('tr');

            letters.appendChild(el('th', 'office-corner'));

            model.head.forEach(function (value, column) {
                var letter = el('th');

                letter.appendChild(headButton(sheetLetter(column), 'column', column, t('table_column_menu', sheetLetter(column))));
                letters.appendChild(letter);
            });

            headRow.appendChild(numberCell('th', -1));

            model.head.forEach(function (value, column) {
                headRow.appendChild(makeCell('th', value, -1, column));
            });

            thead.appendChild(letters);
            thead.appendChild(headRow);
            table.appendChild(thead);

            var tbody = el('tbody');

            model.rows.forEach(function (row, rowIndex) {
                var tr = el('tr');

                tr.appendChild(numberCell('th', rowIndex));

                row.forEach(function (value, column) {
                    tr.appendChild(makeCell('td', value, rowIndex, column));
                });

                tbody.appendChild(tr);
            });

            table.appendChild(tbody);
            holdHead();
            drawTools();
            recalc();

            if (win.head) {
                win.head.setMeta(tableMeta(model.head.length, model.rows.length + 1));
            }

            remember();
            win.changed();
        }

        function barButton(className, label, iconName, title, action) {
            var node = button(className, label, iconName, title);

            node.addEventListener('mousedown', function (event) { event.preventDefault(); });
            node.addEventListener('click', action);
            tools.appendChild(node);

            return node;
        }

        // The bar: rows, columns, the chosen column's alignment, the ready
        // formulas, a total row, the formula copied down.
        function drawTools() {
            tools.innerHTML = '';

            barButton('pg-button pg-button-quiet pg-button-sm', t('add_row'), 'bi-plus-lg', '', function () {
                addRow(current.row + 1 > 0 ? current.row + 1 : model.rows.length);
            }).disabled = model.rows.length >= MAX_ROWS;

            barButton('pg-button pg-button-quiet pg-button-sm', t('add_column'), 'bi-plus-lg', '', function () {
                addColumn(current.column + 1);
            }).disabled = model.head.length >= MAX_COLUMNS;

            var seg = el('span', 'pg-seg');

            seg.setAttribute('role', 'group');
            seg.setAttribute('aria-label', t('table_alignment'));

            [['left', 'bi-text-left'], ['center', 'bi-text-center'], ['right', 'bi-text-right']].forEach(function (entry) {
                var on = model.align[current.column] === entry[0];
                var item = button('pg-seg-item' + (on ? ' is-active' : ''), '', entry[1], t('align_' + entry[0]));

                item.setAttribute('aria-pressed', on ? 'true' : 'false');
                item.addEventListener('mousedown', function (event) { event.preventDefault(); });
                item.addEventListener('click', function () { setAlign(current.column, on ? '' : entry[0]); });
                seg.appendChild(item);
            });

            tools.appendChild(seg);

            // Formulas ready to use for the chosen cell.
            var formulas = barButton('pg-button pg-button-quiet pg-button-sm office-functions', '', '', '', function () {
                var box = formulas.getBoundingClientRect();

                closeHeadMenu(false);
                menu(box.left, box.bottom + 4, patternItems(), win.node);
            });

            formulas.setAttribute('aria-haspopup', 'menu');
            formulas.appendChild(el('span', 'office-fx-mark', 'ƒx')).setAttribute('aria-hidden', 'true');
            formulas.appendChild(el('span', 'pg-btn-label', t('calc_functions')));

            barButton('pg-icon-button pg-icon-button-sm', '', 'bi-calculator', t('table_total_row'), addTotalRow).disabled = model.rows.length >= MAX_ROWS;

            var chosen = cellAt(current.row, current.column);

            barButton('pg-icon-button pg-icon-button-sm', '', 'bi-arrow-down-square', t('table_fill_down'), fillDown).disabled = current.row < 0
                || current.row >= model.rows.length - 1 || !chosen || !isFormula(cellValue(chosen));
        }

        draw();

        // The table as it is written into the text.
        function tableOut() {
            read();

            var escape = function (value) { return String(value).replace(/\|/g, '\\|'); };
            var rule = model.align.map(function (side) {
                return (side === 'center') ? ':---:' : ((side === 'right') ? '---:' : ((side === 'left') ? ':---' : '---'));
            });
            var linesOut = ['| ' + model.head.map(escape).join(' | ') + ' |', '| ' + rule.join(' | ') + ' |'];

            model.rows.forEach(function (row) {
                linesOut.push('| ' + row.map(function (value) { return escape(value) || ' '; }).join(' | ') + ' |');
            });

            return linesOut.join('\n');
        }

        win.onMain(function () {
            stopEdit(true);

            var result = tableOut();

            win.finish(function () { done(result); });
        });
        win.guard(function () { return (win.head ? titling.value() : '') + '\u0000' + tableOut(); }, !!options.fresh);

        // The dialog opens on the first cell of the header row, framed.
        current.row = -1;
        current.column = 0;
        cellAt(-1, 0).autofocus = true;
        pgUI.dialog.on(win.node, 'shown', function () {
            holdHead();
            select(-1, 0);
        });
        win.show();
    }

    // ── The checklist window ──

    // The checklist's items as its markup, an item a line. An item of
    // spaces only (a space typed in an empty row, kept as &nbsp;) is left
    // out like an empty one: written, it would be a box with no words, or
    // as the last line of a message, trimmed to "- [ ]" as plain text.
    function checklistMarkup(items) {
        return items.filter(function (item) {
            return String(item.text || '').trim() !== '';
        }).map(function (item) {
            return '- [' + (item.checked ? 'x' : ' ') + '] ' + String(item.text).trim();
        }).join('\n');
    }

    function openChecklist(markup, done, options) {
        var items = [];
        var titling = titled(markup, done);

        markup = titling.markup;
        done = titling.done;

        if (markup) {
            markup.split('\n').forEach(function (line) {
                var match = CHECK.exec(line);

                if (match) {
                    items.push({ checked: match[1] !== ' ', text: match[2] });
                }
            });
        }

        if (!items.length) {
            items = [{ checked: false, text: '' }, { checked: false, text: '' }];
        }

        // Head: the checklist's tile, its name as text, the item count.
        var win = modal(t('designer_checklist'), 'dialog-lg', {
            kind: { icon: 'bi-ui-checks', tone: 'blue', label: t('tool_checklist') },
            name: t('tool_checklist'),
            meta: checklistMeta(items.length),
            main: windowMain(!markup, (options || {}).insertLabel)
        });

        titling.attach(win);
        var list = el('div', 'ws-check-edit');

        win.body.appendChild(list);

        var add = button('pg-button pg-button-ghost pg-button-sm mt-1', t('add_item'), 'bi-plus-lg');
        win.body.appendChild(add);
        win.body.appendChild(el('div', 'form-text', t('checklist_hint')));

        function rows() {
            return Array.prototype.slice.call(list.querySelectorAll('.ws-check-edit-row'));
        }

        function focusRow(row) {
            var text = row && row.querySelector('.ws-cell-edit');

            if (text) {
                text.focus();

                var range = document.createRange();
                range.selectNodeContents(text);
                range.collapse(false);
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
            }
        }

        function makeRow(item) {
            var row = el('div', 'ws-check-edit-row');
            var box = el('input', 'check');

            box.type = 'checkbox';
            box.checked = !!item.checked;
            box.setAttribute('aria-label', t('item_done'));
            row.appendChild(box);

            var text = cellSurface(item.text);
            text.setAttribute('data-placeholder', t('item_placeholder'));
            // The placeholder is drawn by CSS only: the box is named too.
            text.setAttribute('role', 'textbox');
            text.setAttribute('aria-label', t('item_placeholder'));
            text.classList.toggle('is-empty', !item.text);
            text.addEventListener('input', function () {
                text.classList.toggle('is-empty', (text.textContent || '').trim() === '');
            });
            row.appendChild(text);

            var up = button('pg-icon-button pg-icon-button-sm', '', 'bi-arrow-up', t('move_up'));
            up.addEventListener('click', function () {
                if (row.previousElementSibling) {
                    list.insertBefore(row, row.previousElementSibling);
                }
            });
            row.appendChild(up);

            var down = button('pg-icon-button pg-icon-button-sm', '', 'bi-arrow-down', t('move_down'));
            down.addEventListener('click', function () {
                if (row.nextElementSibling) {
                    list.insertBefore(row.nextElementSibling, row);
                }
            });
            row.appendChild(down);

            var remove = button('pg-icon-button pg-icon-button-sm ws-tool-danger', '', 'bi-x-lg', t('remove'));
            remove.addEventListener('click', function () {
                if (rows().length > 1) {
                    var previous = row.previousElementSibling || row.nextElementSibling;
                    row.remove();
                    focusRow(previous);
                } else {
                    text.innerHTML = '';
                    text.classList.add('is-empty');
                }
            });
            row.appendChild(remove);

            text.addEventListener('keydown', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                if (event.key === 'Enter') {
                    event.preventDefault();

                    // An empty item waiting below is used before a new one.
                    var waiting = row.nextElementSibling;

                    if (waiting && ((waiting.querySelector('.ws-cell-edit').textContent || '').trim() === '')) {
                        focusRow(waiting);
                        return;
                    }

                    var next = makeRow({ checked: false, text: '' });
                    list.insertBefore(next, row.nextSibling);
                    focusRow(next);
                } else if (event.key === 'Backspace' && (text.textContent || '') === '' && rows().length > 1) {
                    event.preventDefault();

                    var previous = row.previousElementSibling || row.nextElementSibling;
                    row.remove();
                    focusRow(previous);
                } else if (event.key === 'ArrowUp' && row.previousElementSibling) {
                    event.preventDefault();
                    focusRow(row.previousElementSibling);
                } else if (event.key === 'ArrowDown' && row.nextElementSibling) {
                    event.preventDefault();
                    focusRow(row.nextElementSibling);
                }
            });

            return row;
        }

        items.forEach(function (item) { list.appendChild(makeRow(item)); });

        add.addEventListener('click', function () {
            var row = makeRow({ checked: false, text: '' });
            list.appendChild(row);
            focusRow(row);
        });

        win.onMain(function () {
            var result = checklistMarkup(rows().map(function (row) {
                return { checked: row.querySelector('input').checked, text: serialize(row.querySelector('.ws-cell-edit'), true) };
            }));

            win.finish(function () { done(result); });
        });
        // An empty item added, an item moved or ticked counts as a change
        // too, though the text written skips an empty one.
        win.guard(function () {
            return rows().map(function (row) {
                return (row.querySelector('input').checked ? 'x' : ' ') + serialize(row.querySelector('.ws-cell-edit'), true);
            }).join('\n');
        });

        if (win.head) {
            win.watch(function () { win.head.setMeta(checklistMeta(rows().length)); });
        }

        pgUI.dialog.on(win.node, 'shown', function () { focusRow(rows()[0]); });
        win.show();
    }

    // ── The code window ──

    var LANGUAGES = ['php', 'js', 'ts', 'html', 'css', 'sql', 'json', 'bash', 'python', 'xml', 'yaml', 'text'];

    function openCode(markup, done, options) {
        var language = '';
        var code = '';
        var titling = titled(markup, done);

        markup = titling.markup;
        done = titling.done;

        if (markup) {
            var lines = markup.split('\n');
            language = fenceOpen(lines[0]) || '';
            code = lines.slice(1, (lines.length > 1 && fenceClose(lines[lines.length - 1], lines[0])) ? -1 : undefined).join('\n');
        }

        // Head: the code block's tile and its name as text.
        var win = modal(t('designer_code'), 'dialog-lg', {
            kind: { icon: 'bi-code-slash', tone: 'gray', label: t('tool_codeblock') },
            name: t('tool_codeblock'),
            main: windowMain(!markup, (options || {}).insertLabel)
        });

        titling.attach(win);
        var row = el('div', 'd-flex align-items-center gap-3 mb-3');
        var label = el('label', 'pg-field-label mb-0', t('code_language'));
        var input = el('input', tipFieldClass(touchScreen()) + ' ws-code-language');
        var listId = 'ws-code-languages-' + Date.now();
        var list = el('datalist');

        input.id = listId + '-input';
        label.htmlFor = input.id;
        input.maxLength = 20;
        input.value = language;
        input.placeholder = t('code_language_placeholder');
        input.setAttribute('list', listId);
        list.id = listId;

        LANGUAGES.forEach(function (name) {
            var option = el('option');
            option.value = name;
            list.appendChild(option);
        });

        row.appendChild(label);
        row.appendChild(input);
        row.appendChild(list);
        win.body.appendChild(row);

        var area = el('textarea', 'pg-input ws-code-edit');
        area.rows = 14;
        area.spellcheck = false;
        area.value = code;
        area.placeholder = t('code_placeholder');
        area.setAttribute('aria-label', t('designer_code'));
        win.body.appendChild(area);

        // Tab indents rather than leaving the box.
        area.addEventListener('keydown', function (event) {
            if (event.key === 'Tab' && !event.shiftKey) {
                event.preventDefault();

                var start = area.selectionStart;
                area.value = area.value.slice(0, start) + '    ' + area.value.slice(area.selectionEnd);
                area.selectionStart = area.selectionEnd = start + 4;
            }
        });

        win.onMain(function () {
            var body = area.value.replace(/\r\n?/g, '\n').replace(/\s+$/, '');
            var name = input.value.trim().replace(/[^A-Za-z0-9_+#.-]/g, '').slice(0, 20);

            // A line of three backticks inside would end the block early.
            win.finish(function () {
                done((body.trim() === '') ? '' : '```' + name + '\n' + body.replace(/^(\s*)```/gm, '$1​```') + '\n```');
            });
        });
        win.guard(function () { return input.value + '\n' + area.value; });

        pgUI.dialog.on(win.node, 'shown', function () { area.focus(); });
        win.show();
    }

    // ── The calculation window: a ```hesap block ──

    // A function's name as the site writes it (TOPLA or SUM).
    function calcName(canonical) {
        var found = (CALC.functions || []).filter(function (entry) { return entry.canonical === canonical; })[0];

        return found ? found.name : canonical;
    }

    // Where "Name = expression" splits: the first = outside brackets that is
    // not part of a comparison (as ws_calc_assignment_at() reads it).
    function calcAssignmentAt(line) {
        var depth = 0;

        for (var i = 0; i < line.length; i++) {
            if (line.charAt(i) === '(') {
                depth++;
            } else if (line.charAt(i) === ')' && depth > 0) {
                depth--;
            }

            if (line.charAt(i) !== '=' || depth > 0) {
                continue;
            }

            if (i > 0 && '<>!='.indexOf(line.charAt(i - 1)) !== -1) {
                continue;
            }

            if (line.charAt(i + 1) === '=') {
                i++;
                continue;
            }

            return i;
        }

        return -1;
    }

    // The names a block gives, for the window to offer.
    function calcNames(text) {
        var names = [];

        String(text || '').split('\n').forEach(function (line) {
            line = line.trim();

            if (line === '' || line.charAt(0) === '#' || line.indexOf('//') === 0) {
                return;
            }

            if (line.charAt(0) === '_') {
                line = line.slice(1).trim();
            }

            var at = calcAssignmentAt(line);

            if (at === -1) {
                var heading = /^([^:=()<>]*[^\s:=()<>][^:=()<>]*?)\s*:\s*[^\s:]*\s*$/.exec(line);

                if (heading) {
                    names.push(heading[1].trim());
                }

                return;
            }

            var label = line.slice(0, at).trim();

            if (label !== '') {
                names.push(label);
            }
        });

        return names;
    }

    // The most decimals a calculation shows (ws_calc_block_options()).
    var CALC_MAX_DECIMALS = 6;

    // The settings after the language: decimals and unit, in either language.
    // Decimals as the server reads them (ws_calc_block_options()): any
    // figure, at most 6.
    function calcOptions(info) {
        var options = { decimals: '', unit: '' };

        String(info || '').replace(/\s*([=:])\s*/g, '$1').split(/[\s;,]+/).forEach(function (pair) {
            var match = /^([^=:]+)[=:](.+)$/.exec(pair);

            if (!match) {
                return;
            }

            var key = match[1].toLowerCase().replace(/ı/g, 'i');

            if (['ondalik', 'decimals', 'decimal', 'places'].indexOf(key) !== -1 && /^[0-9]+$/.test(match[2])) {
                options.decimals = String(Math.min(CALC_MAX_DECIMALS, parseInt(match[2], 10)));
            } else if (['birim', 'unit'].indexOf(key) !== -1) {
                options.unit = match[2].slice(0, 8);
            }
        });

        return options;
    }

    // The Decimals list: automatic, then 0 to the most.
    function calcDecimalChoices(autoLabel) {
        var choices = [['', autoLabel]];

        for (var places = 0; places <= CALC_MAX_DECIMALS; places++) {
            choices.push([String(places), String(places)]);
        }

        return choices;
    }

    function calcInfo(options) {
        var keys = CALC.keys || { decimals: 'decimals', unit: 'unit' };
        var parts = [];

        if (options.decimals !== '') {
            parts.push(keys.decimals + '=' + options.decimals);
        }

        var unit = String(options.unit || '').replace(/[\s=;,`<>"'&]/g, '').slice(0, 8);

        if (unit !== '') {
            parts.push(keys.unit + '=' + unit);
        }

        return parts.join(' ');
    }

    // The calculation head's meta: its written lines.
    function calcMeta(text) {
        var count = String(text || '').split('\n').filter(function (line) { return line.trim() !== ''; }).length;

        return t(count === 1 ? 'calc_lines_one' : 'calc_lines', count);
    }

    function openCalc(markup, done, options) {
        options = options || {};

        var code = '';
        var info = '';
        var titling = titled(markup, done);

        markup = titling.markup;
        done = titling.done;

        if (markup) {
            var lines = markup.split('\n');
            info = fenceInfo(lines[0]);
            code = lines.slice(1, (lines.length > 1 && fenceClose(lines[lines.length - 1], lines[0])) ? -1 : undefined).join('\n');
        }

        var settings = calcOptions(info);
        var untitled = t('calc_untitled');
        // Steps the writing area's own history holds back and ahead, for
        // the head's Undo and Redo (the browser keeps the steps).
        var steps = { back: 0, ahead: 0 };
        // Head: the calculation's tile, its title as the name (renamed in
        // place, "Untitled calculation" while it has none), the line count,
        // Undo and Redo of the writing area.
        var win = modal(t('designer_calc'), 'dialog-lg', {
            kind: { icon: 'bi-calculator', tone: 'violet', label: t('tool_calc') },
            name: titling.title,
            nameMax: 160,
            placeholder: untitled,
            rename: function (name) {
                titling.set(name === untitled ? '' : name);
                win.changed();
            },
            meta: calcMeta(code || options.sample || ''),
            undo: {
                onUndo: function () { walk('undo'); },
                onRedo: function () { walk('redo'); },
                canUndo: false,
                canRedo: false
            },
            main: windowMain(!markup, options.insertLabel)
        });

        if (win.head) {
            win.node.classList.add('ws-calc-window');
        } else {
            titling.attach(win);
        }

        var tools = el('div', 'ws-calc-tools');
        var area = el('textarea', 'pg-input ws-code-edit ws-calc-edit');
        var namesRow = el('div', 'ws-calc-names');
        var shown = el('div', 'ws-calc-preview');
        var outside = [];
        var serial = 0;

        area.rows = 10;
        area.spellcheck = false;
        // The dialog opens on the area: its first control is now the head's
        // name, and a key typed before 'shown' would start a rename.
        area.autofocus = true;
        area.value = code || (options.sample || '');
        area.placeholder = t('calc_placeholder');
        area.setAttribute('aria-label', t('designer_calc'));

        // Text put in where the caret is, through the browser's own editing
        // so that Ctrl+Z in the box takes it back.
        function put(text, selectFrom, selectTo) {
            area.focus();

            var start = area.selectionStart;

            if (!command('insertText', text)) {
                area.setRangeText(text, area.selectionStart, area.selectionEnd, 'end');
                area.dispatchEvent(new Event('input'));
            }

            if (selectFrom !== undefined) {
                area.selectionStart = start + selectFrom;
                area.selectionEnd = start + ((selectTo === undefined) ? selectFrom : selectTo);
            }
        }

        // The whole lines the caret or the selection is on.
        function selectLines() {
            var value = area.value;
            var from = value.lastIndexOf('\n', area.selectionStart - 1) + 1;
            var to = value.indexOf('\n', Math.max(area.selectionStart, area.selectionEnd - ((area.selectionEnd > area.selectionStart) ? 1 : 0)));

            if (to === -1) {
                to = value.length;
            }

            area.focus();
            area.selectionStart = from;
            area.selectionEnd = to;

            return value.slice(from, to);
        }

        // The head's Undo and Redo walk the area's history, the one Ctrl+Z
        // walks. Typing a word may be one step for the browser and several
        // inputs here: a walk that changes nothing finds the end.
        function walk(which) {
            var before = area.value;

            area.focus();
            command(which);

            if (area.value === before) {
                steps[(which === 'undo') ? 'back' : 'ahead'] = 0;
                drawSteps();
            }
        }

        function drawSteps() {
            if (win.head) {
                win.head.setUndo(steps.back > 0, steps.ahead > 0);
            }
        }

        area.addEventListener('input', function (event) {
            if (event.inputType === 'historyUndo') {
                steps.back = Math.max(0, steps.back - 1);
                steps.ahead++;
            } else if (event.inputType === 'historyRedo') {
                steps.ahead = Math.max(0, steps.ahead - 1);
                steps.back++;
            } else {
                steps.back++;
                steps.ahead = 0;
            }

            drawSteps();
        });

        function tool(iconName, label, title, action, extra) {
            var node = button((label ? 'pg-button pg-button-ghost pg-button-sm' : 'pg-icon-button pg-icon-button-sm') + (extra ? ' ' + extra : ''), label, iconName, title);

            node.addEventListener('mousedown', function (event) { event.preventDefault(); });
            node.addEventListener('click', function (event) { action(node, event); });
            tools.appendChild(node);

            return node;
        }

        function gap() {
            tools.appendChild(el('span', 'ws-table-tools-gap'));
        }

        function below(node) {
            var box = node.getBoundingClientRect();

            return { x: box.left, y: box.bottom + 4 };
        }

        // Templates: an empty box takes one whole, a written one gets it
        // after what is there.
        tool('bi-journal-text', t('calc_template'), '', function (node) {
            var at = below(node);

            menu(at.x, at.y, (CALC.templates || []).map(function (template) {
                return {
                    label: template.label,
                    action: function () {
                        if (area.value.trim() === '') {
                            area.focus();
                            area.select();
                            put(template.body);
                        } else {
                            area.selectionStart = area.selectionEnd = area.value.length;
                            put((/\n$/.test(area.value) ? '\n' : '\n\n') + template.body);
                        }
                    }
                };
            }), win.node);
        });

        tool('bi-plus-slash-minus', t('calc_functions'), '', function (node) {
            var at = below(node);

            menu(at.x, at.y, (CALC.functions || []).map(function (entry) {
                return {
                    label: entry.name + ' — ' + entry.help,
                    action: function () {
                        var selected = area.value.slice(area.selectionStart, area.selectionEnd);

                        put(entry.name + '(' + selected + ')', entry.name.length + 1 + selected.length);
                    }
                };
            }), win.node);
        });

        gap();

        [['+', ' + ', t('calc_add')], ['−', ' - ', t('calc_subtract')], ['×', ' * ', t('calc_multiply')], ['÷', ' / ', t('calc_divide')], ['%', '%', t('calc_percent')]].forEach(function (entry) {
            tool('', entry[0], entry[2], function () { put(entry[1]); }, 'ws-calc-op');
        });

        tool('', '( )', t('calc_brackets'), function () {
            var selected = area.value.slice(area.selectionStart, area.selectionEnd);

            put('(' + selected + ')', 1 + selected.length);
        }, 'ws-calc-op');

        gap();

        // A group around the selected lines, or a heading above the caret's
        // line; its name is selected to be typed over.
        // Group, Hide, Blank line and Remark are icon buttons: the name is
        // their label and tooltip, the help the tooltip's second line.
        function iconTool(iconName, name, help, action) {
            var node = tool(iconName, '', name, action);

            node.title = name + '\n' + help;

            return node;
        }

        iconTool('bi-collection', t('calc_group'), t('calc_group_help'), function (node) {
            var at = below(node);

            menu(at.x, at.y, (CALC.groups || [{ name: '', label: t('calc_group') }]).map(function (entry, index) {
                return {
                    label: entry.label,
                    action: function () {
                        var name = t('calc_group_name');
                        var heading = name + ':' + ((index > 0 && entry.name) ? ' ' + entry.name : '');
                        var text = selectLines();
                        var after = area.value.slice(area.selectionEnd);
                        var close = (text.trim() !== '' && after !== '' && !/^\n\s*(\n|$)/.test(after)) ? '\n' : '';

                        put(heading + '\n' + text + close, 0, name.length);
                    }
                };
            }), win.node);
        });

        iconTool('bi-eye-slash', t('calc_hide'), t('calc_hide_help'), function () {
            var text = selectLines();
            var all = text.split('\n').filter(function (line) { return line.trim() !== ''; });
            var hidden = all.length && all.every(function (line) { return /^\s*_/.test(line); });

            put(text.split('\n').map(function (line) {
                if (line.trim() === '' || /^\s*(#|\/\/)/.test(line)) {
                    return line;
                }

                return hidden ? line.replace(/^(\s*)_\s*/, '$1') : line.replace(/^(\s*)/, '$1_');
            }).join('\n'));
        });

        iconTool('bi-arrows-vertical', t('calc_gap'), t('calc_gap_help'), function () {
            selectLines();
            area.selectionStart = area.selectionEnd;
            put('\n');
        });

        iconTool('bi-chat-left-text', t('calc_remark'), t('calc_remark_help'), function () {
            var text = selectLines();

            if (text.trim() === '') {
                put('# ');
            } else {
                area.selectionStart = area.selectionEnd;
                put('\n# ');
            }
        });

        // How the values are shown.
        var settingsRow = el('div', 'ws-calc-settings');
        var decimals = el('select', tipFieldClass(touchScreen()));
        var unit = el('input', tipFieldClass(touchScreen()));
        var decimalsId = 'ws-calc-decimals-' + Date.now();

        calcDecimalChoices(t('calc_decimals_auto')).forEach(function (entry) {
            var option = el('option', '', entry[1]);
            option.value = entry[0];
            decimals.appendChild(option);
        });

        decimals.id = decimalsId;
        decimals.value = settings.decimals;
        unit.id = decimalsId + '-unit';
        unit.maxLength = 8;
        unit.value = settings.unit;
        unit.placeholder = t('calc_unit_placeholder');

        var decimalsLabel = el('label', 'pg-field-label mb-0', t('calc_decimals'));
        var unitLabel = el('label', 'pg-field-label mb-0', t('calc_unit'));

        decimalsLabel.htmlFor = decimals.id;
        unitLabel.htmlFor = unit.id;
        settingsRow.appendChild(decimalsLabel);
        settingsRow.appendChild(decimals);
        settingsRow.appendChild(unitLabel);
        settingsRow.appendChild(unit);

        win.body.appendChild(tools);
        win.body.appendChild(settingsRow);
        win.body.appendChild(area);
        win.body.appendChild(namesRow);
        win.body.appendChild(shown);
        // How a calculation is written: the status line at the foot.
        win.body.appendChild(el('div', 'office-note office-status ws-calc-hint', t('calc_hint')));

        // The names of this block and of the rest of the text, a click
        // away.
        function drawNames() {
            var seen = {};
            var names = calcNames(area.value).concat(outside).filter(function (name) {
                var key = name.toLowerCase();

                if (seen[key]) {
                    return false;
                }

                seen[key] = true;

                return true;
            });

            namesRow.innerHTML = '';
            namesRow.classList.toggle('d-none', !names.length);

            if (!names.length) {
                return;
            }

            namesRow.appendChild(el('span', 'ws-calc-names-label', t('calc_names')));

            names.slice(0, 40).forEach(function (name) {
                var chip = button('pg-button pg-button-quiet pg-button-sm ws-calc-name', name);

                chip.addEventListener('mousedown', function (event) { event.preventDefault(); });
                chip.addEventListener('click', function () { put(name); });
                namesRow.appendChild(chip);
            });
        }

        function fence() {
            var written = calcInfo({ decimals: decimals.value, unit: unit.value });

            return '```hesap' + (written ? ' ' + written : '');
        }

        // Worked out by the code that works it out in the message itself.
        function preview() {
            var mine = ++serial;
            var body = area.value.replace(/\r\n?/g, '\n');

            drawNames();

            if (!CFG.api_url || body.trim() === '') {
                shown.innerHTML = '';
                return;
            }

            calcAsk({ body: fence() + '\n' + body + '\n```', scope: options.scope ? options.scope() : '' }).then(function (json) {
                if ((mine === serial) && json && (json.status === 'success')) {
                    shown.innerHTML = json.data.html || '';
                    outside = json.data.names || [];
                    drawNames();
                }
            }).catch(function () {});
        }

        var timer = 0;
        var later = function () {
            clearTimeout(timer);
            timer = setTimeout(preview, 300);
        };

        area.addEventListener('input', later);
        decimals.addEventListener('change', later);
        unit.addEventListener('input', later);

        win.onMain(function () {
            var body = area.value.replace(/\r\n?/g, '\n').replace(/\s+$/, '');
            var result = (body.trim() === '') ? '' : fence() + '\n' + body.replace(/^(\s*)```/gm, '$1​```') + '\n```';

            win.finish(function () { done(result); });
        });
        // The title renamed in the head counts as a change too.
        win.guard(function () { return (win.head ? titling.value() : '') + '\u0000' + fence() + '\n' + area.value; });

        if (win.head) {
            win.watch(function () { win.head.setMeta(calcMeta(area.value)); });
        }

        pgUI.dialog.on(win.node, 'shown', function () { area.focus(); });
        win.show();
        preview();
    }

    function open(kind, markup, done, options) {
        if (kind === 'table') {
            openTable(markup, done, options);
        } else if (kind === 'checklist') {
            openChecklist(markup, done, options);
        } else if ((kind === 'calc') || isCalcBlock(markup)) {
            openCalc((kind === 'calc') ? '' : markup, done, options);
        } else {
            openCode(markup, done, options);
        }
    }

    // ── Blocks of code in the conversation: the copy button ────────────

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest ? event.target.closest('[data-ws-copy-code]') : null;

        if (!trigger) {
            return;
        }

        var box = trigger.closest('.ws-code');
        var pre = box ? box.querySelector('pre') : null;
        var text = pre ? pre.textContent.replace(/​/g, '') : '';

        function mark() {
            var sign = trigger.querySelector('.bi');

            trigger.classList.add('copied');

            if (sign) {
                sign.className = 'bi bi-check2';
            }

            window.setTimeout(function () {
                trigger.classList.remove('copied');

                if (sign) {
                    sign.className = 'bi bi-clipboard';
                }
            }, 1400);
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(mark).catch(function () {});
            return;
        }

        var area = el('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.left = '-9999px';
        document.body.appendChild(area);
        area.select();

        try {
            document.execCommand('copy');
            mark();
        } catch (error) {
            // Nothing to copy with; the text can still be selected by hand.
        }

        area.remove();
    });

    // ── A reader's own figures in a calculation ────────────────────────
    //
    // A plain figure of a calculation in a message or a note can be clicked
    // and changed; the blocks and tables of the same text are worked out
    // again with it by the server (ws_calc_live()). Nothing is stored, and
    // the text goes back as written with the block's Reset button.

    function liveUnits(root) {
        return Array.prototype.filter.call(root.querySelectorAll('[data-ws-calc], [data-ws-calc-grid]'), function (node) {
            return !node.closest('.ws-rich');
        });
    }

    function liveRoot(node) {
        return node.closest('.ws-msg-body') || node.parentNode || document.body;
    }

    function liveData(node) {
        try {
            return JSON.parse(node.getAttribute('data-ws-calc') || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function liveRun(root) {
        var units = liveUnits(root);

        if (!units.length || !CFG.api_url) {
            return;
        }

        var payload = units.map(function (node) {
            if (node.hasAttribute('data-ws-calc')) {
                var data = liveData(node);

                return { lines: data.lines || [], info: data.info || '' };
            }

            try {
                return { grid: JSON.parse(node.getAttribute('data-ws-calc-grid') || '[]') };
            } catch (error) {
                return {};
            }
        });

        calcAsk({ live: payload }).then(function (json) {
            if (!json || (json.status !== 'success')) {
                return;
            }

            (json.data.units || []).forEach(function (unit, index) {
                var node = units[index];

                if (!node || !node.parentNode) {
                    return;
                }

                if ((unit.html !== undefined) && node.hasAttribute('data-ws-calc')) {
                    var holder = el('div');
                    holder.innerHTML = unit.html;

                    var fresh = holder.firstElementChild;

                    if (!fresh) {
                        return;
                    }

                    var original = node.getAttribute('data-ws-calc-original') || node.getAttribute('data-ws-calc');
                    var tried = fresh.getAttribute('data-ws-calc') !== original;

                    fresh.setAttribute('data-ws-calc-original', original);
                    fresh.classList.toggle('ws-calc-tried', tried);

                    if (tried) {
                        var reset = button('pg-button pg-button-ghost pg-button-sm ws-calc-reset', t('calc_live_reset'), 'bi-arrow-counterclockwise', t('calc_live_note'));
                        reset.setAttribute('data-ws-calc-reset', '1');
                        fresh.querySelector('.ws-calc-block-head').appendChild(reset);
                    }

                    node.replaceWith(fresh);
                } else if (unit.cells && node.hasAttribute('data-ws-calc-grid')) {
                    unit.cells.forEach(function (cell) {
                        var span = node.querySelector('[data-ws-cell="' + cell.r + ':' + cell.c + '"]');

                        if (!span) {
                            return;
                        }

                        if (!span.hasAttribute('data-ws-shown')) {
                            span.setAttribute('data-ws-shown', span.textContent);
                        }

                        span.textContent = cell.display;
                        span.classList.toggle('ws-calc-error', !!cell.error);
                        span.classList.toggle('ws-calc-tried', cell.display !== span.getAttribute('data-ws-shown'));
                    });
                }
            });
        }).catch(function () {});
    }

    function liveEdit(block, figure) {
        var data = liveData(block);
        var index = +figure.getAttribute('data-ws-calc-input');
        var line = String((data.lines || [])[index] || '');
        var at = line.indexOf('=');
        var head = (at >= 0) ? line.slice(0, at).trim() : '';
        var value = ((at >= 0) ? line.slice(at + 1) : line).trim();
        var shown = figure.textContent;
        var input = el('input', 'pg-input pg-input-sm ws-calc-live-input');
        var finished = false;

        input.type = 'text';
        input.inputMode = 'decimal';
        input.value = value;
        input.setAttribute('aria-label', head || t('calc_live_try'));
        input.title = t('calc_live_note');

        figure.textContent = '';
        figure.appendChild(input);
        input.focus();
        input.select();

        function finish(keep) {
            if (finished) {
                return;
            }

            finished = true;

            var typed = input.value.trim();

            input.remove();
            figure.textContent = shown;

            if (!keep || typed === '' || typed === value || !data.lines) {
                return;
            }

            data.lines[index] = ((head !== '') ? head + ' = ' : '') + typed;

            if (!block.hasAttribute('data-ws-calc-original')) {
                block.setAttribute('data-ws-calc-original', block.getAttribute('data-ws-calc'));
            }

            block.setAttribute('data-ws-calc', JSON.stringify(data));
            liveRun(liveRoot(block));
        }

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                finish(true);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                finish(false);
            }
        });

        input.addEventListener('blur', function () { finish(true); });
        input.addEventListener('click', function (event) { event.stopPropagation(); });
    }

    document.addEventListener('click', function (event) {
        var target = event.target;

        if (!target.closest || !CFG.api_url) {
            return;
        }

        var reset = target.closest('[data-ws-calc-reset]');

        if (reset) {
            var root = liveRoot(reset);

            event.preventDefault();

            liveUnits(root).forEach(function (node) {
                if (node.hasAttribute('data-ws-calc-original')) {
                    node.setAttribute('data-ws-calc', node.getAttribute('data-ws-calc-original'));
                }
            });

            liveRun(root);
            return;
        }

        var figure = target.closest('[data-ws-calc-input]');

        if (!figure || figure.closest('.ws-rich') || figure.querySelector('input')) {
            return;
        }

        var block = figure.closest('[data-ws-calc]');

        if (block) {
            event.preventDefault();
            liveEdit(block, figure);
        }
    });

    window.PGWsEditor = {
        create: function (options) { return new Editor(options); },
        toolbar: toolbar,
        open: open,
        openTable: openTable,
        openChecklist: openChecklist,
        openCode: openCode,
        openCalc: openCalc,
        serialize: serialize,
        fromDrawn: fromDrawn,
        mediaLine: mediaLine,
        hideFloating: function () { hideBar(); hideTip(); }
    };
})();
