/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the group "Sources it may look at" on the Job tab of the flow
 * box "Complete with an assistant" (includes/workspace/assist_outside.php;
 * ws_step_assist_normalize() keeps its keys): "Site records" as far as the
 * Permissions tab's areas, "Web addresses" as chips with an add row (`web`),
 * a switch for each connected MCP server (`mcp`) and "Web search" for an
 * assistant that offers one (`web_search`), then the note that what is read
 * is untrusted data.
 *
 * window.PGWsFlowAssistOutside.draw(box, node, h) draws the group into box
 * for the box node: h.K is window.PGWsKit, h.offer the group's offer
 * (ws_assist_outside_offer()), h.edit whether the flow is being edited,
 * h.changed() saves the box as the canvas does and h.redraw(refocus) draws
 * the panel again. window.PGWsFlowAssistOutside.pure holds the functions
 * that read the settings without the page.
 *
 * Served in assets/js/workspace_flow.min.js after workspace_flow.js
 * (includes/asset_lists/js/workspace_flow.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // An address as the box keeps it (ws_assist_outside_address()): https
    // when no scheme is written, the host in small letters (a host in
    // letters of its own language as the DNS knows it, xn--...), the
    // scheme's own port left out, no fragment; '' for one that is not a web
    // address, or names a user or password, which the server refuses.
    function address(text) {
        var value = String(text || '').trim();
        var match;
        var scheme;
        var host;
        var port;

        if (!value || (value.length > 500) || /[\s\x00-\x1F\x7F]/.test(value)) {
            return '';
        }

        if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(value)) {
            value = 'https://' + value;
        }

        match = /^(https?):\/\/([^\/?#@:\[\]\\]+|\[[0-9a-f:.]+\])(:\d+)?(\/[^?#]*)?(\?[^#]*)?(#.*)?$/i.exec(value);

        if (!match) {
            return '';
        }

        scheme = match[1].toLowerCase();
        host = match[2].replace(/\.$/, '');

        if (/[^\x00-\x7F]/.test(host)) {
            try {
                host = new URL('https://' + host + '/').hostname;
            } catch (e) {
                return '';
            }
        }

        host = host.toLowerCase();

        if (!/^([a-z0-9.-]+|\[[0-9a-f:.]+\])$/.test(host) || (host.replace(/\.$/, '') === '')) {
            return '';
        }

        port = match[3] ? parseInt(match[3].slice(1), 10) : 0;
        port = (port === ((scheme === 'https') ? 443 : 80)) ? 0 : port;

        return scheme + '://' + host + (port ? ':' + port : '') + (match[4] || '/') + ((match[5] && (match[5] !== '?')) ? match[5] : '');
    }

    // A chip's words: the address without its scheme, and without the
    // closing slash of a site's root (ws_assist_outside_address_label()).
    function label(url) {
        var text = String(url || '').replace(/^https?:\/\//i, '');

        return ((text.split('/').length - 1) === 1) ? text.replace(/\/$/, '') : text;
    }

    // The box's lists as kept: the addresses and the servers' ids.
    function sourcesOf(config) {
        var web = Array.isArray(config.web) ? config.web.map(address).filter(function (url, at, list) { return url && (list.indexOf(url) === at); }) : [];
        var mcp = Array.isArray(config.mcp) ? config.mcp.map(function (id) { return parseInt(id, 10); }).filter(function (id, at, list) { return (id > 0) && (list.indexOf(id) === at); }) : [];

        return { web: web, mcp: mcp };
    }

    function draw(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var offer = h.offer || { servers: [], web_max: 10, read_kb: 64, search: [] };
        var sources = sourcesOf(config);
        var part = K.el('div', 'wsf-assist-outside mb-5');
        var rows = K.el('div', 'wsf-assist-outside-rows');

        config.web = sources.web;
        config.mcp = sources.mcp;

        part.appendChild(K.el('div', 'pg-field-label', t('fl_assist_outside')));
        rows.appendChild(row(K, '', t('fl_assist_outside_site'), t('fl_assist_outside_site_help'), K.icon('bi-lock')));
        rows.appendChild(webPart(node, h, offer));

        offer.servers.forEach(function (server) {
            var on = config.mcp.indexOf(server.id) !== -1;
            var line = !server.reading ? t('fl_assist_outside_mcp_none')
                : t((server.reading === server.tools) ? 'fl_assist_outside_mcp_reads' : 'fl_assist_outside_mcp_writes', server.reading === server.tools ? server.reading : server.tools);

            rows.appendChild(switchRow(node, h, 'mcp-' + server.id, t('fl_assist_outside_mcp', server.name), line, on, !server.reading && !on, function (checked) {
                config.mcp = config.mcp.filter(function (id) { return id !== server.id; });

                if (checked) {
                    config.mcp.push(server.id);
                }
            }));
        });

        // Only an assistant with a search of its own offers it.
        if ((offer.search || []).indexOf(config.assistant) !== -1) {
            rows.appendChild(switchRow(node, h, 'search', t('fl_assist_outside_search'), t('fl_assist_outside_search_help'), config.web_search === true, false, function (checked) {
                config.web_search = checked;
            }));
        }

        part.appendChild(rows);
        part.appendChild(K.el('div', 'pg-field-help mt-2', t('fl_assist_outside_note')));
        box.appendChild(part);
    }

    // A row of the group: its name over its line, then its end (a lock, a
    // switch). id names the switch the name labels.
    function row(K, id, name, line, end) {
        var item = K.el('div', 'pg-set-switch-row');
        var words = K.el('span', 'pg-set-fold-text');
        var title = K.el(id ? 'label' : 'span', 'pg-set-fold-name', name);
        var sub = K.el('span', 'pg-set-fold-line', line);

        if (id) {
            title.htmlFor = id;
            sub.id = id + '-line';
        }

        words.appendChild(title);
        words.appendChild(sub);
        item.appendChild(words);

        if (end) {
            item.appendChild(end);
        }

        return item;
    }

    function switchRow(node, h, key, name, line, on, locked, save) {
        var K = h.K;
        var id = 'assist-outside-' + key + '-' + node.id;
        var input = K.el('input', 'pg-switch');

        input.type = 'checkbox';
        input.id = id;
        input.checked = !!on;
        input.disabled = !h.edit || locked;
        input.setAttribute('aria-describedby', id + '-line');
        input.setAttribute('data-refocus', id);
        input.addEventListener('change', function () {
            save(input.checked);
            h.changed();
        });

        var item = row(K, id, name, line, input);

        if (locked) {
            item.classList.add('is-locked');
        }

        return item;
    }

    // "Web addresses · n / 10": the chips, each with ×, the add row while
    // there is room, and the note on what is read.
    function webPart(node, h, offer) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var part = K.el('div', 'wsf-assist-outside-web');
        var head = K.el('div', 'pg-set-fold-name', t('fl_assist_outside_web'));
        var chips = K.el('div', 'wsf-assist-chips mt-2');
        var addId = 'assist-outside-add-' + node.id;

        head.appendChild(K.el('span', 'pg-text-meta', ' · ' + config.web.length + ' / ' + offer.web_max));
        part.appendChild(head);

        config.web.forEach(function (url, index) {
            var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-link-45deg');

            chip.appendChild(K.el('span', 'text-truncate', label(url)));
            chip.appendChild(K.icon('bi-x'));
            chip.title = url;
            chip.setAttribute('aria-label', t('fl_assist_outside_remove', label(url)));
            chip.disabled = !h.edit;
            chip.addEventListener('click', function () {
                config.web.splice(index, 1);
                h.changed();
                h.redraw(addId);
            });
            chips.appendChild(chip);
        });

        part.appendChild(chips);

        if (h.edit && (config.web.length < offer.web_max)) {
            var group = K.el('div', 'wsf-link-add mt-2');
            var input = K.form.input('url', '', true);
            var button = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_assist_outside_add'), 'bi-plus-lg');
            var error = K.el('div', 'pg-field-error');
            var add = function () {
                var url = address(input.value);

                if (!url) {
                    input.setAttribute('aria-invalid', 'true');
                    error.textContent = t('fl_assist_outside_bad');
                    input.focus();
                    return;
                }

                if (config.web.indexOf(url) === -1) {
                    config.web.push(url);
                }

                h.changed();
                h.redraw(addId);
            };

            input.classList.add('wsf-connect');
            input.id = addId;
            input.placeholder = 'https://';
            input.setAttribute('aria-label', t('fl_assist_outside_web'));
            input.setAttribute('aria-describedby', addId + '-error');
            input.setAttribute('data-refocus', addId);
            input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    add();
                }
            });
            input.addEventListener('input', function () {
                input.removeAttribute('aria-invalid');
                error.textContent = '';
            });
            button.addEventListener('click', add);
            error.id = addId + '-error';
            group.appendChild(input);
            group.appendChild(button);
            part.appendChild(group);
            part.appendChild(error);
        }

        part.appendChild(K.el('div', 'pg-field-help mt-1', t('fl_assist_outside_web_note', offer.read_kb)));

        return part;
    }

    window.PGWsFlowAssistOutside = {
        draw: draw,
        pure: { address: address, label: label, sourcesOf: sourcesOf }
    };
}());
