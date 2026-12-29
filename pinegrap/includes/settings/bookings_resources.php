<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - Bookings: the Rooms and equipment row and the Needs part of
 * a service's drawer. Included by includes/settings/bookings.php, in its
 * scope, before the services are drawn; it leaves $booking_needs_part for
 * them, and $booking_resources_body, $booking_add_resource and
 * $booking_resources_line for the folded row.
 *
 * A drawer here, and the Needs of a service, wait in a template until the
 * drawer is first opened: 200 rooms make no 200 sets of boxes, and what was
 * not opened posts nothing, which the save reads as unchanged
 * (includes/fn/booking_resource_settings.php). A need's select holds its own
 * choice; the other resources are copied into it from one list then.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

// The tables of rooms and needs are younger than the booking tables: until the
// upgrade has made them the row holds the note, and a service has no Needs.
if (!pg_booking_resources_ready()) {
    $booking_resources = array();
    $booking_needs = array();
    $booking_resources_line = $booking_not_ready;
    $booking_resources_body = '
                    <div class="col-12">
                        <div class="alert theme-secondary mb-0 py-3 small">' . $booking_not_ready . '</div>
                    </div>';
    $booking_add_resource = '';
    $booking_typed = array();
    $booking_later = null;
    $booking_needs_part = function ($key) {
        return '';
    };

    return;
}

$booking_resources = pg_booking_resources();
$booking_resources_line = pg_booking_resources_fold_line($booking_resources);
$booking_resources_by_id = array_column($booking_resources, null, 'id');
$booking_needs = pg_booking_service_needs(array_keys($booking_services));

// The settings page draws a refused save again from storage and puts the
// typed values back by the boxes' names. A drawer that was posted is drawn
// with its boxes there, and with as many rows as were typed.
$booking_typed = (!$booking_in_dialog && isset($_SESSION['software']['pg_settings_typed']['bookings']) && is_array($_SESSION['software']['pg_settings_typed']['bookings']))
    ? $_SESSION['software']['pg_settings_typed']['bookings'] : array();

$booking_later = function ($html, $typed) {
    return $typed ? $html : '<template data-pg-booking-later>' . $html . '</template>';
};

// A resource as an option; one that is switched off says so.
$booking_resource_option = function ($resource, $chosen) {
    return '<option value="' . (int) $resource['id'] . '"' . ($chosen ? ' selected="selected"' : '') . (empty($resource['enabled']) ? ' data-pg-booking-off' : '') . '>'
        . h(empty($resource['enabled']) ? lang(array('string' => '{var:1} (switched off)', 'vars' => $resource['name'])) : $resource['name']) . '</option>';
};

// One need: a select of its resources, and the button that takes it away. Its
// hidden 0 is posted with nothing chosen too, so the save can refuse it. The
// select names the place of its message: the box drawn over it stands after it.
$booking_need_row = function ($key, $number, $chosen, $options) use ($booking_joins) {

    $name = 'booking_need[' . $key . '][' . $number . '][]';
    $place = 'booking_need_' . $key . '_' . $number;

    return '
                                        <div class="d-flex align-items-start gap-3 mb-3" data-pg-booking-need>
                                            <input type="hidden" name="' . $name . '"' . $booking_joins . ' value="0"/>
                                            <div class="flex-grow-1 min-w-0" id="' . $place . '">
                                                <select multiple name="' . $name . '"' . $booking_joins . ' class="form-control" aria-label="' . h(lang('One of')) . '" data-placeholder="' . h(lang('One of')) . '" data-pg-feedback-in="' . $place . '" data-pg-booking-resources data-pg-booking-all="' . h(lang('Choose all shown')) . '">' . $options . '</select>
                                            </div>
                                            <button type="button" class="pg-icon-button pg-icon-button-sm mt-1" data-pg-booking-remove-need aria-label="' . h(lang('Remove this need')) . '" title="' . h(lang('Remove this need')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                        </div>';
};

// The Needs part of a service's drawer. The link of a site without a
// resource leads to the row that adds one, in the dialog and on the page.
$booking_needs_part = function ($key) use ($booking_resources, $booking_resources_by_id, $booking_needs, $booking_typed, $booking_need_row, $booking_resource_option, $booking_later, $booking_joins, $booking_in_dialog) {

    $head = '
                                <div class="col-12">
                                    <h3 class="pg-group-label">' . lang('Needs') . '</h3>';

    if (!$booking_resources) {
        return $head . '
                                    <div class="form-text mt-0">' . lang('Does this service need a room or a device?') . ' <a href="' . ($booking_in_dialog ? '#settings/bookings/pgset-booking-resources' : '#pgset-booking-resources') . '" data-pg-booking-to-resources>' . lang('Add it under Rooms and equipment') . '</a></div>
                                </div>';
    }

    $typed = isset($booking_typed['booking_need[' . $key . '][seen]']);
    $needs = array_values($booking_needs[$key] ?? array());

    if ($typed) {
        $needs = array();

        foreach ($booking_typed as $name => $values) {
            if (preg_match('/^booking_need\[' . preg_quote((string) $key, '/') . '\]\[(\d+)\]\[\]$/', (string) $name, $match) === 1) {
                $needs[(int) $match[1]] = $values;
            }
        }
    }

    $rows = '';

    foreach ($needs as $number => $ids) {

        $options = '';

        foreach ($booking_resources_by_id as $id => $resource) {
            if (in_array((string) $id, array_map('strval', $ids), true)) {
                $options .= $booking_resource_option($resource, true);
            }
        }

        $rows .= $booking_need_row($key, $number, $ids, $options);
    }

    return $head . $booking_later('
                                    <div data-pg-booking-needs>
                                        <input type="hidden" name="booking_need[' . $key . '][seen]"' . $booking_joins . ' value="1"/>' . $rows . '
                                        <template data-pg-booking-need-row>' . $booking_need_row($key, '0', array(), '') . '</template>
                                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-booking-add-need><i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('Add a need') . '</button>
                                    </div>', $typed) . '
                                    <div class="form-text mt-3">' . lang('Each need takes one room or device for the booking: the first free one of those you choose. A time is offered only when every need has one free.') . '</div>
                                </div>';
};

// The boxes of one room or device, drawn once for them all: the drawer of a
// stored one holds its values alone, and the script puts them into a copy of
// these boxes when the drawer is first open. Drawn in full for the add drawer
// and for one that was typed in.
$booking_resource_fields = function ($key, $resource) use ($booking_switch, $booking_exceptions_part, $booking_joins, $booking_form, $booking_today, $booking_typed, $booking_later) {

    $name = 'booking_resource[' . $key . ']';
    $id = 'booking_resource_' . $key;
    $typed = isset($booking_typed[$name . '[name]']);
    $rows = pg_booking_settings_exception_rows($resource['exceptions'], $booking_today);

    if ($typed) {
        $rows = array_pad($rows, count($booking_typed[$name . '[x_from][]'] ?? array()), array('from' => '', 'to' => '', 'open' => '', 'close' => ''));
    }

    if (!$typed && is_int($key)) {
        return '<div data-pg-booking-resource-later="' . $key . '" data-values="' . h((string) json_encode(array(
            'name'          => (string) $resource['name'],
            'enabled'       => !empty($resource['enabled']),
            'customer_sees' => !empty($resource['customer_sees']),
            'days'          => array_map(function ($row) {
                return array($row['from'], $row['to'], $row['open'], $row['close']);
            }, array_values($rows)),
        ), JSON_UNESCAPED_UNICODE)) . '"></div>';
    }

    return $booking_later('
                            <div class="row gy-5" data-pg-booking-staff>
                                <div class="col-12">
                                    <label for="' . $id . '_name" class="form-label">' . lang('Name') . '</label>
                                    <input type="text" name="' . $name . '[name]"' . $booking_joins . ' id="' . $id . '_name" class="form-control" value="' . h($resource['name']) . '" maxlength="100"/>
                                </div>' . (($key === 'new') ? '
                                <div class="col-12">
                                    <label for="' . $id . '_count" class="form-label">' . lang('How many') . '</label>
                                    <input type="number" name="' . $name . '[count]"' . $booking_joins . ' id="' . $id . '_count" class="form-control" value="1" min="1" max="' . PG_BOOKING_RESOURCES_AT_ONCE . '" step="1" inputmode="numeric" autocomplete="off" aria-describedby="' . $id . '_count_help"/>
                                    <div class="form-text" id="' . $id . '_count_help">' . lang('Several of a kind are numbered: Desk becomes Desk 1, Desk 2 and on. A number that is in use is passed over.') . '</div>
                                    <input type="hidden" name="' . $name . '[order]"' . $booking_joins . ' value="' . (int) $resource['order'] . '"/>
                                </div>' : '') . $booking_switch($name . '[enabled]', $id . '_enabled', lang('Can be booked'), !empty($resource['enabled']), lang('One that is no longer used is switched off rather than deleted, so its bookings keep it.'), $booking_form)
        . $booking_switch($name . '[customer_sees]', $id . '_customer_sees', lang('Name it to the customer'), !empty($resource['customer_sees']), lang('Its name stands in the booking messages and on the customer\'s booking page.'), $booking_form)
        . $booking_exceptions_part($name, $rows, lang('Days out of use'), ($key === 'new') ? lang('Days out of use') : lang(array('string' => 'Days out of use of {var:1}', 'vars' => $resource['name'])),
            lang('Without hours it is out of use the whole day; with hours it can be booked only within them. Past days drop off the list.')) . '
                            </div>', $typed);
};

$booking_resource_rows = '';
$booking_resource_last = count($booking_resources) - 1;

foreach ($booking_resources as $position => $resource) {

    $drawer = pg_booking_resource_drawer((int) $resource['id']);

    $booking_resource_rows .= '
                        <div class="pg-list-row" data-pg-booking-resource="' . (int) $resource['id'] . '">
                            <span class="pg-icon-tile pg-tone-rose" aria-hidden="true"><span class="bi bi-door-open"></span></span>
                            <div class="pg-list-row-main">
                                <div class="pg-list-row-head"><span class="pg-list-row-title">' . h($resource['name']) . '</span></div>
                                <div class="pg-list-row-text">' . h(pg_booking_resource_line($resource, $booking_today)) . '</div>
                            </div>
                            <div class="d-flex align-items-center gap-1 align-self-center">
                                ' . $booking_row_actions($drawer, $resource['name'], $position === 0, $position === $booking_resource_last) . '
                            </div>
                        </div>';

    $pg_settings_modals[] = pg_settings_drawer($drawer, h($resource['name']), $booking_resource_fields((int) $resource['id'], $resource), $booking_in_dialog, $booking_drawer_foot);
}

$booking_resource_add = pg_booking_resource_drawer('new');

$pg_settings_modals[] = pg_settings_drawer($booking_resource_add, h(lang('Add a room or device')),
    $booking_resource_fields('new', array('name' => '', 'enabled' => 1, 'customer_sees' => 1, 'exceptions' => null, 'order' => $booking_resources ? max(array_map('intval', array_column($booking_resources, 'sort_order'))) + 1 : 0)), $booking_in_dialog, $booking_drawer_foot_named('booking_resource_add_save'));

$booking_add_resource = '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#' . $booking_resource_add . '" aria-controls="' . $booking_resource_add . '"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Add a room or device')) . '</span></button>';

$booking_resources_body = '
                    <div class="col-12">' . (($booking_resource_rows !== '')
                        ? '
                        <div>' . $booking_resource_rows . '
                        </div>
                        <input type="hidden" name="booking_resource_order" value="' . implode(',', array_map('intval', array_column($booking_resources, 'id'))) . '" data-pg-booking-resource-order/>
                        <template data-pg-booking-resource-boxes>' . $booking_resource_fields('__KEY__', array('name' => '__NAME__', 'enabled' => 0, 'customer_sees' => 0, 'exceptions' => null)) . '</template>
                        <template data-pg-booking-resource-options>' . implode('', array_map(function ($resource) use ($booking_resource_option) {
                            return $booking_resource_option($resource, false);
                        }, $booking_resources)) . '</template>
                        <div class="pg-text-meta mt-2">' . h(lang('A booking takes the first free one in this order.')) . '</div>'
                        : '
                        <div class="pg-text-meta">' . h(lang('No room or device yet. Add one, then choose it under Needs in a service.')) . '</div>') . '
                    </div>';

// What waits in a drawer comes in when the drawer is first open, whoever
// opened it: a person, or the pane after a refused save. Bound once on the
// document: the pane's markup is replaced on every visit.
$pg_settings_scripts[] = '
    <script>
        (function () {
            if (window.pgBookingResourcesBound) {
                return;
            }

            window.pgBookingResourcesBound = true;

            // The resources a need may still choose join its select, in the
            // order of the list; one that is switched off only where it was
            // chosen already.
            function fill(scope) {
                var list = document.querySelector("template[data-pg-booking-resource-options]");

                scope.querySelectorAll("select[data-pg-booking-resources]").forEach(function (select) {
                    var held = {};

                    Array.prototype.forEach.call(select.options, function (option) {
                        held[option.value] = option;
                    });

                    if (list) {
                        list.content.querySelectorAll("option").forEach(function (option) {
                            if (held[option.value]) {
                                select.appendChild(held[option.value]);
                            } else if (!option.hasAttribute("data-pg-booking-off")) {
                                select.appendChild(option.cloneNode(true));
                            }
                        });
                    }

                    select.removeAttribute("data-pg-booking-resources");
                    select.setAttribute("data-pg-combobox", "");
                });

                if (window.pgFields) {
                    window.pgFields.init(scope);
                }

                scope.querySelectorAll("select[data-pg-booking-all]").forEach(offerAll);
            }

            // "Choose all shown", under the search box of a list: what
            // the search leaves joins the choice, but for a resource that is
            // switched off or that another need of the service has.
            function offerAll(select) {
                var menu = select.pgComboboxMenu;

                if (!menu || menu.querySelector("[data-pg-booking-choose-all]")) {
                    return;
                }

                var button = document.createElement("button");

                button.type = "button";
                button.className = "pg-button pg-button-quiet pg-button-sm flex-shrink-0 my-2";
                button.setAttribute("data-pg-booking-choose-all", "");
                button.textContent = select.getAttribute("data-pg-booking-all");
                menu.insertBefore(button, select.pgComboboxList);

                button.addEventListener("click", function () {
                    var values = window.pgCombobox.get(select);
                    var held = [];

                    select.closest("[data-pg-booking-needs]").querySelectorAll("select[data-pg-booking-all]").forEach(function (other) {
                        held = held.concat((other !== select) ? window.pgCombobox.get(other) : []);
                    });

                    menu.querySelectorAll(".menu-item").forEach(function (item) {
                        var value = item.getAttribute("data-bs-value");

                        if ((item.style.display !== "none") && (held.indexOf(value) === -1) && !select.querySelector("option[data-pg-booking-off][value=\\"" + value + "\\"]")) {
                            values.push(value);
                        }
                    });

                    // The list is drawn again with the choice, and its button with it.
                    window.pgCombobox.set(select, values);
                    offerAll(select);
                    select.pgComboboxToggle.focus();
                });
            }

            function wake(drawer) {
                if (!drawer.matches || !drawer.matches(".pg-sm-drawer.is-open, dialog.pg-set-drawer[open]")) {
                    return;
                }

                drawer.querySelectorAll("[data-pg-booking-resource-later]").forEach(function (place) {
                    var boxes = document.querySelector("template[data-pg-booking-resource-boxes]").content.querySelector("template");
                    var part = document.createElement("template");
                    var values = JSON.parse(place.getAttribute("data-values"));

                    part.innerHTML = boxes.innerHTML.split("__KEY__").join(place.getAttribute("data-pg-booking-resource-later"));

                    var caption = part.content.querySelector("caption");
                    var row = part.content.querySelector("[data-pg-booking-exceptions] tr");

                    caption.textContent = caption.textContent.split("__NAME__").join(values.name);
                    part.content.querySelector("input[name$=\"[name]\"]").setAttribute("value", values.name);

                    ["enabled", "customer_sees"].forEach(function (key) {
                        if (values[key]) {
                            part.content.querySelector("input[name$=\"[" + key + "]\"]").setAttribute("checked", "checked");
                        }
                    });

                    values.days.forEach(function (day) {
                        var filled = row.cloneNode(true);

                        filled.querySelectorAll("input").forEach(function (input, index) {
                            input.setAttribute("value", day[index]);
                        });

                        row.parentNode.insertBefore(filled, row);
                    });

                    part.setAttribute("data-pg-booking-later", "");
                    place.parentNode.replaceChild(part, place);
                });

                drawer.querySelectorAll("template[data-pg-booking-later]").forEach(function (part) {
                    var parent = part.parentNode;

                    parent.replaceChild(part.content.cloneNode(true), part);
                    fill(parent);
                });

                if (drawer.querySelector("select[data-pg-booking-resources]")) {
                    fill(drawer);
                }
            }

            new MutationObserver(function (changes) {
                changes.forEach(function (change) {
                    wake(change.target);
                });
            }).observe(document.documentElement, {subtree: true, attributes: true, attributeFilter: ["class", "open"]});

            document.addEventListener("click", function (event) {
                // The row the link leads to stands behind the drawer.
                var away = event.target.closest("[data-pg-booking-to-resources]");

                if (away) {
                    away.closest(".pg-sm-drawer, dialog").querySelector(".btn-close").click();
                    setTimeout(function () {
                        document.getElementById("pgset-booking-resources").closest(".pg-set-fold-item").querySelector("[aria-expanded]").focus();
                    }, 0);
                    return;
                }

                var add = event.target.closest("[data-pg-booking-add-need]");
                var remove = event.target.closest("[data-pg-booking-remove-need]");
                var needs = (add || remove) ? (add || remove).closest("[data-pg-booking-needs]") : null;

                if (!needs) {
                    return;
                }

                if (remove) {
                    remove.closest("[data-pg-booking-need]").remove();
                    needs.querySelector("[data-pg-booking-add-need]").focus();
                    needs.querySelector("input[type=hidden]").dispatchEvent(new Event("change", {bubbles: true}));
                    return;
                }

                var number = 0;

                needs.querySelectorAll("[data-pg-booking-need] > input").forEach(function (input) {
                    number = Math.max(number, 1 + parseInt(input.name.split("][")[1], 10));
                });

                var row = needs.querySelector("template[data-pg-booking-need-row]").content.firstElementChild.cloneNode(true);

                row.querySelectorAll("[name]").forEach(function (control) {
                    control.name = control.name.replace("][0][]", "][" + number + "][]");
                });

                var select = row.querySelector("select");
                var place = select.parentNode;

                place.id = place.id.replace(/0$/, number);
                select.setAttribute("data-pg-feedback-in", place.id);

                needs.insertBefore(row, needs.querySelector("template[data-pg-booking-need-row]"));
                fill(row);

                var toggle = row.querySelector("button.pg-combobox");

                if (toggle) {
                    toggle.focus();
                }

                row.querySelector("input").dispatchEvent(new Event("change", {bubbles: true}));
            });
        })();
    </script>';
