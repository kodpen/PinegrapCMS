/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site page's way to a Data table it was opened to (data_rows.php,
 * includes/fn/data_site.php). A page that asks for it loads this file and
 * calls window.PGData.table(id):
 *
 *   var t = PGData.table(12);
 *   t.start()                    -> {may: {view, add, update, delete}, columns: [{id, name, type}], captcha}
 *   t.captcha(element)           -> true once the add's captcha is drawn in element, false when none is asked
 *   t.list({where, join, sort, dir, from}) -> {rows: [{column id: value}], next}
 *   t.mine({…as list})           -> {rows: [{id, revision, cells}], next}
 *   t.add(cells, {captcha, key}) -> {id, revision, repeat?}
 *   t.update(id, revision, cells) -> {id, revision}
 *   t.remove(id, revision)       -> {id}
 *
 * Each answers a Promise. The table's token is asked once by start and kept
 * until shortly before it runs out, or until an add that set an elapsed
 * value used it up (a game's next start then asks a new one; start(true)
 * asks one at once, to time from that moment); a write or a read refused
 * for its token (it ran out, the visitor signed in or out) asks start again
 * and is sent once more; on a page another account opened that is refused as
 * "person". Everything else the endpoint refuses rejects as it was
 * answered: {code, message, status, column?, revision?, retryAfter?}, the
 * message already in the site's language, for the page to show. A request
 * that never reached the endpoint rejects with the code "network" and no
 * message.
 *
 * Every add carries a key the script makes (or the key the page gives as
 * add(cells, {key})), 16 to 64 characters of A-Z a-z 0-9 _ -. The server
 * keeps it for the token's life with the row it wrote, for that table and
 * visitor: the same add sent again writes nothing and answers the first
 * row with repeat: true. An add that ends in "network" (its answer may have
 * been lost after the row was written) is sent once more by itself after a
 * short wait under the same key; if that fails too, the refusal carries the
 * key, and add(cells, {key: error.key}) sends it again as the same add.
 * An update or a delete carries no key: sending one again changes nothing
 * more (an update names its revision and is refused changed_meanwhile, a
 * delete sent again answers not_found).
 *
 * A table whose rules ask a visitor not signed in for the captcha says so
 * in start (captcha: true). t.captcha(element) loads the site's provider
 * (Turnstile or hCaptcha, as the site's forms use) and draws its widget in
 * the element; every add then sends the widget's answer, and the widget is
 * reset after the add, as an answer is good for one add only. An answer the
 * endpoint refuses rejects with the code "captcha" for the visitor to try
 * again. A page that draws the widget itself gives its answer as
 * add(cells, {captcha}).
 *
 * The script writes no text of its own into the page and decides
 * nothing the endpoint decides: what is open, written or refused is the
 * table's rules on the server.
 *
 * The endpoint is data_rows.php beside the assets folder this file was
 * loaded from; PGData.table(id, {endpoint: url}) names another one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (window, document) {
    'use strict';

    // A token is asked again this long before it runs out, so a request on
    // its way is not refused for a token that expired meanwhile.
    var MARGIN_MS = 60000;

    // How long an add ended by "network" waits before it is sent once more.
    var RETRY_MS = 1500;

    // The characters of an add's key.
    var KEY_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';

    // The src of this script while it runs, for the endpoint beside it.
    var ownSrc = (document && document.currentScript && document.currentScript.src) ? document.currentScript.src : '';

    // data_rows.php for a script loaded from …/assets/js/pg_data.js; '' when
    // the address is not of that shape.
    function endpointFrom(src) {
        var match = /^(.*\/)assets\/js\/pg_data(?:\.min)?\.js(?:[?#].*)?$/.exec(String(src || ''));
        return match ? match[1] + 'data_rows.php' : '';
    }

    // The local time (ms) at which a token should be asked again: its life
    // (expires_at less the issue time inside the token) counted from when
    // the answer arrived, so a visitor's clock set wrong does not matter.
    function renewAt(token, expiresAt, receivedMs) {
        var parts = String(token || '').split('.');
        var issued = parts.length === 4 ? parseInt(parts[2], 10) : NaN;
        var life = (+expiresAt || 0) - issued;

        if (!isFinite(life) || life <= 0) {
            return receivedMs;
        }

        return receivedMs + Math.max(0, life * 1000 - MARGIN_MS);
    }

    // A refusal as the page gets it, from the status, the decoded body (null
    // when it was not JSON) and the Retry-After header.
    function refusal(status, body, retryAfter) {
        // The site firewall and a busy database name themselves in `code`;
        // their `error` is a sentence.
        var code = body && (body.code || body.error);
        var out = {
            code: (typeof code === 'string' && code) ? code : (status ? 'failed' : 'network'),
            message: (body && typeof body.message === 'string') ? body.message : '',
            status: +status || 0
        };

        if (body && +body.column > 0) {
            out.column = +body.column;
        }
        if (body && body.revision !== undefined && isFinite(+body.revision)) {
            out.revision = +body.revision;
        }
        if (+retryAfter > 0) {
            out.retryAfter = +retryAfter;
        }

        return out;
    }

    // The body of a list or mine request: only the fields the endpoint reads.
    function queryBody(query) {
        var out = {};
        var q = query || {};

        if (Object.prototype.toString.call(q.where) === '[object Array]' && q.where.length) {
            out.where = q.where.map(function (c) {
                return { column: +(c && c.column) || 0, op: String((c && c.op) || ''), value: (c && c.value !== undefined && c.value !== null) ? c.value : '' };
            });
        }
        if (q.join === 'any' || q.join === 'all') {
            out.join = q.join;
        }
        if (+q.sort > 0) {
            out.sort = +q.sort;
        }
        if (q.dir === 'asc' || q.dir === 'desc') {
            out.dir = q.dir;
        }
        if (+q.from > 0) {
            out.from = Math.floor(+q.from);
        }

        return out;
    }

    // The cells of a write, by column id; anything else is left out, as the
    // endpoint refuses a cell of a column it does not open for writing.
    function cellsBody(cells) {
        var out = {};

        Object.keys(cells || {}).forEach(function (key) {
            if (/^[1-9][0-9]*$/.test(key)) {
                out[key] = cells[key];
            }
        });

        return out;
    }

    // Whether a value is a key the endpoint takes for an add.
    function keyValid(key) {
        return typeof key === 'string' && /^[A-Za-z0-9_-]{16,64}$/.test(key);
    }

    // A new key of 32 characters, from the browser's random numbers where
    // there are any.
    function addKey() {
        var crypto = window.crypto || window.msCrypto;
        var bytes = [];
        var out = '';
        var i;

        if (crypto && crypto.getRandomValues) {
            bytes = crypto.getRandomValues(new Uint8Array(32));
        }

        for (i = 0; i < 32; i++) {
            out += KEY_CHARS.charAt((bytes[i] !== undefined ? bytes[i] : Math.floor(Math.random() * 256)) & 63);
        }

        return out;
    }

    // The providers whose widget the script draws, by the global their
    // script defines.
    var CAPTCHA_PROVIDERS = { turnstile: true, hcaptcha: true };

    // A provider's script loading, by provider, so a page's tables share it.
    var captchaLoading = {};

    // What start says of the captcha: {provider, site_key, script}, or null.
    function captchaInfo(value) {
        if (!value || typeof value !== 'object' || !CAPTCHA_PROVIDERS.hasOwnProperty(value.provider)
            || typeof value.site_key !== 'string' || !value.site_key
            || typeof value.script !== 'string' || !/^https:\/\//.test(value.script)) {
            return null;
        }

        return { provider: value.provider, site_key: value.site_key, script: value.script };
    }

    // Loads a provider's script once, for drawing on request; resolves with
    // its global (window.turnstile, window.hcaptcha), rejects as "network".
    function captchaApi(info) {
        var name = info.provider;

        if (window[name] && typeof window[name].render === 'function') {
            return Promise.resolve(window[name]);
        }

        if (!captchaLoading[name]) {
            captchaLoading[name] = new Promise(function (resolve, reject) {
                var callback = 'pgDataCaptcha_' + name;
                var script = document.createElement('script');

                window[callback] = function () {
                    resolve(window[name]);
                };
                script.src = info.script + (info.script.indexOf('?') === -1 ? '?' : '&') + 'render=explicit&onload=' + callback;
                script.async = true;
                script.onerror = function () {
                    delete captchaLoading[name];
                    reject(refusal(0, null, 0));
                };
                (document.head || document.documentElement).appendChild(script);
            });
        }

        return captchaLoading[name];
    }

    // POSTs one request; resolves with the body of a success, rejects with
    // refusal().
    function send(endpoint, body) {
        if (!window.fetch || !endpoint) {
            return Promise.reject(refusal(0, null, 0));
        }

        return window.fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.text().then(function (text) {
                var data = null;

                try {
                    data = JSON.parse(text);
                } catch (e) {
                    data = null;
                }

                named(data);

                if (response.ok && data && data.ok === true) {
                    return data;
                }

                throw refusal(response.status, data, response.headers.get('Retry-After'));
            });
        }, function () {
            throw refusal(0, null, 0);
        });
    }

    // The member the page was opened by, from the first answer that names
    // one ('' for a visitor), kept in this script alone; null before it. A
    // table's start carries it, and is refused with somebody else signed in.
    var person = null;
    var asking = null;

    function named(data) {
        if (person === null && data && typeof data.person === 'string') {
            person = data.person;
        }
    }

    // Asked once as the page loads, unless a table was started by then and
    // brings the answer itself.
    function askPerson() {
        var endpoint = endpointFrom(ownSrc);

        if (person === null && !asking && window.fetch && endpoint) {
            asking = send(endpoint, { do: 'who' }).then(function () {}, function () {}).then(function () {
                asking = null;
            });
        }
    }

    function Table(id, options) {
        this.id = +id || 0;
        this.endpoint = (options && options.endpoint) ? String(options.endpoint) : endpointFrom(ownSrc);
        this.token = '';
        this.renewMs = 0;
        this.info = null;
        this.starting = null;
        this.retryMs = RETRY_MS;
        this.captchaNeeded = null;
        this.widget = null;
    }

    // The token, from start when there is none or it is about to run out.
    Table.prototype.start = function (again) {
        var self = this;

        if (!again && self.token && Date.now() < self.renewMs && self.info) {
            return Promise.resolve(self.info);
        }
        if (self.starting) {
            return self.starting;
        }

        self.token = '';
        self.starting = (asking || Promise.resolve()).then(function () {
            var out = { do: 'start', table: self.id };

            if (person) {
                out.person = person;
            }

            return send(self.endpoint, out);
        }).then(function (data) {
            self.starting = null;
            self.token = String(data.token || '');
            self.renewMs = renewAt(self.token, data.expires_at, Date.now());
            self.captchaNeeded = captchaInfo(data.captcha);
            self.info = { may: data.may || {}, columns: data.columns || [], captcha: !!self.captchaNeeded };
            return self.info;
        }, function (error) {
            self.starting = null;
            throw error;
        });

        return self.starting;
    };

    // One request with the token; a refusal for the token starts again and
    // sends it once more.
    Table.prototype.call = function (body) {
        var self = this;

        function once(again) {
            return self.start(again).then(function () {
                var out = { table: self.id, token: self.token };

                Object.keys(body).forEach(function (key) {
                    out[key] = body[key];
                });

                return send(self.endpoint, out).then(function (data) {
                    // An add that set an elapsed value used its token up: the
                    // next start asks a new one, so the next game's seconds
                    // count from it. A token a restart meanwhile brought is kept.
                    if (data.spent === true && self.token === out.token) {
                        self.token = '';
                    }
                    return data;
                });
            });
        }

        return once(false).catch(function (error) {
            if (error && error.code === 'token') {
                return once(true);
            }
            throw error;
        });
    };

    Table.prototype.list = function (query) {
        var body = queryBody(query);
        body.do = 'list';
        return this.call(body).then(function (data) {
            return { rows: data.rows || [], next: data.next === undefined ? null : data.next };
        });
    };

    Table.prototype.mine = function (query) {
        var body = queryBody(query);
        body.do = 'mine';
        return this.call(body).then(function (data) {
            return { rows: data.rows || [], next: data.next === undefined ? null : data.next };
        });
    };

    // Draws the captcha an add needs in element; true once drawn, false
    // when the table asks none of this visitor. Drawn again in the same
    // element, the widget is reset.
    Table.prototype.captcha = function (element) {
        var self = this;

        return self.start().then(function () {
            var info = self.captchaNeeded;

            if (!info || !element) {
                return false;
            }

            return captchaApi(info).then(function (api) {
                if (self.widget && self.widget.element === element) {
                    api.reset(self.widget.id);
                } else {
                    self.widget = { api: api, id: api.render(element, { sitekey: info.site_key }), element: element };
                }

                return true;
            });
        });
    };

    // The drawn widget's answer, '' while it has none.
    function widgetAnswer(widget) {
        try {
            return String(widget.api.getResponse(widget.id) || '');
        } catch (e) {
            return '';
        }
    }

    // A widget's answer is good for one add: it is drawn afresh after one.
    function widgetReset(widget) {
        try {
            widget.api.reset(widget.id);
        } catch (e) {
            // A widget the page removed meanwhile has nothing to reset.
        }
    }

    // An add under its key; "network" sends it once more after a wait, and
    // the refusal that reaches the page carries the key to send it again.
    Table.prototype.add = function (cells, options) {
        var self = this;
        var key = (options && options.key !== undefined && options.key !== null) ? options.key : addKey();
        var body = { do: 'add', cells: cellsBody(cells), key: key };

        var widget = null;

        if (options && options.captcha !== undefined) {
            body.captcha = options.captcha;
        } else if (self.widget) {
            widget = self.widget;
            body.captcha = widgetAnswer(widget);
        }

        return self.call(body).catch(function (error) {
            if (!error || error.code !== 'network') {
                throw error;
            }

            return new Promise(function (resolve) {
                setTimeout(resolve, self.retryMs);
            }).then(function () {
                return self.call(body);
            });
        }).then(function (data) {
            var out = { id: +data.id, revision: +data.revision };

            if (widget) {
                widgetReset(widget);
            }

            if (data.repeat === true) {
                out.repeat = true;
            }

            return out;
        }, function (error) {
            if (widget) {
                widgetReset(widget);
            }
            if (error && typeof error === 'object') {
                error.key = key;
            }
            throw error;
        });
    };

    Table.prototype.update = function (id, revision, cells) {
        return this.call({ do: 'update', id: +id || 0, revision: +revision || 0, cells: cellsBody(cells) }).then(function (data) {
            return { id: +data.id, revision: +data.revision };
        });
    };

    Table.prototype.remove = function (id, revision) {
        var body = { do: 'delete', id: +id || 0 };

        if (revision !== undefined && revision !== null) {
            body.revision = +revision || 0;
        }

        return this.call(body).then(function (data) {
            return { id: +data.id };
        });
    };

    var tables = {};

    window.PGData = {
        // One object a table and endpoint, so a page's parts share its token.
        table: function (id, options) {
            var table = new Table(id, options);
            var key = table.id + ' ' + table.endpoint;

            if (!tables[key]) {
                tables[key] = table;
            }

            return tables[key];
        },
        // The pure parts, read by tests/data_rows_script_test.php.
        parts: { endpointFrom: endpointFrom, renewAt: renewAt, refusal: refusal, queryBody: queryBody, cellsBody: cellsBody, keyValid: keyValid, addKey: addKey, captchaInfo: captchaInfo }
    };

    // Once the page's own scripts have run as it loads; a table they started
    // answers it.
    function loaded() {
        var busy = Object.keys(tables).some(function (key) {
            return !!tables[key].starting;
        });

        if (!busy) {
            askPerson();
        }
    }

    // Brought back from the browser's history with another member signed in,
    // the page still shows what the first one read: it is loaded again.
    if (window.addEventListener) {
        window.addEventListener('pageshow', function (event) {
            if (event.persisted && person) {
                send(endpointFrom(ownSrc), { do: 'who', person: person }).catch(function (error) {
                    if (error && error.code === 'person') {
                        window.location.reload();
                    }
                });
            }
        });
    }

    if (document && document.addEventListener) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', loaded);
        } else {
            setTimeout(loaded, 0);
        }
    }
})(window, window.document);
