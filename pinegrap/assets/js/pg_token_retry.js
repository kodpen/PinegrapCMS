/**
 * Pinegrap - Enterprise Website Platform
 *
 * One renewal of a stale form token, for every request of a panel page. A
 * page keeps the form token it was drawn with. When the server drops an idle
 * session (a page left open overnight), the remember-me cookie signs the
 * person in again on the next request and that sign-in renews the token, so
 * the page's requests are refused with code 'token' although the person is
 * still signed in. The request is then sent once more with the session's
 * current token (api.php's session_token action). A refusal of the renewal
 * itself (code 'session': the sign-in really ended) is handed to the caller.
 *
 * window.PGTokenRetry. assets/js/backend.src.js makes the page's one
 * keeper() of it, window.pgPanelToken, which the bell, the main menu's lists
 * and the Workspace (api() in assets/js/workspace.js) send through. Also
 * loaded by Node in tests/workspace_token_retry_test.php and
 * tests/panel_token_retry_test.php.
 *
 * Served minified, first in assets/js/backend.min.js (pg_js_bundles(),
 * includes/fn/asset_lists.php); the landing builds the bundle.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    // Whether a refused request is worth sending again after a renewal:
    // only a token refusal, never a refusal of the session or anything else.
    function stale(error) {
        return !!error && (error.code === 'token');
    }

    // fetchToken() resolves to the session's current token; apply(token)
    // puts it where the next request reads it. Requests refused at the same
    // time share one renewal; an answer without a token is a failure.
    function renewer(fetchToken, apply) {
        var running = null;

        return function () {
            if (!running) {
                running = Promise.resolve().then(fetchToken).then(function (token) {
                    running = null;

                    if ((typeof token !== 'string') || (token === '')) {
                        throw new Error('');
                    }

                    apply(token);
                }, function (error) {
                    running = null;
                    throw error;
                });
            }

            return running;
        };
    }

    // send() makes the request with the token in force when it is called and
    // returns a promise. A token refusal renews the token and sends once
    // more; a second refusal, or a failed renewal, rejects. When the renewal
    // itself fails without saying why, the first refusal is what the caller
    // is told.
    function send(request, renew) {
        return request().catch(function (error) {
            if (!stale(error)) {
                throw error;
            }

            return renew().then(function () {
                return request();
            }, function (renewError) {
                throw (renewError && renewError.code) ? renewError : error;
            });
        });
    }

    // A refusal api.php answered as a body, as an error that carries it.
    function refusal(answer) {
        var error = new Error(answer.message ? String(answer.message) : '');

        error.code = answer.code ? String(answer.code) : '';
        error.answer = answer;

        return error;
    }

    // The page's one renewal and everyone who holds the token.
    // askToken() resolves to the session_token action's answer.
    function keeper(askToken) {
        var holders = [];
        var latest = '';

        var renew = renewer(function () {
            return askToken().then(function (answer) {
                if (!answer || (answer.status !== 'success')) {
                    throw refusal(answer || {});
                }

                return answer.data ? answer.data.token : '';
            });
        }, function (token) {
            latest = token;

            holders.forEach(function (put) {
                put(token);
            });
        });

        return {
            // The renewal itself, for a form that is about to be posted.
            renew: renew,
            // put(token) runs at every renewal, and at once when the token
            // was renewed before this holder came.
            hold: function (put) {
                holders.push(put);

                if (latest !== '') {
                    put(latest);
                }
            },
            // For a request that rejects with error.code when refused.
            send: function (request) {
                return send(request, renew);
            },
            // For a request that resolves to api.php's answer as it came, a
            // refusal included: so does this, after the renewal.
            ask: function (request) {
                return send(function () {
                    return request().then(function (answer) {
                        if (answer && (answer.status !== 'success') && stale(answer)) {
                            throw refusal(answer);
                        }

                        return answer;
                    });
                }, renew).catch(function (error) {
                    if (error && error.answer) {
                        return error.answer;
                    }

                    throw error;
                });
            },
            // For a request that resolves to fetch()'s Response, where an
            // answer may be a picture or a file: resolves to the Response,
            // after the renewal when it was a token refusal in JSON. When the
            // sign-in itself ended, the Response carries that refusal.
            fetch: function (request) {
                return send(function () {
                    return request().then(function (response) {
                        if (response.ok || !/json/i.test(response.headers.get('Content-Type') || '')) {
                            return response;
                        }

                        return response.clone().json().catch(function () {
                            return null;
                        }).then(function (answer) {
                            if (!stale(answer)) {
                                return response;
                            }

                            var error = refusal(answer);

                            error.response = response;

                            throw error;
                        });
                    });
                }, renew).catch(function (error) {
                    if (error && error.response) {
                        return error.response;
                    }

                    if (error && error.answer) {
                        return new Response(JSON.stringify(error.answer), {
                            status: 401,
                            headers: { 'Content-Type': 'application/json' }
                        });
                    }

                    throw error;
                });
            }
        };
    }

    var api = { stale: stale, renewer: renewer, send: send, keeper: keeper };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.PGTokenRetry = api;
    }
}(typeof window !== 'undefined' ? window : this));
