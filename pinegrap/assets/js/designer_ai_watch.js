/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - "Watch my screen" in the Assistant tab.
 *
 * The switch, its menu, the picture and the pill are the panel column's own
 * (pg_assistant_watch_switch.js); this file gives them what the Studio has:
 * the text is the canvas's outline and the selected element, never the
 * Studio's panels, and a look the assistant asks for is answered while a
 * request waits and the tab is in sight. Nothing is read while the switch
 * is off.
 *
 * Memory: docs/memory/workspace/assistant-screen-studio.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
(function () {
    'use strict';

    // How often a waiting request is asked whether its assistant wants the
    // screen: the server holds a look for 15 seconds.
    var EVERY = 3000;
    // The words an element shows, by the property that holds them. No
    // field's value, no link, no code.
    var SHOWN = ['text', 'title', 'subtitle', 'label', 'btnText', 'headerText', 'message', 'alt'];
    var WORDS = 160;

    // A property's words without its markup, never parsed as a document.
    function plain(value, told) {
        return (typeof value === 'string') ? told.clean(value.replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' '), WORDS) : '';
    }

    // An attribute as the canvas keeps it: a list of name and value. null for
    // one the element does not have.
    function attribute(node, name) {
        var own = ((node.props || {})._attrs || []).filter(function (a) { return a && a.name === name; })[0];

        return own ? String(own.value || '') : null;
    }

    // An element named for a password, a key or a card tells no words, by
    // the rule the panel's column reads fields with; nor does what is marked
    // data-pg-secret.
    function secret(node, told) {
        return (attribute(node, 'data-pg-secret') !== null) || told.secret({
            type: attribute(node, 'type') || '', id: (node.props || {}).id || '',
            name: [attribute(node, 'name'), attribute(node, 'id')].join(' '),
            getAttribute: function (name) { return attribute(node, name) || ''; }
        });
    }

    function words(node, told, hidden) {
        if (hidden || secret(node, told)) {
            return '(not read)';
        }

        return SHOWN.map(function (key) { return plain((node.props || {})[key], told); }).filter(Boolean).join(' / ');
    }

    function named(node, b, told) {
        var tag = told.clean(b.tag(node), 80);

        return told.clean(b.label(node), 80) + (tag ? ' <' + tag + '>' : '');
    }

    function line(node, b, told, hidden) {
        var said = words(node, told, hidden);

        return '[' + node._id + '] ' + named(node, b, told) + (said ? ': ' + said : '');
    }

    // The selected element of a shared component or a widget, which the
    // page's outline does not hold, and where it is changed. One filled from
    // a record tells no words; its id is not told, as no tool finds it.
    function insideLine(inside, b, told) {
        var node = inside.node;
        var bound = Object.keys((node.props || {})._bindings || {}).length > 0;
        var hidden = inside.within.some(function (one) { return attribute(one, 'data-pg-secret') !== null; });
        var said = words(node, told, hidden);

        return 'Selected: ' + named(node, b, told) + ((said && (!bound || said === '(not read)')) ? ': ' + said : '')
            + ', in the ' + (inside.widget ? 'widget' : 'shared component') + ' "' + told.clean(inside.name, 80) + '". '
            + (inside.widget ? 'You cannot change it: the person edits the widget on the canvas.'
                : 'A request for this page or its selection cannot change it: one for the "Whole design" can.');
    }

    // The canvas as text: the page, its screen size, what is selected and
    // the outline, cut at the server's ceiling. b: StyleDesigner.aiBridge();
    // told: pgAssistantWatch.told.
    function outline(b, told) {
        var tree = b.tree();
        var page = b.page();
        var chosen = b.selected();
        var inside = (!chosen && b.selectedInside) ? b.selectedInside() : null;
        var size = b.size();
        var out = ['Screen: Studio, the page editor'];

        out.push('Page: ' + (told.clean(page ? page.page_name : '', 160) || '(no page open)'));
        if (b.design()) {
            out.push('Design: ' + told.clean(b.design(), 160));
        }
        out.push('Canvas size: ' + (size ? told.clean(size.label, 60) : 'full width'));
        // Its line is taken from the outline, which knows what it stands in.
        out.push(inside ? insideLine(inside, b, told) : 'Selected: nothing');
        var place = out.length - 1;
        out.push('Outline of the canvas:');

        (function walk(nodes, depth, hidden) {
            (nodes || []).forEach(function (node) {
                if (node && node._id !== undefined) {
                    var said = line(node, b, told, hidden);

                    out.push(new Array(Math.min(depth, 12) + 1).join(' ') + said);
                    if (chosen && chosen._id === node._id) {
                        out[place] = 'Selected: ' + said;
                    }
                    // What stands in a marked part is marked with it.
                    walk(node.children, depth + 1, hidden || attribute(node, 'data-pg-secret') !== null);
                }
            });
        })(tree ? tree.children : [], 0, false);

        return told.joined(out, '');
    }

    // opts: panel, words, bridge(), sees(), waits() (a request waits and the
    // tab is in sight), post(sub, fields).
    function attach(opts) {
        var row = opts.panel.querySelector('.sd-ai-watching');
        var timer = null;
        var busy = false;
        var sw = window.pgAssistantWatchSwitch.attach({
            root: opts.panel,
            words: opts.words,
            line: document.createElement('div'),
            text: function () { return outline(opts.bridge(), window.pgAssistantWatch.told); },
            form: function () { return ''; },
            sees: opts.sees,
            keep: function (on) {
                var sent = window.pgAssistantCards.post({ action: 'assistant_panel_state', watch: on ? 1 : 0 });
                var chain = {
                    done: function (then) {
                        sent.then(function (data) { then({ status: 'success', data: data }); }, function () {});
                        return chain;
                    },
                    fail: function (then) {
                        sent.catch(then);
                        return chain;
                    }
                };

                return chain;
            },
            off: function () { row.hidden = true; },
            kept: function () { follow(); }
        });

        function due() {
            return sw.on() && !document.hidden && opts.waits();
        }

        // Asks while a request waits; the screen is read and sent only when
        // the answer says the assistant looks.
        function follow() {
            if (timer || busy || !due()) {
                return;
            }

            timer = window.setTimeout(function () {
                timer = null;

                if (due()) {
                    ask({});
                }
            }, EVERY);
        }

        function ask(fields) {
            busy = true;
            opts.post('ai_screen', fields).then(function (answer) {
                busy = false;

                if (answer.look_wanted && !fields.look && due()) {
                    var look = sw.look();

                    if (look) {
                        ask({ look: look, look_picture: sw.frame() });
                        return;
                    }
                }

                follow();
            }, function () {
                busy = false;
                follow();
            });
        }

        document.addEventListener('visibilitychange', follow);
        sw.draw();

        return { sent: sw.sent, draw: sw.draw, follow: follow };
    }

    window.PgAiWatch = { attach: attach, outline: outline };
})();
