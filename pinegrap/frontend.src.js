/**
 *
 * Pinegrap Website Platform
 *
 * @author      Kodpen
 * @link        https://kodpen.com
 * @copyright   2016-2021 Kodpen.
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 *
 */

function lang($string) {
	// Fall back to the key itself when the translate map is absent or lacks it.
	if ((typeof translate !== 'undefined') && (translate[$string] !== undefined)) {
		return translate[$string];
	}
	return $string;
}

// Money written the way the server writes it (pg_format_money()): the page
// language's separators and its place for the symbol. The page sets
// software_money_format; without it the English separators stay.
function software_number_separator(separator) {
	var format = (typeof software_money_format !== 'undefined') ? software_money_format : null;
	if (!format) {
		return separator;
	}
	return (separator === '.') ? format.decimal : format.thousands;
}

// An amount without its sign in hundredths, a half rounded up as the server's
// number_format() rounds it: by the float itself (software_money_format's
// float_halves), or by its first 15 digits on an earlier PHP. toFixed() alone
// wrote the 10.795 of a converted 12.70 as 10.79 beside the server's 10.80.
function software_money_hundredths(amount) {
	var format = (typeof software_money_format !== 'undefined') ? software_money_format : null;
	amount = Math.abs(amount);
	if (!format || !format.float_halves) {
		return Math.round(parseFloat((amount * 100).toPrecision(15)));
	}
	var hundredths = Math.floor(amount * 100);
	if ((hundredths + 1) / 100 <= amount) {
		hundredths++;
	}
	return (amount >= (hundredths + 0.5) / 100) ? hundredths + 1 : hundredths;
}

// How many decimals an amount prints with, as pg_money_decimals(): none for a
// whole amount in a currency without a smaller unit. The server says which are
// (software_money_format); the currency is the code after the figure, and the
// base one without a code. A symbol tells nothing: the yen and the yuan share
// one.
function software_money_decimals(amount, suffix) {
	var format = (typeof software_money_format !== 'undefined') ? software_money_format : null;
	var base = format && format.base;
	if (!base) {
		return 2;
	}
	var code = String(suffix || '').trim();
	var own = !code || (code === base.code);
	var shown = !own && (code === String(format.suffix || '').trim());
	var decimals = own ? base.decimals : (shown ? format.decimals : 2);
	if (decimals !== 0) {
		return (decimals === 3) ? 3 : 2;
	}
	return ((shown && format.whole) || (software_money_hundredths(amount) % 100 === 0)) ? 0 : 2;
}

// The figure alone, with the site's separators. A third decimal is always 0:
// the amount is rounded to the hundredths it is kept in (pg_money_figure()).
function software_money_figure(amount, suffix) {
	var decimals = software_money_decimals(amount, suffix);
	var figure = (decimals === 0) ? Math.abs(amount) : software_money_hundredths(amount) / 100;
	return figure.toFixed(decimals).replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1,').replace(/[.,]/g, software_number_separator);
}

// A figure with its sign where the page's language writes it, the twin of
// pg_money_placed(): "-¤1", "-1 ¤", "¤ -1".
function software_place_money(figure, symbol, suffix, negative) {
	var format = (typeof software_money_format !== 'undefined') ? software_money_format : null;
	var pattern = (symbol && format && format.sign) || '-¤1';
	// A symbol's own blank ("CHF ") only where it stands right before the figure.
	symbol = (pattern === '-¤1') ? symbol : symbol.trim();
	return pattern.replace(/[-¤1]/g, function (part) {
		return (part === '1') ? figure : ((part === '-') ? (negative ? '-' : '') : (symbol || ''));
	}) + (suffix || '');
}

function software_format_money(amount, symbol, suffix) {
	amount = Number(amount) || 0;
	return software_place_money(software_money_figure(amount, suffix), symbol, suffix, (amount < 0) && (software_money_hundredths(amount) > 0));
}

// Reads an amount back from text the page shows ("₺1.234,56", "$1,234.56").
function software_parse_money(text) {
	var format = (typeof software_money_format !== 'undefined') ? software_money_format : null;
	var decimal = format ? format.decimal : '.';
	text = String(text || '');
	if (format && format.symbol) {
		text = text.split(format.symbol).join('');
	}
	var negative = /^\s*-/.test(text);
	text = text.replace(/[^0-9.,]/g, '');
	var last = text.lastIndexOf(decimal);
	if (last !== -1) {
		text = text.substring(0, last).replace(/[.,]/g, '') + '.' + text.substring(last + 1).replace(/[.,]/g, '');
	} else {
		text = text.replace(/[.,]/g, '');
	}
	var number = parseFloat(text);
	if (isNaN(number)) {
		return 0;
	}
	return negative ? -number : number;
}

var software_$ = jQuery.noConflict(true);

// A page drawn in another language (<html data-pg-lang>) tells the software's
// own scripts which language it is in, so what they are answered with is in
// the same language. Added to every request that goes to the software
// directory; a request that already says so is left alone.
(function () {
	var pg_lang = document.documentElement.getAttribute('data-pg-lang');
	if (!pg_lang) {
		return;
	}
	software_$.ajaxPrefilter(function (options) {
		if ((typeof software_path === 'undefined') || (typeof software_directory === 'undefined')) {
			return;
		}
		var base = software_path + software_directory + '/';
		if ((typeof options.url !== 'string') || (options.url.indexOf(base) !== 0) || /[?&]pg_lang=/.test(options.url)) {
			return;
		}
		options.url += ((options.url.indexOf('?') === -1) ? '?' : '&') + 'pg_lang=' + encodeURIComponent(pg_lang);
	});
})();

software_$(document).ready(function() {
    
    var payment_accept_installment = software_$('input[name=payment_gateway_installment_option]');
    if(payment_accept_installment.length){
        //INSTALLMENT CHECK
        //THIS METHOD WORK ONLY FOR IYZIPAY PAYMENT GATEWAY!.
        //Briefly its send request to iyzipay installment check services with credit card first six digits, and GET response as JSON output to installment prices and charges.
        //onload we check installment charges because of may this is a notice/error refresh.

        //the last request sent: the answer of an earlier card or total is not drawn.
        var installment_request = 0;

        var card_number = software_$("#card_number");
        if(card_number.length){
            check_installment();
        }
        //state default radio ':checked' property for installment there:
        //here we save the state because if software sen back for notices we wanna get back to selected value
        //here we set it all
        software_$('.installment_box').click(function(){
            //if installment_box clicked than set checked to input radio in it.
            software_$(this).find('input').prop( "checked", true );
            //installment radio checked value remember with localstorage.
            //may software return user with error or notice, back to preview screen, than we auto set checkbox old status.
            software_$(this).find('input:radio[name=installment]').each(function() {
                //reading localStorage itself throws where the browser refuses storage, a full one throws on writing:
                //the choice then holds for the open page only.
                var state = null;
                try {
                    state = JSON.parse( localStorage.getItem('radio_installment_'  + this.id) );
                } catch (e) {}
                if (state) this.checked = state.checked;
                try {
                    localStorage.setItem(
                        'radio_installment_' + this.id, JSON.stringify({checked: this.checked})
                    );
                } catch (e) {}
            }); 
        });
        //if card number input change,paste,keyup than control installment check again.
        software_$("#card_number").on("change paste keyup",function(){
            if(card_number.length){
                check_installment();
                //if card number change than it will recheck installment options,
                //we make radio installment to default.
                software_$('input:radio[name=installment][value=1]').prop( "checked", true );

            }
        });

        //no installments are known for this card: those of another one leave the page and the payment is a single one.
        function no_installment(){
            software_$('#twoinstallment, #threeinstallment, #sixinstallment, #nineinstallment, #twelveinstallment').attr('style','display:none;');
            software_$('input:radio[name=installment][value=1]').prop( "checked", true );
        }

        //this function uses API and api.php page .
        //get only card number seven number because may card number has spaces
        //than api.php will remove spaces and use first six number dont worry about it.
        function check_installment(){
            var card_value = software_$("#card_number").val().substring(0, 7);
            //get total from checkout preview or express order page.
            //if total with surchare use it else use total
            if(software_$("input[name=total_with_surcharge]").length ){
                var total = software_$("input[name=total_with_surcharge]").val();
            }else{
                var total = software_$("input[name=total]").val();
            }
            var request = ++installment_request;

            //if card number at least than seven number dont need to check this
            //if at least seven number than start function.
            if (card_value.length >= 7){
                //remove installment row styles to show it.
                software_$('.installment-row').attr('style','');


                // Use AJAX to get various card info.
                software_$.ajax({
                    contentType: 'application/json',
                    url: software_path + software_directory + '/api.php',
                    data: JSON.stringify({
                        action: 'get_installment_options',
                        card: card_value,
                        price: total
                    }),
                    type: 'POST',
                    error: function() {
                        if (request === installment_request) {
                            no_installment();
                        }
                    },
                    success: function(response) {
                        if (request !== installment_request) {
                            return;
                        }

                        //a refusal, or a page instead of the answer.
                        if (!response || (response.two_supported === undefined)) {
                            no_installment();
                            return;
                        }

                        if(response.two_supported == '1'){
                            software_$('#twoinstallment').attr('style','');
                            software_$('#twoinstallment .installment_prices_here').html(response.monthlytwo + ' x 2 <br/>' + response.totaltwo);
                        }else{
                            software_$('#twoinstallment').attr('style','display:none;');
                        } 
                        if(response.three_supported == '1'){
                            software_$('#threeinstallment').attr('style','');
                            software_$('#threeinstallment .installment_prices_here').html(response.monthlythree + ' x 3 <br/>' + response.totalthree);
                        }else{
                            software_$('#threeinstallment').attr('style','display:none;');
                        }
                        if(response.six_supported == '1'){
                            software_$('#sixinstallment').attr('style','');
                            software_$('#sixinstallment .installment_prices_here').html(response.monthlysix + ' x 6 <br/> ' + response.totalsix);
                        }else{
                            software_$('#sixinstallment').attr('style','display:none;');
                        }
                        if(response.nine_supported == '1'){
                            software_$('#nineinstallment').attr('style','');
                            software_$('#nineinstallment .installment_prices_here').html(response.monthlynine + ' x 9 <br/>' + response.totalnine);
                        }else{
                            software_$('#nineinstallment').attr('style','display:none;');
                        }
                        if(response.twelve_supported == '1'){
                            software_$('#twelveinstallment').attr('style','');
                            software_$('#twelveinstallment .installment_prices_here').html(response.monthlytwelve + ' x 12 <br/>' + response.totaltwelve);
                        }else{
                            software_$('#twelveinstallment').attr('style','display:none;');
                        }

                    }
                });

            }else{
                //else card number not min 7 digit than hide installment row
                software_$('.installment-row').attr('style','display:none');
            }
        }
    }


    software.init_accordions();
    software.init_tabs();

    var toolbar_button = software_$('#software_fullscreen_toggle');
    
    // If the toolbar button exists, then init toolbar features.
    if (toolbar_button.length) {
        var toolbar = software_$('#software_toolbar');

        var toolbar_enabled = false;

        // If the toolbar needs to be expanded when this page first loads
        // (it was left open on the last page), then do that.
        if (toolbar_button.hasClass('up_button')) {
            // Polled from here rather than from the frame's load event: this
            // runs on the page's DOM ready, which waits for the site's own
            // scripts, and where those took longer than the bar the event had
            // already fired, so the bar stayed shut. The poll reads the flag
            // the bar sets once it has loaded, whenever that was.
            (function() {
                var count = 0;

                // Keep polling the toolbar on a set time interval,
                // until we determine that it is ready, so that we can get
                // an accurate height of the content and slide it down.
                // Using a load event on the iframe does not work,
                // because it does not detect when the iframe is fully loaded (images, etc.)
                var toolbar_polling = setInterval(function() {
                    count++;

                    // If the toolbar content is ready, then slide down the toolbar.
                    // There is a global variable on that toolbar page (i.e. "loaded")
                    // that keeps track when that page is fully loaded, including all images,
                    // scripts, and etc.
                    if ((typeof toolbar[0].contentWindow.loaded !== 'undefined') && (toolbar[0].contentWindow.loaded == true)) {
                        // We need to get the height, so we have to set display block
                        // to get that, but we don't want the toolbar to be shown yet,
                        // so set visibility to hidden.
                        toolbar.css({
                            'visibility': 'hidden',
                            'display': 'block',
                            'height':'100% !important;',
                        });

                        // Update the height of the toolbar to the height of its content.
                        // This is necessary so that the slidedown call below
                        // will slide down for the necessary height.
                        toolbar.height('100%');

                        // Set display back to none, so we can slidedown toolbar.
                        toolbar.css({
                            'display': 'none',
                            'visibility': 'visible'
                        });

                        // Now that the height and everything is ready, slide down the toolbar.
                        toolbar.slideDown('fast');

                        clearInterval(toolbar_polling);

                    // Otherwise if we have polled a large number of times,
                    // then something happened to the toolbar to prevent it from loading,
                    // so let's stop polling for performance reasons.
                    } else if (count >= 1000) {
                        clearInterval(toolbar_polling);
                    }

                }, 25);
            })();
            
            // Remember that toolbar was expanded by default,
            // so later we know if the toolbar status has changed.
            toolbar_enabled = true;
        }
        
        function getScrollbarWidth() {

            // Creating invisible container
            const outer = document.createElement('div');
            outer.style.visibility = 'hidden';
            outer.style.overflow = 'scroll'; // forcing scrollbar to appear
            outer.style.msOverflowStyle = 'scrollbar'; // needed for WinJS apps
            document.body.appendChild(outer);
          
            // Creating inner element and placing it in the container
            const inner = document.createElement('div');
            outer.appendChild(inner);
          
            // Calculating difference between container's full width and the child width
            const scrollbarWidth = (outer.offsetWidth - inner.offsetWidth);
          
            // Removing temporary elements from the DOM
            outer.parentNode.removeChild(outer);
          
            return scrollbarWidth;
          
          }

        // Tells api.php the bar's new state the moment it changes, so the next
        // front-end page opens it the same way. It used to be sent on
        // beforeunload with a synchronous request, which Chromium refuses
        // during page dismissal, so the state never reached the server. A
        // keepalive request survives a navigation that follows at once.
        function send_toolbar_state(enabled) {
            if (enabled == toolbar_enabled) {
                return;
            }

            toolbar_enabled = enabled;

            var url = software_path + software_directory + '/api.php';
            var body = JSON.stringify({
                action: 'update_toolbar_properties',
                token: software_token,
                enabled: enabled
            });

            if (typeof window.fetch === 'function') {
                try {
                    window.fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        keepalive: true,
                        headers: {'Content-Type': 'application/json'},
                        body: body
                    });
                    return;
                } catch (e) {
                    // An old fetch without keepalive support falls through.
                }
            }

            software_$.ajax({
                contentType: 'application/json',
                url: url,
                data: body,
                type: 'POST'
            });
        }

        toolbar_button.click(function () {
            // If the toolbar is expanded, then collapse it.
            if (toolbar.is(':visible')) {
                toolbar.slideUp('fast');
                toolbar_button.removeClass('up_button');
                toolbar_button.addClass('down_button');
                toolbar_button.prop('title', lang('Deactivate Fullscreen Mode') + ' (Ctrl+D | \u2318+D)');
                software_$('#software_pinegrap_button_container').show();
                send_toolbar_state(false);
            // Otherwise the toolbar is collapsed, so expand it.
            } else {
                // If the toolbar is fully loaded, then expand it now.
                if ((typeof toolbar[0].contentWindow.loaded !== 'undefined') && (toolbar[0].contentWindow.loaded == true)) {
                    toolbar.css({
                        'visibility': 'hidden',
                        'display': 'block',
                        'height':'100% !important;',
                    });

                    toolbar.height('100%');

                    toolbar.css({
                        'visibility': 'visible',
                        'display': 'none',
                    });

                    toolbar.slideDown('fast');
                    toolbar_button.removeClass('down_button');
                    toolbar_button.addClass('up_button');
                    toolbar_button.prop('title', lang('Activate Fullscreen Mode') + ' (Ctrl+D | \u2318+D)');
                    software_$('#software_pinegrap_button_container').hide();
                    send_toolbar_state(true);
                // Otherwise use polling to determine when the toolbar is fully ready.
                } else {
                    var count = 0;

                    // Keep polling the toolbar on a set time interval,
                    // until we determine that it is ready, so that we can get
                    // an accurate height of the content and slide it down.
                    // Using a load event on the iframe does not work,
                    // because it does not detect when the iframe is fully loaded (images, etc.)
                    var toolbar_polling = setInterval(function() {
                        count++;

                        // If the toolbar content is ready, then slide down the toolbar.
                        // There is a global variable on that toolbar page (i.e. "loaded")
                        // that keeps track when that page is fully loaded, including all images,
                        // scripts, and etc.
                        if ((typeof toolbar[0].contentWindow.loaded !== 'undefined') && (toolbar[0].contentWindow.loaded == true)) {
                            toolbar.css({
                                'visibility': 'hidden',
                                'display': 'block',
                                'height':'100% !important;',
                            });

                            toolbar.height('100%');

                            toolbar.css({
                                'visibility': 'visible',
                                'display': 'none',
                            });

                            toolbar.slideDown('fast');
                            toolbar_button.removeClass('down_button');
                            toolbar_button.addClass('up_button');
                            toolbar_button.prop('title', lang('Activate Fullscreen Mode') + ' (Ctrl+D | \u2318+D)');
                            software_$('#software_pinegrap_button_container').hide();
                            send_toolbar_state(true);
                            clearInterval(toolbar_polling);

                        // Otherwise if we have polled a large number of times,
                        // then something happened to the toolbar to prevent it from loading,
                        // so let's stop polling for performance reasons.
                        } else if (count >= 1000) {
                            clearInterval(toolbar_polling);
                        }

                    }, 25);
                }
            }
        });
    
        // Add keyboard shortcuts.
        software_$(window).bind('keydown', function(event) {
            var shortcut = software_ctrl_shortcut(event);

            if (shortcut !== '') {
                switch (shortcut) {
                    case 'd':
                        event.preventDefault();
                        toolbar_button.trigger('click');
                        break;

                    case 'e':
                        // A visual-designer page has no edit-mode toggle — it
                        // has a button that opens the editor. Same key, same
                        // meaning ("let me edit this page"), different button.
                        var grid_toggle = software_$('#grid_toggle');
                        if (!grid_toggle.length) { grid_toggle = software_$('#pg_visual_edit'); }

                        if (grid_toggle.length) {
                            event.preventDefault();

                            // Timeout resolves Firefox bug.
                            setTimeout (function () {
                                grid_toggle.click();
                            }, 0);
                        }

                        break;

                    // Page designer shortcut (Ctrl+G). Opens whichever designer
                    // this page has - the page designer on a custom style, the
                    // style designer on a visual one - because the button
                    // itself carries the right address for each.
                    //
                    // It is on this page now, in the panel behind the SEO ring;
                    // it used to sit inside the toolbar iframe and the lookup
                    // reached in there for it. The toolbar is still searched as
                    // a fallback: this file is served from the site root and an
                    // old copy can outlive an update of the software folder.
                    case 'g':
                        var page_designer_button = software_$('.page_designer_button');

                        if (!page_designer_button.length) {
                            page_designer_button = toolbar.contents().find('.page_designer_button');
                        }

                        if (page_designer_button.length) {
                            event.preventDefault();

                            // Timeout is necessary in order to workaround Firefox bug
                            // with Ctrl+G where it would still open find area,
                            // even though we run preventDefault above.
                            setTimeout (function () {
                                page_designer_button[0].click();
                            }, 0);
                        }

                        break;

                    // Page panel shortcut (Ctrl+I). The ring is on every page
                    // and reaching it used to mean opening the toolbar first
                    // out of habit, then looking somewhere else.
                    case 'i':
                        // Ctrl+I is italic where text is being written, and
                        // edit mode puts editable regions on this very page.
                        var writing = event.target && (event.target.isContentEditable
                            || /^(INPUT|TEXTAREA|SELECT)$/.test(event.target.nodeName));

                        var seo_toggle = software_$('#software_seo_toggle');

                        if (!writing && seo_toggle.length) {
                            event.preventDefault();

                            setTimeout(function () {
                                seo_toggle[0].click();
                            }, 0);
                        }

                        break;

                    case 's':
                        var save_button = software_$('#software_inline_editing_save_button');

                        if (save_button.is(':visible')) {
                            event.preventDefault();
                            save_button.trigger('click');
                        }

                        break;
                }
            }
        });
    }

    // the following is a workaround for a mobile Safari bug where content is not correctly displayed
    // when an iPhone's orientation is changed (e.g. from landscape to portrait).
    if (document.getElementById('viewport')) {
        var mobile_timer = false,viewport = document.getElementById('viewport');
        if(navigator.userAgent.match(/iPhone/i)) {
            viewport.setAttribute('content','width=device-width,minimum-scale=1.0,maximum-scale=1.0,initial-scale=1.0');
            window.addEventListener('gesturestart',function () {
                clearTimeout(mobile_timer);
                viewport.setAttribute('content','width=device-width,minimum-scale=1.0,maximum-scale=10.0');
            },false);
            window.addEventListener('touchend',function () {
                clearTimeout(mobile_timer);
                mobile_timer = setTimeout(function () {
                    viewport.setAttribute('content','width=device-width,minimum-scale=1.0,maximum-scale=1.0,initial-scale=1.0');
                },1000);
            },false);
        }
    }

    // If kiosk mode is enabled, then deal with that.
    if ((typeof software_kiosk !== 'undefined') && (software_kiosk == true)) {
        software.kiosk.init();
    }
});

function change_quick_add_product_id(product_id)
{
    var selection_type;
    var default_quantity;
    var recipient_required;
    
    if (product_id) {
        selection_type = quick_add_products[product_id][0];
        default_quantity = quick_add_products[product_id][1];
        recipient_required = quick_add_products[product_id][2];        
    }
    
    // hide all quick add rows until we figure out which rows to show

    if (document.getElementById('quick_add_ship_to_row')) {
        document.getElementById('quick_add_ship_to_row').style.display = 'none';        
    }
    
    if (document.getElementById('quick_add_add_name_row')) {
        document.getElementById('quick_add_add_name_row').style.display = 'none';        
    }
    
    if (document.getElementById('quick_add_quantity_row')) {
        document.getElementById('quick_add_quantity_row').style.display = 'none';        
    }
    
    if (document.getElementById('quick_add_amount_row')) {
        document.getElementById('quick_add_amount_row').style.display = 'none';        
    }

    // if a recipient is required to be selected, then show ship to and add name rows
    if (recipient_required == true) {
        document.getElementById('quick_add_ship_to_row').style.display = '';
        document.getElementById('quick_add_add_name_row').style.display = '';
    }
    
    // if product has a quantity selection type, then prefill default quantity and show quantity row
    if (selection_type == 'quantity') {
        document.getElementById('quick_add_quantity').value = default_quantity;
        document.getElementById('quick_add_quantity_row').style.display = '';
    }
    
    // if product has a donation selection type, then show amount row
    if (selection_type == 'donation') {
        document.getElementById('quick_add_amount_row').style.display = '';
    }
}

// The ad an address's fragment names ("#software_ad_<id>" without its #),
// when it is one of the region's menu links (hrefs); '' for any other
// fragment, which belongs to the page itself (#contact, #/route).
function software_ad_region_hash_ad(hash, hrefs)
{
    hash = String(hash || '');

    if (!/^#software_ad_[0-9]+$/.test(hash)) {
        return '';
    }

    for (var i = 0; i < hrefs.length; i++) {
        if (hrefs[i] === hash) {
            return hash.substr(1);
        }
    }

    return '';
}

// this function initializes a dynamic ad region and starts the animation
function software_initialize_dynamic_ad_region(ad_region_name, transition_type, transition_duration, slideshow, slideshow_interval, slideshow_continuous)
{
    // A blank Interval is stored as 0; turn every five seconds instead of
    // starting a 0 ms timer (the slide and fade timers both read this).
    slideshow_interval = parseInt(slideshow_interval, 10);
    if (!(slideshow_interval >= 1)) {
        slideshow_interval = 5;
    }

    // when the document is ready, then continue
    software_$(document).ready(function () {
        var ad_elements = software_$('#software_ad_region_' + ad_region_name + ' .items > div');
        var ads_element = software_$('#software_ad_region_' + ad_region_name + ' .items');
        
        // get the items container element and apply the hidden overflow in order to remove scrollbars
        var items_container_element = software_$('#software_ad_region_' + ad_region_name + ' .items_container').css('overflow', 'hidden');

        // The ad the address opens on, when its fragment names one of this
        // region's ads; '' opens on the first.
        var hash_ad_id = software_ad_region_hash_ad(window.location.hash, software_$('#software_ad_region_' + ad_region_name + ' .menu a').map(function () {
            return this.getAttribute('href');
        }).get());
        
        // get the menu item link element that has this target, select the menu item and it's corresponding ad
        function trigger(data) {
            var menu_item_link_element = software_$('#software_ad_region_' + ad_region_name + ' .menu').find('a[href$="' + data.id + '"]').get(0);
            
            // if this is a slide transition then call the function that updates it's menu items
            if (transition_type == 'slide') {
                software_update_current_ad_menu_item(menu_item_link_element);
                
            // else this is a fade transition type, so fade the content
            } else {
                software_fade_ads(menu_item_link_element, ad_region_name, transition_duration);
            }
        }

        // Update the CSS for all captions.
        software_$('#software_ad_region_' + ad_region_name + ' .caption').css({
            'display': 'block',
            'position': 'absolute',
            'z-index': '0',
            'filter:alpha': '(opacity=0)',
            '-moz-opacity': '0',
            '-khtml-opacity': '0',
            'opacity': '0',
            'width': '100%'
        });
        
        // if the transition type is set to slide, prepare and initialize the slide effect
        if (transition_type == 'slide') {
            // float the ads so they are in a horizontal line
            ad_elements.css({
                'float' : 'left',
                'position' : 'relative' // IE fix to ensure overflow is hidden
            });
            
            // calculate a new width for the container (so it holds all ads)
            ads_element.css('width', ad_elements[0].offsetWidth * ad_elements.length);
            
            // add click event handler to menu items
            software_$('#software_ad_region_' + ad_region_name + ' .menu').find('a').click(function(){software_update_current_ad_menu_item(this)});
            
            // Update the previous button so that the ad region will slide to the previous ad when it is clicked.
            software_$('#software_ad_region_' + ad_region_name + ' .previous').click(function(){
                items_container_element.trigger('prev');
            });

            // Update the next button so that the ad region will slide to the next ad when it is clicked.
            software_$('#software_ad_region_' + ad_region_name + ' .next').click(function(){
                items_container_element.trigger('next');
            });

            // if there is a bookmark in the location, then select the corresponding menu item
            if (hash_ad_id) {
                trigger({ id : hash_ad_id });
                
            // else there is not a bookmark in the location, so select the first menu item
            } else {
                software_$('#software_ad_region_' + ad_region_name + ' ul.menu a:first').click();
            }

            // Get the selected ad id which is the default ad that is shown when the page loads,
            // so that we can show caption for ad, if one exists. This will normally be the first ad,
            // unless a hash was supplied in the address.
            var selected_ad_id = software_$('#software_ad_region_' + ad_region_name + ' .menu a.current')[0].href.substr(software_$('#software_ad_region_' + ad_region_name + ' .menu a.current')[0].href.lastIndexOf('#') + 1);

            // If a caption exists for the default ad then fade it in.
            // We fade captions in/out for both slide and fade ad regions.
            // We never slide captions because that might be difficult to do since captions
            // are on a different layer than the ads, so the sliding might be out of sync.
            if (document.getElementById(selected_ad_id + '_caption')) {
                software_$('#' + selected_ad_id + '_caption').animate({
                    opacity: 1
                }, transition_duration, function () {
                    software_$('#' + selected_ad_id + '_caption').css('z-index', '1');
                });
            }
            
            // prepare the offset which is based on the padding of an element
            var offset = parseInt(ads_element.css('paddingTop') || 0) * -1;

            // If the transition duration is 0, then default it to half of a second.
            // We did not used to have to do this, but when we updated jQuery to 1.7.2,
            // a default of 0 caused the slide to be instant.
            if (transition_duration == 0) {
                transition_duration = 500;
            }
            
            // prepare the scroll options for the scroll plugin
            var scrollOptions = {
                // set the element that has the overflow
                target: items_container_element,
                
                // set the container for the ads
                items: ad_elements,
                
                // set where the menu is located
                navigation: '.menu a',
                
                // set that the scrolling should only work horizontally
                axis: 'x',

                // Fade in caption for new ad and fade out caption for old ad.
                // We fade captions in/out for both slide and fade ad regions.
                // We never slide captions because that might be difficult to do since captions
                // are on a different layer than the ads, so the sliding might be out of sync.
                onBefore: function(event, selected_element) {
                    var selected_ad_id = selected_element.id;

                    // If caption exists for new ad then fade it in.
                    if (document.getElementById(selected_ad_id + '_caption')) {
                        software_$('#' + selected_ad_id + '_caption').animate({
                            opacity: 1
                        }, transition_duration, function () {
                            software_$('#' + selected_ad_id + '_caption').css('z-index', '1');
                        });
                    }

                    // Loop through all captions in order to fade any out that are visible.
                    // We don't have a way of knowing the previous ad that was visible
                    // because of the way that the slide plugin works, so we have to check all captions.
                    software_$('#software_ad_region_' + ad_region_name + ' .caption').each(function() {
                        // If this caption is visible then fade it out.
                        if (software_$(this).css('z-index') == 1) {
                            software_$(this).animate({
                                opacity: 0
                            }, transition_duration, function () {
                                software_$(this).css('z-index', '0');
                            });
                        }
                    });
                },
                
                // set callback
                onAfter: trigger,
                
                // set offset based on padding
                offset: offset,

                // set the speed of the scroll effect
                duration: transition_duration,
                
                // easing - can be used with the easing plugin: 
                // http://gsgd.co.uk/sandbox/jquery/easing/
                easing: 'swing',

                // The following property allows the ad region to slide fast when going from an ad far away from another ad
                // (e.g. going from the last ad to the first ad)
                constant: false
            };
            
            // initialize the serialScroll plugin that handles the scrolling effect and allows the slideshow effect to work
            software_$('#software_ad_region_' + ad_region_name).serialScroll(scrollOptions);
        
        // else prepare and initialize the fade effect
        } else {
            // place the ads menu above the ads in the stack
            software_$('#software_ad_region_' + ad_region_name + ' .menu').css({'z-index' : '2'});

            // Place the previous and next buttons above the ads.
            software_$('#software_ad_region_' + ad_region_name + ' .previous').css({'z-index' : '2'});
            software_$('#software_ad_region_' + ad_region_name + ' .next').css({'z-index' : '2'});
            
            // update the ads CSS to stack them on top of each other, put them at the bottom of the stack, and hide them all
            software_$('#software_ad_region_' + ad_region_name + ' .items_container .item').css({
                'position' : 'absolute',
                'top' : '0px',
                'left' : '0px',
                'z-index' : '0',
                'float' : 'none',
                'filter:alpha' : '(opacity=0)',
                '-moz-opacity' : '0',
                '-khtml-opacity' : '0',
                'opacity' : '0'
            });
            
            // add click event handler to menu items, then onclick prepare the menu items and call the fade ads function
            software_$('#software_ad_region_' + ad_region_name + ' .menu').find('a').click(function(mouse_event){
                // prevent the link from reloading the page
                mouse_event.preventDefault();
                
                // call the fade function
                software_fade_ads(this, ad_region_name, transition_duration);
            });

            // Update the previous button so that the ad region will fade to the previous ad when it is clicked.
            software_$('#software_ad_region_' + ad_region_name + ' .previous').click(function(){
                // If we are currently on the first ad, then trigger with the last ad.
                if (software_$('#software_ad_region_' + ad_region_name + ' ul.menu li:first-child a').attr('class') == 'current') {
                    trigger({id : software_$('#software_ad_region_' + ad_region_name + ' ul.menu li:last-child a').attr('href').substr(1)});

                // Otherwise we are not currently on the first ad, so trigger with the previous ad.
                } else {
                    trigger({id: software_$(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a.current')[0].parentNode).prev('li')[0].firstChild.href.substr(software_$(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a.current')[0].parentNode).prev('li')[0].firstChild.href.lastIndexOf('#') + 1) });
                }
            });

            // Update the next button so that the ad region will fade to the next ad when it is clicked.
            software_$('#software_ad_region_' + ad_region_name + ' .next').click(function(){
                // If we have reached the last ad, then trigger with the first ad.
                if (software_$('#software_ad_region_' + ad_region_name + ' ul.menu li:last-child a').attr('class') == 'current') {
                    trigger({id : software_$('#software_ad_region_' + ad_region_name + ' ul.menu a:first-child').attr('href').substr(1)});

                // Otherwise we have not reached the last ad, so trigger with the next ad.
                } else {
                    trigger({ id : software_$(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a.current')[0].parentNode).next('li')[0].firstChild.href.substr(software_$(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a.current')[0].parentNode).next('li')[0].firstChild.href.lastIndexOf('#') + 1) });
                }
            });
            
            // if there is a bookmark in the location, then unhide it's ad and select the corresponding menu item
            if (hash_ad_id) {
                // set the corresponding ad to be visable
                software_$('#software_ad_region_' + ad_region_name + ' .items_container #' + hash_ad_id).css({
                    'filter:alpha' : '(opacity=1)',
                    '-moz-opacity' : '1',
                    '-khtml-opacity' : '1',
                    'opacity' : '1'
                });
                
                // trigger the change to update the menu
                trigger({ id : hash_ad_id });
                
            // else there is not a bookmark in the location, so unhide the first ad and select the first menu item
            } else {
                // set the first ad to be visable
                software_$(software_$('#software_ad_region_' + ad_region_name + ' .items_container .item')[0]).css({
                    'filter:alpha' : '(opacity=1)',
                    '-moz-opacity' : '1',
                    '-khtml-opacity' : '1',
                    'opacity' : '1'
                });
                
                // trigger the change to update the menu
                trigger({ id : software_$('#software_ad_region_' + ad_region_name + ' ul.menu a:first')[0].href.substr(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a:first')[0].href.lastIndexOf('#') + 1) });
            }
        }
        
        // if slideshow is enabled for this ad region, then initialize slideshow
        if (slideshow == true) {
            // start the slideshow with the correct interval
            var cycle_timer = setInterval(function () {
                // if this transition type is a slide, then trigger the slide
                if (transition_type == 'slide') {
                    items_container_element.trigger('next');
                
                // else this is a fade so trigger the next fade
                } else {
                    // If we have reached the end of the slideshow, then trigger with the first ad.
                    if (software_$('#software_ad_region_' + ad_region_name + ' ul.menu li:last-child a').attr('class') == 'current') {
                        trigger({id : software_$('#software_ad_region_' + ad_region_name + ' ul.menu a:first-child').attr('href').substr(1)});

                    // Otherwise we have not reached the end of the slideshow, so trigger with the next ad.
                    } else {
                        trigger({ id : software_$(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a.current')[0].parentNode).next('li')[0].firstChild.href.substr(software_$(software_$('#software_ad_region_' + ad_region_name + ' ul.menu a.current')[0].parentNode).next('li')[0].firstChild.href.lastIndexOf('#') + 1) });
                    }
                }
                
                // If we have reached the end of the slideshow, and continuous is disabled, then stop the slideshow.
                if (
                    (software_$('#software_ad_region_' + ad_region_name + ' ul.menu li:last-child a').attr('class') == 'current')
                    && (slideshow_continuous == false)
                ) {
                    // if this is the fade transition type, then send the slideshow back to the first ad after the set amount of time has passed
                    if (transition_type == 'fade') {
                        setTimeout("software_fade_ads('', '" + ad_region_name + "', " + transition_duration + ");", slideshow_interval * 1000);
                    }

                    clearInterval(cycle_timer);
                }
               
            }, slideshow_interval * 1000);
            
            // set some trigger elements to stop the slideshow
            var stop_triggers =
                software_$('#software_ad_region_' + ad_region_name + ' .menu').find('a') // menu items
                .add('#software_ad_region_' + ad_region_name + ' .items_container') // ads container
                .add('#software_ad_region_' + ad_region_name + ' .previous') // previous button
                .add('#software_ad_region_' + ad_region_name + ' .next') // next button
            
            // create a function to stop the slideshow
            function stop_slideshow() {
                // remove the stop triggers
                stop_triggers.unbind('click.cycle');
                
                // stop the slideshow
                clearInterval(cycle_timer);
            }
            
            // bind the stop slideshow function to the stop triggers
            stop_triggers.bind('click.cycle', stop_slideshow);
        }
    });
}

// this function fades one ad in and one ad out
function software_fade_ads(selected_menu_item, ad_region_name, transition_duration) {
    // if there is not a selected menu item, then set it to the first menu item
    if ((!selected_menu_item) || (selected_menu_item == '')) {
        selected_menu_item = software_$('#software_ad_region_' + ad_region_name + ' ul.menu a:first')[0];
    }
    
    // get the selected ad id
    var selected_ad_id = selected_menu_item.href.substr(selected_menu_item.href.lastIndexOf('#') + 1);
    
    var current_ad_id = 0;
    
    // if there is a current menu item, then get the current ad's id
    if (software_$('#software_ad_region_' + ad_region_name + ' .menu a.current')[0]) {
        current_ad_id = software_$('#software_ad_region_' + ad_region_name + ' .menu a.current')[0].href.substr(software_$('#software_ad_region_' + ad_region_name + ' .menu a.current')[0].href.lastIndexOf('#') + 1);
    }
    
    // update the current menu item
    software_update_current_ad_menu_item(selected_menu_item);
    
    // if the transition duration is 0, then default it to one second
    if (transition_duration == 0) {
        transition_duration = 1000;
    }
    
    // fade in the new ad, and after the fade is complete set it's z-index to 1 so it's on top of the stack
    software_$('#software_ad_region_' + ad_region_name + ' .items_container #' + selected_ad_id).animate({
        opacity: 1
    }, transition_duration, function () {
        software_$('#software_ad_region_' + ad_region_name + ' .items_container #' + selected_ad_id).css('z-index', '1');
    });

    // If caption exists for new ad then fade it in.
    if (document.getElementById(selected_ad_id + '_caption')) {
        software_$('#' + selected_ad_id + '_caption').animate({
            opacity: 1
        }, transition_duration, function () {
            software_$('#' + selected_ad_id + '_caption').css('z-index', '1');
        });
    }
    
    // fade out the old ad, and after the fade is complete set it's z-index to 0 so that it is under the current ad
    software_$('#software_ad_region_' + ad_region_name + ' .items_container #' + current_ad_id).animate({
        opacity: 0
    }, transition_duration, function () {
        software_$('#software_ad_region_' + ad_region_name + ' .items_container #' + current_ad_id).css('z-index', '0');
    });

    // If caption exists for old ad then fade it out.
    if (document.getElementById(current_ad_id + '_caption')) {
        software_$('#' + current_ad_id + '_caption').animate({
            opacity: 0
        }, transition_duration, function () {
            software_$('#' + current_ad_id + '_caption').css('z-index', '0');
        });
    }
}

// this function updates the current menu item
function software_update_current_ad_menu_item(object)
{
    software_$(object)
        .parents('ul:first')
            .find('a')
                .removeClass('current')
            .end()
        .end()
        .addClass('current');
}

function prepare_content_for_html(content)
{
    // Convert content to a string, so that we don't receive an error
    // if content is an integer or other type.
    content = String(content);

    var chars = new Array ('&','\u00e0','\u00e1','\u00e2','\u00e3','\u00e4','\u00e5','\u00e6','\u00e7','\u00e8','\u00e9',
                         '\u00ea','\u00eb','\u00ec','\u00ed','\u00ee','\u00ef','\u00f0','\u00f1','\u00f2','\u00f3','\u00f4',
                         '\u00f5','\u00f6','\u00f8','\u00f9','\u00fa','\u00fb','\u00fc','\u00fd','\u00fe','\u00ff','\u00c0',
                         '\u00c1','\u00c2','\u00c3','\u00c4','\u00c5','\u00c6','\u00c7','\u00c8','\u00c9','\u00ca','\u00cb',
                         '\u00cc','\u00cd','\u00ce','\u00cf','\u00d0','\u00d1','\u00d2','\u00d3','\u00d4','\u00d5','\u00d6',
                         '\u00d8','\u00d9','\u00da','\u00db','\u00dc','\u00dd','\u00de','\u20ac','\"','\u00df','<',
                         '>','\u00a2','\u00a3','\u00a4','\u00a5','\u00a6','\u00a7','\u00a8','\u00a9','\u00aa','\u00ab',
                         '\u00ac','\u00ad','\u00ae','\u00af','\u00b0','\u00b1','\u00b2','\u00b3','\u00b4','\u00b5','\u00b6',
                         '\u00b7','\u00b8','\u00b9','\u00ba','\u00bb','\u00bc','\u00bd','\u00be');

    var entities = new Array ('amp','agrave','aacute','acirc','atilde','auml','aring',
                            'aelig','ccedil','egrave','eacute','ecirc','euml','igrave',
                            'iacute','icirc','iuml','eth','ntilde','ograve','oacute',
                            'ocirc','otilde','ouml','oslash','ugrave','uacute','ucirc',
                            'uuml','yacute','thorn','yuml','Agrave','Aacute','Acirc',
                            'Atilde','Auml','Aring','AElig','Ccedil','Egrave','Eacute',
                            'Ecirc','Euml','Igrave','Iacute','Icirc','Iuml','ETH','Ntilde',
                            'Ograve','Oacute','Ocirc','Otilde','Ouml','Oslash','Ugrave',
                            'Uacute','Ucirc','Uuml','Yacute','THORN','euro','quot','szlig',
                            'lt','gt','cent','pound','curren','yen','brvbar','sect','uml',
                            'copy','ordf','laquo','not','shy','reg','macr','deg','plusmn',
                            'sup2','sup3','acute','micro','para','middot','cedil','sup1',
                            'ordm','raquo','frac14','frac12','frac34');

    for (var i = 0; i < chars.length; i++) {
        myRegExp = new RegExp();
        myRegExp.compile(chars[i],'g');
        content = content.replace (myRegExp, '&' + entities[i] + ';');
    }

    return content;
}

// this is the timer used for the image editor button animation
var software_edit_image_button_timer = Array;

function software_show_or_hide_image_edit_button(image_id, event) 
{
    clearTimeout(software_edit_image_button_timer[image_id]);
    
    image = document.getElementById(image_id);
    
    // if the edit button is hidden then update it's position and show it
    if (event.type == 'mouseover') {
        // if this is not a photo gallery page, then adjust the position of the image editor button
        if (!software_$('.software_photo_gallery_album')[0]) {
            // if the images parent's position is not relative then set the position to be relative,
            // and get the position of the parent and add it to the relative image position to get the screen position
            if (image.offsetParent.style.position != 'relative') {
                // get the orginal position styling for the object
                var orignal_position_styling = image.offsetParent.style.position;
                
                // set it's position to be relative
                image.offsetParent.style.position = 'relative';
                
                // get the image's dimensions
                var image_left_position = image.offsetParent.offsetLeft + image.offsetLeft;
                var image_top_position = image.offsetParent.offsetTop + image.offsetTop;
                
                // switch the position back to what it was originally
                image.offsetParent.style.position = orignal_position_styling;
                
            // else the parent is relative so we do not need to get the parent's position
            } else {
                var image_left_position = image.offsetLeft;
                var image_top_position = image.offsetTop;
            }
            
            // update button position
            document.getElementById("software_edit_button_for_" + image_id).style.left = image_left_position + "px";
            document.getElementById("software_edit_button_for_" + image_id).style.top = image_top_position + "px";
        }
        
        // show the image
        document.getElementById("software_edit_button_for_" + image_id).style.display = "block";
        
    // else if the event was a mouseout, then slide up the button to hide it.
    } else if (event.type == 'mouseout') {
        software_edit_image_button_timer[image_id] = setTimeout('software_$(document.getElementById("software_edit_button_for_' + image_id + '")).slideUp("fast");', 250);
    }
}

// this function is responsible for initializing the edit region dialog
function software_initialize_edit_region_dialog()
{
    var edit_region_dialog = software_$('#software_edit_region_dialog');

    // initialize the edit region dialog
    edit_region_dialog.dialog({
        autoOpen: false,
        modal: true,
        dialogClass: 'standard',
        open: function() {
            // set the dialog box's default width and height
            var dialog_width = 750;
            var dialog_height = 587;

            // Get window width and height.
            var window_width = software_$(window).width();
            var window_height = software_$(window).height();
            
            // if the dialog's new width is greater than the default, then set the width
            if ((window_width * .75) >= dialog_width) {
                dialog_width = window_width * .75;
            }
            
            // if the dialog's new height is greater than the default, then set the width
            if ((window_height * .75) >= dialog_height) {
                dialog_height = window_height * .75;
            }

            // Update dialog width and height and position it in the center.
            edit_region_dialog.dialog('option', 'width', dialog_width);
            edit_region_dialog.dialog('option', 'height', dialog_height);
            edit_region_dialog.dialog('option', 'position', 'center');
            
            // remove the close button from the dialog
            software_$('.ui-dialog-titlebar-close').css('display','none');
        },
        close: function() {
            CKEDITOR.instances['software_edit_region_textarea'].destroy();

            // clear the content
            document.getElementById('software_edit_region_textarea').value = '';
        }
    });
}

// this function is responsible for showing the edit region dialog
// which is used for editing page regions, common regions, and the system region header and footer
function software_open_edit_region_dialog(region_id, region_type, region_name, region_order)
{
    // open the dialog
    software_$('#software_edit_region_dialog').dialog('open');
    
    var region_name_for_title_bar = '';

    // prepare the region name differently based on the region type
    switch (region_type) {
        case 'pregion':
            region_name_for_title_bar = lang('Page Region') + ' #' + region_order;
            break;
                
        case 'cregion':
            region_name_for_title_bar = lang('Common Region') + ': ' + region_name;
            break;
                
        case 'system_region_header':
            region_name_for_title_bar = lang('System Region Header');
            break;
            
        case 'system_region_footer':
            region_name_for_title_bar = lang('System Region Footer');
            break;
    }
    
    // add the text editor title content to the title bar
    software_$('#software_edit_region_dialog')[0].parentNode.firstChild.firstChild.innerHTML = '<table class="title_bar_table"><tr><td style="width: 33%;">' + lang('Rich-text Editor') + '</td><td style="width: 33%; text-align: center;">' + region_name_for_title_bar + '</td><td style="width: 33%; text-align: right"></td></tr></table>';
    
    // update the hidden form fields with the values for this region
    software_$('#software_edit_region_dialog #region_id')[0].value = region_id;
    software_$('#software_edit_region_dialog #region_type')[0].value = region_type;
    
    // if there is a region order, then update the region order hidden field
    if (region_order != '') {
        document.getElementById('region_order').value = region_order;
    }
    
    // make ajax call to get the content from the database and set content for textarea value
    document.getElementById('software_edit_region_textarea').value = software_$.ajax({
        type: 'GET',
        url: software_path + software_directory + '/get_region_content.php',
        data: 'page_id=' + software_$('#software_edit_region_dialog #page_id')[0].value + '&region_id=' + region_id + '&region_type=' + region_type,
        async: false
    }).responseText;

    software_ckeditor_config.height = '400px';
    software_ckeditor_config.startupFocus = true;

    CKEDITOR.replace('software_edit_region_textarea', software_ckeditor_config);
}

// The letter of a Ctrl (Cmd) shortcut, or '' when the key is typing: no
// Ctrl or Cmd, with Alt, or an AltGraph key. Windows reports AltGr as
// Ctrl+Alt, and AltGr+E types the euro sign on a Turkish Q keyboard. Twin of
// window.pgCtrlShortcut() in backend.src.js, which site pages do not load.
function software_ctrl_shortcut(event)
{
    var native = (event && event.originalEvent) || event;

    if (!event || !(event.ctrlKey || event.metaKey) || event.altKey) {
        return '';
    }

    if (native && (typeof native.getModifierState === 'function') && native.getModifierState('AltGraph')) {
        return '';
    }

    return String.fromCharCode(event.which || event.keyCode || 0).toLowerCase();
}

// this function initializes the photo gallery
function software_init_photo_gallery(thumbnails)
{
    // prepare the thumbnails
    software_$(thumbnails).each(function(index) {
        // save the thumbnail properties so that we can access them later
        var object_id = this[0];
        
        // get the image object
        var image = software_$('.software_photo_gallery_album #' + object_id)[0];
        
        // add mouseover and mouseout listeners to the image so that we can add a hover effect
        software_$(image).mouseover(function() { software_$(image).addClass('image_hover'); });
        software_$(image).mouseout(function() { software_$(image).removeClass('image_hover'); });
        
        // get the type of object (photo or album)
        var object_type = object_id.substr(0, object_id.lastIndexOf('_'));
        
        // if this is an album, then adjust it's frame's width and height, 
        // and then add a click event listener to send the browser to the next level of the photo gallery
        if (object_type == 'album') {
            // size the album frames to the picture once it has loaded:
            // measured before the load, outerHeight() is not the drawn picture's height
            var size_album_frames = function () {
                var frames = software_$(image.parentNode).find('#album_frame_1, #album_frame_2');
                frames.css('width', software_$(image).outerWidth(true));
                frames.css('height', software_$(image).outerHeight(true));
            };

            if (image.complete && image.naturalWidth) {
                size_album_frames();
            } else {
                software_$(image).one('load', size_album_frames);
            }

            // add a click listener to send the browser to the next level of the photo gallery
            software_$(image).click(function() { 
                // get the album's folder id
                var folder_id = this.id.substr(this.id.lastIndexOf('_') + 1);
                
                // send the user to the next level of the photo gallery
                window.location = software_path + software_page_name + '?folder_id=' + folder_id;
            });
        }
    });
    
    // initialize lightbox for all photos
    software_$('.software_photo_gallery_album .photo a.link').lightBox();
}

function software_change_verified_country()
{
    // hide various containers until we find what should be displayed
    document.getElementById('verified_state_container').style.display = 'none';
    document.getElementById('verified_address_container').style.display = 'none';
    document.getElementById('verified_message').style.display = 'none';
    document.getElementById('verified_summary').style.display = 'none';
    document.getElementById('verified_button').style.display = 'none';
    
    // if a country was selected, then continue to show details for country
    if (document.getElementById('verified_country_id').value != '') {
        // remove existing options from state pick list
        document.getElementById('verified_state_id').options.length = 0;
        
        // add blank option to state pick list
        document.getElementById('verified_state_id').options[document.getElementById('verified_state_id').length] = new Option('', '');
        
        var states_exist = false;
        
        // loop through all of the states in order to add options to states pick list
        for (i = 0; i < software_verified_states.length; i++) {
            // if this state is in the selected country, then add option to states pick list
            if (software_verified_states[i]['country_id'] == document.getElementById('verified_country_id').value) {
                document.getElementById('verified_state_id').options[document.getElementById('verified_state_id').length] = new Option(software_verified_states[i]['name'], software_verified_states[i]['id']);
                states_exist = true;
            }
        }
        
        // if states exist for the selected country, then show states
        if (states_exist == true) {
            document.getElementById('verified_state_container').style.display = '';
            
        // else states do not exist for the selected country, so output error
        } else {
            document.getElementById('verified_message').innerHTML = lang('Sorry, we don\'t have any verified addresses for that Country.');
            document.getElementById('verified_message').style.color = 'red';
            document.getElementById('verified_message').style.display = '';
        }
    }
}

function software_change_verified_state()
{
    // hide various containers until we find what should be displayed
    document.getElementById('verified_address_container').style.display = 'none';
    document.getElementById('verified_message').style.display = 'none';
    document.getElementById('verified_summary').style.display = 'none';
    document.getElementById('verified_button').style.display = 'none';
    
    // if a state was selected, then continue to show details for state
    if (document.getElementById('verified_state_id').value != '') {
        // remove existing options from address pick list
        document.getElementById('verified_address_id').options.length = 0;
        
        // add blank option to address pick list
        document.getElementById('verified_address_id').options[document.getElementById('verified_address_id').length] = new Option('', '');
        
        var addresses_exist = false;
        
        // loop through all of the addresses in order to add options to address pick list
        for (i = 0; i < software_verified_addresses.length; i++) {
            // if this address is in the selected state, then add option to address pick list
            if (software_verified_addresses[i]['state_id'] == document.getElementById('verified_state_id').value) {
                document.getElementById('verified_address_id').options[document.getElementById('verified_address_id').length] = new Option(software_verified_addresses[i]['label'], software_verified_addresses[i]['id']);
                addresses_exist = true;
            }
        }
        
        // if addresses exist for the selected state, then show addresses
        if (addresses_exist == true) {
            document.getElementById('verified_address_container').style.display = '';
            
        // else addresses do not exist for the selected state, so output error
        } else {
            document.getElementById('verified_message').innerHTML = lang('Sorry, we don\'t have any verified addresses for that State.');
            document.getElementById('verified_message').style.color = 'red';
            document.getElementById('verified_message').style.display = '';
            
        }
    }
}

function software_change_verified_address()
{
    // hide various containers until we find what should be displayed
    document.getElementById('verified_message').style.display = 'none';
    document.getElementById('verified_summary').style.display = 'none';
    document.getElementById('verified_button').style.display = 'none';
    
    // if an address was selected, then continue to show details for address
    if (document.getElementById('verified_address_id').value != '') {
        // loop through all of the addresses in order to get the info for the selected address
        for (i = 0; i < software_verified_addresses.length; i++) {
            // if this address is the selected address then store info and break out of loop
            if (software_verified_addresses[i]['id'] == document.getElementById('verified_address_id').value) {
                var company = software_verified_addresses[i]['company'];
                var address_1 = software_verified_addresses[i]['address_1'];
                var address_2 = software_verified_addresses[i]['address_2'];
                var city = software_verified_addresses[i]['city'];
                var state_code = software_verified_addresses[i]['state_code'];
                var zip_code = software_verified_addresses[i]['zip_code'];
                var country_code = software_verified_addresses[i]['country_code'];
                var country_name = software_verified_addresses[i]['country_name'];
                
                break;
            }
        }
        
        var output_address = '';
        
        // if there is a company then add it to address
        if (company != '') {
            output_address += prepare_content_for_html(company) + '<br />';
        }
        
        // add address 1 to address
        output_address += prepare_content_for_html(address_1) + '<br />';
        
        // if there is an address 2 then add it to address
        if (address_2 != '') {
            output_address += prepare_content_for_html(address_2) + '<br />';
        }
        
        // add city, state, zip code, and country to address
        output_address +=
            prepare_content_for_html(city) + ', ' + prepare_content_for_html(state_code) + ' ' + prepare_content_for_html(zip_code) + '<br />' +
            prepare_content_for_html(country_name);
        
        document.getElementById('verified_summary').innerHTML = output_address;
        document.getElementById('verified_summary').style.display = '';
        document.getElementById('verified_button').style.display = '';
    }
}

function software_use_verified_address()
{
    // loop through all of the addresses in order to get the info for the selected address
    for (i = 0; i < software_verified_addresses.length; i++) {
        // if this address is the selected address then store info and break out of loop
        if (software_verified_addresses[i]['id'] == document.getElementById('verified_address_id').value) {
            var company = software_verified_addresses[i]['company'];
            var address_1 = software_verified_addresses[i]['address_1'];
            var address_2 = software_verified_addresses[i]['address_2'];
            var city = software_verified_addresses[i]['city'];
            var state_code = software_verified_addresses[i]['state_code'];
            var zip_code = software_verified_addresses[i]['zip_code'];
            var country_code = software_verified_addresses[i]['country_code'];
            
            break;
        }
    }
    
    // copy address info into shipping address fields
    document.getElementById('company').value = company;
    document.getElementById('address_1').value = address_1;
    document.getElementById('address_2').value = address_2;
    document.getElementById('city').value = city;
    document.getElementById('zip_code').value = zip_code;
    document.getElementById('country').value = country_code;

    // Trigger change event so that init_country will process new country.
    software_$('#country').trigger('change');
    
    software_$('[name=state]').val(state_code);
    
    // hide button
    document.getElementById('verified_button').style.display = 'none';
    
    // update verified address field so that no option is selected
    document.getElementById('verified_address_id').value = '';
    
    // add confirmation message
    document.getElementById('verified_message').innerHTML = lang('The shipping address fields have been updated with') + ':';
    document.getElementById('verified_message').style.color = '';
    document.getElementById('verified_message').style.display = '';
}

// Create global namespace object that all future variables and functions should go in.
var software = {
    // Create object to allow us to base64 encode and decode content.
    Base64: {
        // private property
        _keyStr : "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=",

        // public method for encoding
        encode : function (input) {
            var output = "";
            var chr1, chr2, chr3, enc1, enc2, enc3, enc4;
            var i = 0;

            input = this._utf8_encode(input);

            while (i < input.length) {

                chr1 = input.charCodeAt(i++);
                chr2 = input.charCodeAt(i++);
                chr3 = input.charCodeAt(i++);

                enc1 = chr1 >> 2;
                enc2 = ((chr1 & 3) << 4) | (chr2 >> 4);
                enc3 = ((chr2 & 15) << 2) | (chr3 >> 6);
                enc4 = chr3 & 63;

                if (isNaN(chr2)) {
                    enc3 = enc4 = 64;
                } else if (isNaN(chr3)) {
                    enc4 = 64;
                }

                output = output +
                this._keyStr.charAt(enc1) + this._keyStr.charAt(enc2) +
                this._keyStr.charAt(enc3) + this._keyStr.charAt(enc4);

            }

            return output;
        },

        // public method for decoding
        decode : function (input) {
            var output = "";
            var chr1, chr2, chr3;
            var enc1, enc2, enc3, enc4;
            var i = 0;

            input = input.replace(/[^A-Za-z0-9\+\/\=]/g, "");

            while (i < input.length) {

                enc1 = this._keyStr.indexOf(input.charAt(i++));
                enc2 = this._keyStr.indexOf(input.charAt(i++));
                enc3 = this._keyStr.indexOf(input.charAt(i++));
                enc4 = this._keyStr.indexOf(input.charAt(i++));

                chr1 = (enc1 << 2) | (enc2 >> 4);
                chr2 = ((enc2 & 15) << 4) | (enc3 >> 2);
                chr3 = ((enc3 & 3) << 6) | enc4;

                output = output + String.fromCharCode(chr1);

                if (enc3 != 64) {
                    output = output + String.fromCharCode(chr2);
                }
                if (enc4 != 64) {
                    output = output + String.fromCharCode(chr3);
                }

            }

            output = this._utf8_decode(output);

            return output;

        },

        // private method for UTF-8 encoding
        _utf8_encode : function (string) {
            string = string.replace(/\r\n/g,"\n");
            var utftext = "";

            for (var n = 0; n < string.length; n++) {

                var c = string.charCodeAt(n);

                if (c < 128) {
                    utftext += String.fromCharCode(c);
                }
                else if((c > 127) && (c < 2048)) {
                    utftext += String.fromCharCode((c >> 6) | 192);
                    utftext += String.fromCharCode((c & 63) | 128);
                }
                else {
                    utftext += String.fromCharCode((c >> 12) | 224);
                    utftext += String.fromCharCode(((c >> 6) & 63) | 128);
                    utftext += String.fromCharCode((c & 63) | 128);
                }

            }

            return utftext;
        },

        // private method for UTF-8 decoding
        _utf8_decode : function (utftext) {
            var string = "";
            var i = 0;
            var c = c1 = c2 = 0;

            while ( i < utftext.length ) {

                c = utftext.charCodeAt(i);

                if (c < 128) {
                    string += String.fromCharCode(c);
                    i++;
                }
                else if((c > 191) && (c < 224)) {
                    c2 = utftext.charCodeAt(i+1);
                    string += String.fromCharCode(((c & 31) << 6) | (c2 & 63));
                    i += 2;
                }
                else {
                    c2 = utftext.charCodeAt(i+1);
                    c3 = utftext.charCodeAt(i+2);
                    string += String.fromCharCode(((c & 15) << 12) | ((c2 & 63) << 6) | (c3 & 63));
                    i += 3;
                }

            }

            return string;
        }
    },

    // Create function to allow us to rot13 content.
    get_rot13: function(string) {
        // If there is a string, then rot13 it.
        if (string) {
            return string.replace(/[a-zA-Z]/g, function(c){
                return String.fromCharCode((c <= "Z" ? 90 : 122) >= (c = c.charCodeAt(0) + 13) ? c : c - 26);
            });

        // Otherwise there is not a string, so return empty string.
        } else {
            return '';
        }
    },

    // Create a new HTML escaping function with a shorter name,
    // that is probably faster than prepare_content_for_html().
    h: function(content) {
        content = content.replace(/&/g, '&amp;');
        content = content.replace(/</g, '&lt;');
        content = content.replace(/>/g, '&gt;');
        content = content.replace(/"/g, '&quot;');

        return content;
    },

    // Whether a browser opens the address with no scheme or with http or
    // https, so that it cannot run as script (javascript:, data:) in this
    // page's origin. Read as the URL parser reads it: control characters and
    // spaces around it dropped, tabs and line breaks dropped anywhere. The
    // server's twin is pg_address_opens_as_web().
    is_web_address: function(url) {
        var address = String(url === undefined || url === null ? '' : url)
            .replace(/^[\u0000-\u0020]+|[\u0000-\u0020]+$/g, '')
            .replace(/[\t\n\r]/g, '');
        var scheme = address.match(/^([a-z][a-z0-9+.\-]*):/i);

        return !scheme || /^https?$/i.test(scheme[1]);
    },

    init_accordions: function(selector) {
        if (typeof selector === 'undefined') {
            selector = 'ul.list-accordion, ol.list-accordion';
        }

        // Loop through all accordion unordered and ordered lists in order to prepare accordion effect.
        software_$(selector).each(function() {
            // Store list in variable because we will reference it multiple times.
            var list = software_$(this);

            // If accordion has already been enabled for this list, then skip to the next list.
            // This is necessary because on the catalog detail screen,
            // we dynamically load full description and etc. and then enable tabs,
            // however the default enable tabs process for a page also tries to enable
            // tabs, so tabs were being enabled twice before we added this check.
            if (list.hasClass('ui-accordion')) {
                return true;
            }

            // Loop through all list items in order to prepare them.
            list.children('li').each(function() {
                // Store list item in variable because we will reference it multiple times.
                var li = software_$(this);

                // Store anchor in variable before we remove it, because we will need to add it back later.
                var anchor = li.find('a:first');

                // Remove anchor so we can add container div.
                anchor.remove();

                // Remove line break that might exist at the beginning of the list item content.
                li.find(':first').filter('br').remove();

                // Wrap a container div around the list item content. We have to do this here,
                // because the jQuery accordion plugin requires it, and TinyMCE does not allow someone to add a div easily.
                li.wrapInner('<div class="item_content" />');

                // Add class to anchor so that jQuery will know which anchor is the heading.
                // This is necessary in order to support links in the item content.
                anchor.addClass('item_heading');

                // Add the anchor back to the beginning of the list item content.
                li.prepend(anchor);
            });
            
            // Add jQuery accordion effect to list.
            list.accordion({
                // Expand list item where the anchor class has a special class,
                // in order to expand a list item by default when the page first loads.
                active: '.list-accordion-expanded',

                // allow list item to be collapsed
                collapsible: true,

                // Don't reserve extra height for the tallest list item.
                // The page contents below accordion will move.
                autoHeight: false,

                // Set the class for headings so jQuery knows which anchors are the headings.
                // We have to do this in order to support links in the item content.
                header: 'a.item_heading'
            });
        });
    },

    // Warn visitor if they entered a comment and then attempt to browse away
    // from page before adding comment.
    init_add_comment: function(properties) {

        var comment_label = properties.comment_label;

        var add_comment_textarea = software_$('.add_comment_form textarea');

        // Once the visitor enters some text in the textarea,
        // then deal with this.
        add_comment_textarea.one('keyup', function() {

            var submitted = false;

            // If the add comment form is submitted, then remember that,
            // so the warning is not shown in that case.
            software_$('.add_comment_form').submit(function() {
                submitted = true;
                return true;
            });

            // When the visitor browses away from this page,
            // if the add comment form was not submitted,
            // and there is some text in the textarea, then show warning.
            software_$(window).on('beforeunload', function() {
                if (!submitted && add_comment_textarea.val()) {
                    return lang('WARNING: If you leave this page, then your content will NOT be added.') + ' (' + comment_label + ')';
                }
            });

        });

    },

    // Focuses a date field drawn by the date-and-time control on the box
    // people type in (pgFields.focus()), never on its hidden posted field;
    // the field itself while the control is not drawn.
    focus_date_field: function(field) {
        if (!field) {
            return;
        }

        if (window.pgFields) {
            window.pgFields.focus(field);
        } else {
            field.focus();
        }
    },

    // Setup add comment publish pick list functionality. The date and time
    // field carries data-pg-datetime: the date-and-time control draws it.
    // The script stands inside its form, so two forms on a page keep apart.
    init_add_comment_publish: function() {
        var form = software_$(document.currentScript || '#publish').closest('form');
        var publish = form.find('select[name="publish"]');
        var publish_schedule = form.find('.publish_schedule');

        // If the schedule option is selected by default when the page first loaded,
        // then show fields for it.
        if (publish.val() == 'schedule') {
            publish_schedule.fadeIn();
        } 

        // When the publish pick list is changed, then update fields.
        publish.change(function() {
            // If the schedule option is selected, then show fields for it.
            if (publish.val() == 'schedule') {
                publish_schedule.fadeIn();

                // Place the focus in the date & time box,
                // so that its calendar automatically appears.
                software.focus_date_field(publish_schedule.find('input[name="publish_date_and_time"]')[0]);

            // Otherwise the schedule option is not selected, so hide its fields.
            } else {
                publish_schedule.fadeOut();
            }
        });
    },

    // The add-comment form of a comments widget (widgets_comments.php), found
    // by its data attributes: the submit button is locked once the form is
    // sent, leaving the page with typed text asks first, and the publish
    // picker shows the date of a scheduled comment. The classic comment form
    // keeps init_add_comment() and init_add_comment_publish().
    init_comment_forms: function() {
        software_$('form[data-pg-comment-form]').each(function() {
            var form = software_$(this);

            if (form.data('pg-comment-init')) {
                return;
            }

            form.data('pg-comment-init', true);

            var submitted = false;
            var label = form.attr('data-pg-comment-label') || '';
            // A textarea or a one-line input: the server wires either.
            var message = form.find('[name="message"]');

            // A second press is held by pg_send_once.js. The button is not
            // disabled: a press without a connection sends nothing, and the
            // form is sent again once the connection is back.
            form.on('submit', function() {
                submitted = true;
            });

            // Once something is typed, leaving the page without sending it
            // asks first.
            message.one('keyup', function() {
                software_$(window).on('beforeunload', function() {
                    if (!submitted && message.val()) {
                        return lang('WARNING: If you leave this page, then your content will NOT be added.') + (label ? ' (' + label + ')' : '');
                    }
                });
            });

            form.find('[data-pg-comment-publish]').each(function() {
                var publish = software_$(this);
                var select = publish.find('[data-pg-comment-publish-select]');
                var schedule = publish.find('[data-pg-comment-publish-schedule]');
                var date = schedule.find('input[name="publish_date_and_time"]');

                // The hidden attribute rather than a fade: Bootstrap's
                // [hidden] { display: none !important } wins over an inline
                // style. The date and time field is drawn by the
                // date-and-time control (data-pg-datetime).
                var update = function(focus) {
                    var scheduled = (select.val() == 'schedule');

                    schedule.prop('hidden', !scheduled);

                    // Focused, the date & time box opens its calendar.
                    if (scheduled && focus) {
                        software.focus_date_field(date[0]);
                    }
                };

                update(false);

                select.on('change', function() {
                    update(true);
                });
            });

            // The star rating: every star up to the chosen one filled, the
            // rest in outline (pg_comments_rating_input_html()). Each radio's
            // label follows it and holds both stars.
            form.find('[data-pg-comment-stars]').each(function() {
                var stars = software_$(this);
                var radios = stars.find('input[name="rating"]');

                radios.on('change', function() {
                    var chosen = parseInt(radios.filter(':checked').val(), 10) || 0;

                    radios.each(function() {
                        var on = (parseInt(this.value, 10) <= chosen);
                        var label = software_$(this).next('label');

                        label.find('[data-pg-star-on]').toggleClass('d-none', !on);
                        label.find('[data-pg-star-off]').toggleClass('d-none', on);
                    });
                });
            });
        });
    },

    // The reply, cancel and share controls of a comments widget
    // (widgets_comments.php), found by their data attributes, links and
    // buttons alike. A reply link works without script too (?reply_to= fills
    // the form on the server); here it points the form's parent_id at the
    // comment, shows the "Replying to" box and focuses the message instead.
    // Cancel points the form at no comment. Share copies the comment's
    // permalink, or shows it to copy by hand. The watch form, the staff's
    // open-or-close form and the watcher list's forms lock their submit
    // buttons once sent.
    init_comment_actions: function() {
        if (software.comment_actions_ready) {
            return;
        }

        software.comment_actions_ready = true;

        // Point the comment form of the control's own widget at the comment
        // it answers ('0' for none): the nearest box around the control that
        // holds a comment form, so on a product page a Reply under a question
        // fills the questions form, not the reviews form above it. Returns
        // the form, or null when there is none (closed, or the visitor must
        // sign in): a link then goes where it points.
        var answer = function(control, id, name) {
            var scope = control.parents().has('form[data-pg-comment-form]').first();
            var form = scope.find('form[data-pg-comment-form]').first();

            if (!form.length) {
                return null;
            }

            form.find('input[name="parent_id"]').val(id);
            scope.find('[data-pg-comment-reply-to-name]').text(name);
            // The hidden attribute and d-none together: a display class such
            // as d-flex beats Bootstrap's [hidden], and d-none comes after it.
            scope.find('[data-pg-comment-replying]').prop('hidden', id === '0').toggleClass('d-none', id === '0');

            return form;
        };

        // A widget that opens the reply box under the comment answered
        // (data-pg-comment-reply-box="under") moves its one form there: into
        // the comment's reply place, else right after the comment. A hidden
        // marker keeps the form's own place, where Cancel ('0') puts it back.
        var move_form = function(form, id) {
            if (form.attr('data-pg-comment-reply-box') !== 'under') {
                return;
            }

            var home = form.data('pg-comment-home');

            if (!home) {
                home = software_$('<span hidden data-pg-comment-form-home></span>');
                form.before(home);
                form.data('pg-comment-home', home);
            }

            if (id === '0') {
                home.after(form);
                return;
            }

            var row = software_$(document.getElementById('c-' + id));

            if (!row.length) {
                return;
            }

            var place = row.find('[data-pg-comment-reply-place="' + id + '"]').first();

            if (place.length) {
                place.append(form);
            } else {
                row.after(form);
            }
        };

        software_$(document).on('click', '[data-pg-comment-reply]', function(event) {
            var control = software_$(this);
            var id = String(parseInt(control.attr('data-pg-comment-reply'), 10) || 0);
            var form = (id !== '0') ? answer(control, id, control.attr('data-pg-comment-reply-name') || '') : null;

            if (form) {
                event.preventDefault();
                move_form(form, id);
                form[0].scrollIntoView({block: 'center'});
                form.find('[name="message"]').focus();
            }
        });

        software_$(document).on('click', '[data-pg-comment-reply-cancel]', function(event) {
            var form = answer(software_$(this), '0', '');

            if (form) {
                event.preventDefault();
                move_form(form, '0');
            }
        });

        // A form that answers a comment as the page opens (a refused reply,
        // ?reply_to=) opens under it too.
        var under = document.querySelectorAll ? document.querySelectorAll('form[data-pg-comment-reply-box="under"]') : [];

        for (var u = 0; u < under.length; u++) {
            var under_form = software_$(under[u]);
            var under_id = String(parseInt(under_form.find('input[name="parent_id"]').val(), 10) || 0);

            if (under_id !== '0') {
                move_form(under_form, under_id);
            }
        }

        // A control that goes with its press takes the focus with it, and
        // the next Tab starts at the top of the page. The comment that
        // stands in for it takes the focus, without a scroll.
        var focus_comment = function(node) {
            if (!node) {
                return;
            }

            if (!node.hasAttribute('tabindex')) {
                node.setAttribute('tabindex', '-1');
            }

            node.focus({preventScroll: true});
        };

        // The comment drawn after `row` (its replies go with it), or before
        // it; without one, the box they stood in.
        var comment_beside = function(row) {
            var rows = document.querySelectorAll('[id^="c-"]');
            var before = null;

            for (var i = 0; i < rows.length; i++) {
                if (!/^c-\d+$/.test(rows[i].id) || row.contains(rows[i]) || !rows[i].getClientRects().length) {
                    continue;
                }

                if (row.compareDocumentPosition(rows[i]) & 4) {
                    return rows[i];
                }

                before = rows[i];
            }

            return before || row.parentNode;
        };

        // "View N more replies": the comment's closed replies are in the
        // page; the link draws the thread with them open where there is no
        // script.
        software_$(document).on('click', '[data-pg-comment-open-replies]', function(event) {
            var control = software_$(this);
            var id = String(parseInt(control.attr('data-pg-comment-open-replies'), 10) || 0);
            var rows = software_$('[data-pg-comment-closed="' + id + '"]');

            if ((id === '0') || !rows.length) {
                return;
            }

            event.preventDefault();

            var held = control.is(':focus');

            rows.prop('hidden', false).removeClass('d-none').removeAttr('data-pg-comment-closed');
            control.prop('hidden', true).addClass('d-none');

            if (held) {
                focus_comment(rows[0]);
            }
        });

        // "Show more comments": the next page's comments go under the list,
        // found by the rows that name it (data-pg-comment-list); the link
        // then leads to the page after, or goes on the last. A comment
        // already drawn (the thread grew meanwhile) is not drawn twice. The
        // focus goes from the link to the first of the new comments, which
        // stand above it. When the page cannot be read, the link is followed.
        software_$(document).on('click', '[data-pg-comments-more]', function(event) {
            var control = software_$(this);
            var list = control.attr('data-pg-comments-more') || '';
            var url = control.attr('href') || '';
            var selector = '[data-pg-comment-list="' + list + '"]';

            if (!/^[A-Za-z0-9_-]+$/.test(list) || !url || !window.fetch || !window.DOMParser || !software_$(selector).length) {
                return;
            }

            event.preventDefault();

            if (control.attr('aria-busy') === 'true') {
                return;
            }

            var answered = false;

            control.attr('aria-busy', 'true');

            window.fetch(url, {credentials: 'same-origin'}).then(function(response) {
                answered = true;

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.text();
            }).then(function(text) {
                var page = new DOMParser().parseFromString(text, 'text/html');
                var next = page.querySelector('[data-pg-comments-more="' + list + '"]');
                var last = software_$(selector).last();
                var held = control.is(':focus');
                var added = null;

                software_$(page.querySelectorAll(selector)).each(function() {
                    if (this.id && document.getElementById(this.id)) {
                        return;
                    }

                    var row = document.importNode(this, true);

                    last.after(row);
                    last = software_$(row);
                    added = added || row;
                });

                if (next) {
                    control.attr('href', next.getAttribute('href') || '').removeAttr('aria-busy');
                } else {
                    control.closest('.pg-comments-more').remove();
                    control.remove();
                }

                if (held) {
                    focus_comment(added || (next ? null : last[0]));
                }
            })['catch'](function() {
                follow(url, function() {
                    control.removeAttr('aria-busy');
                })(answered);
            });
        });

        software_$(document).on('click', '[data-pg-comment-share]', function(event) {
            var control = software_$(this);
            // A link element makes the address absolute.
            var link = document.createElement('a');

            link.href = control.attr('data-pg-comment-url') || control.attr('href') || '';

            var url = link.href;
            var ask = function() {
                window.prompt(control.attr('data-pg-comment-copy-prompt') || '', url);
            };

            event.preventDefault();

            var copy = function() {
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(url).then(function() {
                        var note = software_$('<span class="small ms-1" role="status"></span>').text(control.attr('data-pg-comment-copied') || '');

                        control.after(note);
                        setTimeout(function() {
                            note.remove();
                        }, 2000);
                    }, ask);
                } else {
                    ask();
                }
            };

            // The device's own share sheet where the browser has one; a
            // closed sheet (AbortError) is no error. Else the link is copied,
            // also where the sheet is refused: the browser inside an app
            // often has the function and never the permission.
            if (navigator.share) {
                navigator.share({title: document.title, url: url})['catch'](function(error) {
                    if (!error || error.name !== 'AbortError') {
                        copy();
                    }
                });
                return;
            }

            copy();
        });

        // A comment's time said as how long ago (data-pg-comment-time, its
        // moment in Unix seconds) is said again every minute in the words
        // the element carries, as pg_comments_widget_short_time() says it;
        // from a week on, the date it carries.
        var short_time = function(element) {
            var words = {};

            try {
                words = JSON.parse(element.getAttribute('data-pg-comment-time-words') || '{}') || {};
            } catch (error) {
                return;
            }

            var seconds = Math.max(0, Math.floor(Date.now() / 1000) - (parseInt(element.getAttribute('data-pg-comment-time'), 10) || 0));
            var say = function(key, n) {
                return String(words[key] || '').replace('{n}', String(n));
            };
            var text = (seconds < 60) ? say('now', 0)
                : (seconds < 3600) ? say('min', Math.floor(seconds / 60))
                    : (seconds < 86400) ? say('h', Math.floor(seconds / 3600))
                        : (seconds < 604800) ? say('d', Math.floor(seconds / 86400))
                            : (element.getAttribute('data-pg-comment-date') || '');

            if (text && (element.textContent !== text)) {
                element.textContent = text;
            }
        };

        if (document.querySelectorAll) {
            setInterval(function() {
                var times = document.querySelectorAll('[data-pg-comment-time]');

                for (var i = 0; i < times.length; i++) {
                    short_time(times[i]);
                }
            }, 60000);
        }

        // Likes (comment_like.php). A member's like control sits in a small
        // form that names its comment: a button sends it without script, a
        // link only through here. The script posts it and shows the control
        // pressed or not, then draws the comment again from its own address,
        // which brings the count and every part the design shows by it. A
        // post that is refused or fails is sent the plain way, whose answer
        // says why. A comment that holds the moved comment form is not drawn
        // again, so a reply being written stays.
        // failed(answered) is called when the comment could not be read.
        var redraw_comment = function(id, url, focus, failed) {
            var answered = false;
            var row = document.getElementById('c-' + id);

            if (!url || !row || !window.DOMParser || row.querySelector('form[data-pg-comment-form]')) {
                return;
            }

            window.fetch(url, {credentials: 'same-origin'}).then(function(response) {
                answered = true;

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.text();
            }).then(function(text) {
                var fresh = new DOMParser().parseFromString(text, 'text/html').getElementById('c-' + id);
                var now = document.getElementById('c-' + id);

                // Another page instead of the thread: the sign-in, say.
                if (!fresh) {
                    throw new Error('missing');
                }

                if (!fresh || !now || now.querySelector('form[data-pg-comment-form]')) {
                    return;
                }

                var node = document.importNode(fresh, true);
                var focused = now.contains(document.activeElement);

                // The comment keeps what the page made of it: open, and in
                // the list that grows.
                if (!now.hidden) {
                    node.removeAttribute('hidden');
                    node.removeAttribute('data-pg-comment-closed');
                    node.classList.remove('d-none');
                }

                if (now.hasAttribute('data-pg-comment-list')) {
                    node.setAttribute('data-pg-comment-list', now.getAttribute('data-pg-comment-list'));
                }

                now.parentNode.replaceChild(node, now);

                var control = node.querySelector(focus || '[data-pg-comment-like]');

                if ((focus || focused) && control) {
                    control.focus();
                }
            })['catch'](function() {
                if (failed) {
                    failed(answered);
                }
            });
        };

        // A request without an answer: go() is the plain way, but without a
        // connection the browser's own error page would take the place of
        // this one and of what was typed. pg_send_once.js finds that out
        // and says it, and stay() makes the control ready again.
        var no_answer = function(answered, stay, go) {
            if (answered || (typeof window.CustomEvent !== 'function')
                || window.dispatchEvent(new CustomEvent('pg-send-lost', {cancelable: true, detail: {stay: stay, go: go}}))) {
                go();
            }
        };

        var follow = function(url, stay) {
            return function(answered) {
                no_answer(answered, stay || function() {}, function() {
                    window.location.href = url;
                });
            };
        };

        // true when the script takes the like (or one is on its way).
        var like_comment = function(form) {
            var id = String(parseInt(form.attr('data-pg-comment-like-form'), 10) || 0);

            if ((id === '0') || !window.fetch || !window.FormData) {
                return false;
            }

            if (form.attr('aria-busy') === 'true') {
                return true;
            }

            var answered = false;
            var release = function() {
                form.removeAttr('aria-busy');
            };

            form.attr('aria-busy', 'true');

            window.fetch(form.attr('action') || '', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: new FormData(form[0])
            }).then(function(response) {
                answered = true;

                return response.json().then(function(data) {
                    if (!response.ok || !data || data.error) {
                        throw new Error('refused');
                    }

                    return data;
                });
            }).then(function(data) {
                var liked = (data.liked === true);

                release();
                form.find('input[name="action"]').val(liked ? 'unlike' : 'like');
                form.find('[data-pg-comment-like]').attr('aria-pressed', liked ? 'true' : 'false').toggleClass('pg-comment-liked', liked);
                redraw_comment(id, form.attr('data-pg-comment-url') || '');
            })['catch'](function() {
                no_answer(answered, release, function() {
                    release();
                    HTMLFormElement.prototype.submit.call(form[0]);
                });
            });

            return true;
        };

        software_$(document).on('submit', 'form[data-pg-comment-like-form]', function(event) {
            if (like_comment(software_$(this))) {
                event.preventDefault();
            }
        });

        software_$(document).on('click', 'form[data-pg-comment-like-form] a[data-pg-comment-like]', function(event) {
            var form = software_$(this).closest('form');

            event.preventDefault();

            if (!like_comment(form)) {
                HTMLFormElement.prototype.submit.call(form[0]);
            }
        });

        // The writer's own Edit and Delete (comment_own.php). Edit and Delete
        // lead to the thread with the comment's edit form, or its "Delete
        // this comment?", in place of its words: the script draws that
        // comment from there in place. The form is posted in place too: an
        // edit draws the comment again from its own address, a delete takes
        // it off the page; Cancel draws it as it was. A post that is refused
        // or fails is sent the plain way, whose answer says why.
        software_$(document).on('click', '[data-pg-comment-edit], [data-pg-comment-delete]', function(event) {
            var control = software_$(this);
            var edit = control.is('[data-pg-comment-edit]');
            var id = String(parseInt(control.attr(edit ? 'data-pg-comment-edit' : 'data-pg-comment-delete'), 10) || 0);
            var url = control.attr('data-pg-comment-own-url') || '';

            if ((id === '0') || !url || !window.fetch || !window.DOMParser) {
                return;
            }

            event.preventDefault();
            redraw_comment(id, url, edit ? 'form[data-pg-comment-own-form] textarea' : 'form[data-pg-comment-own-form] button[type="submit"]', follow(control.attr('href') || url));
        });

        software_$(document).on('click', 'form[data-pg-comment-own-form] a[data-pg-comment-own-cancel]', function(event) {
            var form = software_$(this).closest('form');
            var url = form.attr('data-pg-comment-url') || '';

            if (!url || !window.fetch || !window.DOMParser) {
                return;
            }

            event.preventDefault();
            redraw_comment(String(parseInt(form.attr('data-pg-comment-own-form'), 10) || 0), url, '[data-pg-comment-edit], [data-pg-comment-delete]', follow(software_$(this).attr('href') || url));
        });

        software_$(document).on('submit', 'form[data-pg-comment-own-form]', function(event) {
            var form = software_$(this);
            var id = String(parseInt(form.attr('data-pg-comment-own-form'), 10) || 0);

            if ((id === '0') || !window.fetch || !window.FormData) {
                return;
            }

            event.preventDefault();

            if (form.attr('aria-busy') === 'true') {
                return;
            }

            // Read before the button is disabled: that takes its focus.
            var held = form[0].contains(document.activeElement);

            var answered = false;
            var release = function() {
                form.removeAttr('aria-busy').find(submits).prop('disabled', false);
            };

            form.attr('aria-busy', 'true').find(submits).prop('disabled', true);

            window.fetch(form.attr('action') || '', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: new FormData(form[0])
            }).then(function(response) {
                answered = true;

                return response.json().then(function(data) {
                    if (!response.ok || !data || data.error) {
                        throw new Error('refused');
                    }

                    return data;
                });
            }).then(function(data) {
                var row = document.getElementById('c-' + id);

                if (data.deleted === true) {
                    if (row) {
                        var beside = held ? comment_beside(row) : null;

                        row.parentNode.removeChild(row);
                        focus_comment(beside);
                    }

                    return;
                }

                // Saved: only the comment's new words are missing.
                redraw_comment(id, form.attr('data-pg-comment-url') || '', '[data-pg-comment-edit]', function(answered) {
                    release();
                    follow(form.attr('data-pg-comment-url') || '')(answered);
                });
            })['catch'](function() {
                no_answer(answered, release, function() {
                    release();
                    HTMLFormElement.prototype.submit.call(form[0]);
                });
            });
        });

        // The small forms, found by the ids and the class the server writes
        // on them ("_form2" ends the ids of a page's second thread). A second click while the first post is on its way would
        // send the same change again, and add_or_remove_watcher.php answers
        // a repeated watch or unwatch with an error page. The handlers read
        // hidden inputs only, so a disabled button loses nothing.
        var small_forms = 'form#software_watcher, form#software_allow_or_disallow_new_comments, form[id^="software_watcher_form"], form[id^="software_allow_or_disallow_new_comments_form"], .pg-comment-watchers form';
        var submits = 'button[type="submit"], input[type="submit"]';

        software_$(document).on('submit', small_forms, function() {
            software_$(this).find(submits).prop('disabled', true);
        });

        // A page the browser restores from its back/forward cache (the
        // error page's "Go back") would keep these buttons locked.
        software_$(window).on('pageshow', function(event) {
            if (event.originalEvent && event.originalEvent.persisted) {
                software_$(small_forms).find(submits).prop('disabled', false);
            }
        });
    },

    init_auto_dialogs: function(properties) {
        var auto_dialogs = properties.auto_dialogs;
        var preview = properties.preview;

        // Where a pop-up's events are counted (page_view.php); a preview
        // prints none.
        software.auto_dialog_count_url = properties.count_url || '';

        // If this page is in an iframe, then it is likely that we don't
        // want to open auto dialogs for it, so return false.
        // For example, we don't want auto dialogs to appear in other auto dialogs.

        function in_iframe () {
            try {
                return window.self !== window.top;
            } catch (e) {
                return true;
            }
        }

        if (in_iframe()) {
            return false;
        }

        var now = Math.floor(Date.now() / 1000);

        // The visit starts on its first page: the page prints this call on
        // every page while a dialog is enabled, so the start is kept even
        // where no dialog belongs. sessionStorage lives as long as the tab's
        // visit; where it is refused, the visit starts on each page.
        var visit_start = now;

        if (!preview) {
            try {
                visit_start = parseInt(window.sessionStorage.getItem('pg_visit_start'), 10);

                if (!(visit_start > 0) || (visit_start > now)) {
                    visit_start = now;
                    window.sessionStorage.setItem('pg_visit_start', String(now));
                }
            } catch (e) {
                visit_start = now;
            }
        }

        // If there is a class in the body tag that says to disable auto dialogs,
        // then abort and don't show auto dialogs on this page.
        if (software_$('body').hasClass('disable_auto_dialogs')) {
            return false;
        };

        // With the cookie notice on, no dialog opens before the visitor has
        // answered it: the dialogs start on pg:consent, which pg_consent.js
        // sends on each page that has a stored answer and after each answer.
        // The dialogs remember what was shown in a cookie only with
        // marketing allowed or the notice off. A preview opens at once.
        var notice = document.getElementById('pg-cc');

        if (preview || !notice) {
            software.start_auto_dialogs(auto_dialogs, preview, visit_start, true);
            return true;
        }

        var started = false;

        function begin(choices) {
            if (!started) {
                started = true;
                software.start_auto_dialogs(auto_dialogs, false, visit_start, !!(choices && choices.marketing));
            }
        }

        document.addEventListener('pg:consent', function(event) {
            begin(event.detail);
        });

        // pg_consent.js is deferred, so it normally runs after this; if it
        // ran first, the answer it read is in its cookie ("1.a1.m0").
        if (notice.getAttribute('data-ready')) {
            var card = document.getElementById('pg-cc-card');
            var answer = software.read_cookie('pg_consent');

            if (answer && card && card.hidden) {
                begin({marketing: /(^|\.)m1(\.|$)/.test(answer)});
            }
        }

        return true;
    },

    // Opens the auto dialogs the visitor has not seen too recently, each
    // after its delay counted from the visit's start. With remember, what
    // was shown is kept in the pg_popup cookie for a year and a recurring
    // dialog opens again after its hours; without it, in sessionStorage,
    // so each dialog opens once a visit.
    start_auto_dialogs: function(auto_dialogs, preview, visit_start, remember) {
        var visit_length = preview ? 0 : (Math.floor(Date.now() / 1000) - visit_start);
        var memory = software.popup_memory(remember);

        software_$.each(auto_dialogs, function(index, auto_dialog) {
            // If there is a class in the body tag that says to specifically disable
            // this auto dialog then don't do anything for this auto dialog and skip to the next one.
            if (software_$('body').hasClass('disable_auto_dialog_' + auto_dialog.id)) {
                return true;
            };

            if (!preview) {
                var last = memory.last(auto_dialog.id);
                var frequency = parseInt(auto_dialog.frequency, 10) || 0;

                if (last && !(remember && frequency && ((Math.floor(Date.now() / 1000) - last) >= (frequency * 3600)))) {
                    return true;
                }
            }

            // When it opens: after the delay (the default), when the page is
            // scrolled open_scroll percent, or when the pointer leaves the
            // window towards the browser's bar. A touch screen has no pointer
            // to leave with, so there it opens after the delay. A preview
            // opens at once.
            var open_on = preview ? 'delay' : auto_dialog.open_on;

            if ((open_on === 'leave') && software.is_touch_screen()) {
                open_on = 'delay';
            }

            var shown = false;

            function show() {
                if (shown) {
                    return;
                }

                shown = true;
                software.show_auto_dialog(auto_dialog, preview, memory);
            }

            if (open_on === 'scroll') {
                software.when_scrolled(parseInt(auto_dialog.open_scroll, 10) || 50, show);

                return true;
            }

            if (open_on === 'leave') {
                software.when_leaving(show);

                return true;
            }

            // A preview opens at once; otherwise the delay counts from the
            // visit's start, and an immediate dialog still waits a second,
            // as the dialog has always done.
            var delay = preview ? 0 : (auto_dialog.delay - visit_length);

            if (delay <= 0) {
                delay = 1;
            }

            setTimeout(show, delay * 1000);
        });
    },

    // The address an auto dialog frames: a page of this site gets pg_popup=1,
    // so get_page.php counts no visit or page view for the framed draw
    // (pg_request_is_popup_frame()); the pop-up's own counts say it was seen.
    // Another site's address, or one the browser cannot read, is unchanged.
    popup_frame_url: function(address) {
        var url;

        try {
            url = new URL(address, window.location.href);
        } catch (e) {
            return address;
        }

        if (url.origin !== window.location.origin) {
            return address;
        }

        url.searchParams.set('pg_popup', '1');

        return url.href;
    },

    // Opens one auto dialog: centred over the page, which waits, or as a
    // bar at the top or bottom or a card in the corner beside a page that
    // stays usable; then remembers that this visitor saw it.
    show_auto_dialog: function(auto_dialog, preview, memory) {
        var dialog = {url: software.popup_frame_url(auto_dialog.url)};

        // A designed pop-up: its shared component was drawn once into a
        // <template> at the body's end (pg_auto_dialog_templates()); a copy
        // goes into the dialog, so its form, bindings and offer code work as
        // on the page.
        if (auto_dialog.content === 'component') {
            var template = document.getElementById('pg-popup-' + auto_dialog.id);

            if (!template || !template.content) {
                return;
            }

            dialog = {content: document.importNode(template.content, true)};
        }

        var width = parseInt(auto_dialog.width);

        if (width) {
            dialog.width = width;
        }

        var height = parseInt(auto_dialog.height);

        if (height) {
            dialog.height = height;
        }

        // Add classes for both a general auto dialog and for this specific
        // auto dialog id so that this auto dialog can be targeted for styling.
        dialog.class_name = 'auto_dialog auto_dialog_' + auto_dialog.id;

        var place = auto_dialog.place;

        if (['top', 'bottom', 'corner'].indexOf(place) !== -1) {
            dialog.place = place;
            dialog.modal = false;
        }

        // Remembered and counted once it is on the screen, never for a
        // preview. open_dialog() calls opened then, also for a centred
        // dialog that first waited for the cookie notice's answer (its
        // return value is then only true), so that one is remembered too
        // and does not open again on the next page.
        if (!preview) {
            dialog.opened = function(opened) {
                memory.mark(auto_dialog.id, 's');
                software.count_auto_dialog(auto_dialog, 'shown');

                opened.addEventListener('close', function() {
                    memory.mark(auto_dialog.id, 'c');
                    software.count_auto_dialog(auto_dialog, 'closed');
                });

                // A designed pop-up is taken up by a press on its marked
                // action (data-pg-popup-take) or a form sent inside it.
                if (dialog.content) {
                    opened.addEventListener('click', function(event) {
                        if (event.target && event.target.closest && event.target.closest('[data-pg-popup-take]')) {
                            software.count_auto_dialog(auto_dialog, 'taken');
                        }
                    });

                    opened.addEventListener('submit', function() {
                        software.count_auto_dialog(auto_dialog, 'taken');
                    });
                }
            };
        }

        software.open_dialog(dialog);
    },

    // Whether this visitor's answer leaves an anonymous count standing, the
    // twin of pg_consent_statistics_not_refused() (includes/fn/consent.php):
    // always with the cookie notice off; with it on unless statistics were
    // refused (a0 in the pg_consent cookie, "1.a0.m0", which closing the
    // notice writes too). Not answered yet, or a value it cannot read, is
    // not a refusal. Counts that keep nothing about a visitor ask this; a
    // cookie or a held script never does (that needs a yes).
    statistics_not_refused: function() {
        return software.statistics_not_refused_by(!!document.getElementById('pg-cc'), software.read_cookie('pg_consent'));
    },

    // The rule of statistics_not_refused() for the notice on or off and a
    // pg_consent value, as pg_consent_statistics_not_refused_by() reads it
    // through pg_consent_parse(): version 1 first, the last "a" part wins.
    // Pure.
    statistics_not_refused_by: function(enabled, raw) {
        if (!enabled) {
            return true;
        }

        var parts = String(raw || '').split('.');

        if (parts.shift() !== '1') {
            return true;
        }

        var refused = false;

        for (var i = 0; i < parts.length; i++) {
            var match = /^([a-z])([01])$/.exec(parts[i]);

            if (match && (match[1] === 'a')) {
                refused = (match[2] === '0');
            }
        }

        return !refused;
    },

    // Counts one event of a pop-up (shown, closed, taken) with the day
    // signature its page printed: once per pop-up, event and page load,
    // unless the visitor refused statistics; none for a preview, which carries
    // no signature. A press on a pop-up's marked action or a form sent inside
    // it counts taken; an address pop-up knows shown and closed only.
    count_auto_dialog: function(auto_dialog, event) {
        var url = software.auto_dialog_count_url;

        if (!url || !auto_dialog || !auto_dialog.sign || !software.statistics_not_refused()) {
            return false;
        }

        var counted = software.auto_dialog_counted || (software.auto_dialog_counted = {});
        var key = auto_dialog.id + ':' + event;

        if (counted[key]) {
            return false;
        }

        counted[key] = true;

        var data = new FormData();

        data.append('ad', String(auto_dialog.id));
        data.append('ae', event);
        data.append('as', auto_dialog.sign);

        try {
            if (navigator.sendBeacon && navigator.sendBeacon(url, data)) {
                return true;
            }
        } catch (e) {}

        try {
            fetch(url, {method: 'POST', body: data, keepalive: true, credentials: 'same-origin'}).catch(function() {});
        } catch (e) {}

        return true;
    },

    // Safari on an iPhone or iPad zooms the page in when a field drawn under
    // 16px takes the focus, and leaves it zoomed. Such a field is drawn at
    // 16px there, and larger on a page whose viewport starts below 1, where
    // everything is drawn smaller. A size the site marks !important stays. A
    // page not laid out for the phone's width keeps its sizes: the zoom is
    // what makes its fields readable. A field a script adds later is seen
    // when the finger lands on it, before it takes the focus.
    keep_fields_from_zooming: function() {
        var agent = navigator.userAgent;

        if (!/iPhone|iPad|iPod/.test(agent) && !((navigator.platform === 'MacIntel') && (navigator.maxTouchPoints > 1))) {
            return;
        }

        var viewport = document.querySelector('meta[name="viewport"]');
        var content = viewport ? String(viewport.getAttribute('content')) : '';

        if (content.indexOf('device-width') === -1) {
            return;
        }

        var scale = /initial-scale\s*=\s*([\d.]+)/.exec(content);
        var least = 16 / Math.min(1, (scale && parseFloat(scale[1])) || 1);
        var page_width = window.innerWidth;
        var enlarged = [];

        // With the fields' transitions off, so that a size read is not one on
        // its way and a size set is there when the field takes the focus.
        function at_once(fields, work) {
            var transitions = fields.map(function(field) {
                var transition = field.style.transition;
                field.style.transition = 'none';
                return transition;
            });

            work();

            fields.forEach(function(field, index) {
                size(field);
                field.style.transition = transitions[index];
            });
        }

        function size(field) {
            return parseFloat(window.getComputedStyle(field).fontSize);
        }

        function enlarge(field) {
            if (/^(hidden|checkbox|radio|submit|button|reset|image|file|range|color)$/.test(field.type) || field.style.getPropertyPriority('font-size') || (size(field) >= least)) {
                return;
            }

            // One that a rule marked !important keeps small comes here again.
            if (!enlarged.some(function(one) { return one.field === field; })) {
                enlarged.push({field: field, own: field.style.fontSize});
            }

            field.style.fontSize = least + 'px';
        }

        // The fields go back to the site's own sizes and are measured again:
        // a turned phone can bring other ones.
        function enlarge_all() {
            var fields = Array.prototype.slice.call(document.querySelectorAll('input, select, textarea'));

            at_once(fields, function() {
                enlarged.forEach(function(one) {
                    one.field.style.fontSize = one.own;
                });

                enlarged = [];
                fields.forEach(enlarge);
            });
        }

        enlarge_all();

        document.addEventListener('touchstart', function(event) {
            if (event.target.matches && event.target.matches('input, select, textarea')) {
                at_once([event.target], function() {
                    enlarge(event.target);
                });
            }
        }, {capture: true, passive: true});

        window.addEventListener('resize', function() {
            if (window.innerWidth !== page_width) {
                page_width = window.innerWidth;
                enlarge_all();
            }
        });
    },

    // Whether the screen is touched rather than pointed at: no pointer
    // there can leave the window.
    is_touch_screen: function() {
        if (software_device_type == 'mobile') {
            return true;
        }

        try {
            return window.matchMedia('(hover: none)').matches;
        } catch (e) {
            return false;
        }
    },

    // Calls back once the page is scrolled share percent of the way down
    // (1 to 100). A page too short to scroll counts as read through, so
    // there it calls back a second after it has loaded: before its images
    // load, a page they give its length reads as too short.
    when_scrolled: function(share, callback) {
        var done = false;

        function reached() {
            var doc = document.documentElement;
            var room = Math.max(doc.scrollHeight, document.body ? document.body.scrollHeight : 0) - window.innerHeight;
            var top = window.pageYOffset || doc.scrollTop || 0;

            return (room <= 0) || ((top / room * 100) >= share);
        }

        function fire() {
            if (!done) {
                done = true;
                window.removeEventListener('scroll', check);
                callback();
            }
        }

        function check() {
            if (reached()) {
                fire();
            }
        }

        function loaded() {
            window.removeEventListener('load', loaded);
            setTimeout(check, 1000);
        }

        window.addEventListener('scroll', check, {passive: true});

        if (document.readyState === 'complete') {
            loaded();
        } else {
            window.addEventListener('load', loaded);
        }
    },

    // Calls back once the pointer leaves the window through its top edge,
    // towards the tabs and the address bar.
    when_leaving: function(callback) {
        function left(event) {
            if (!event.relatedTarget && (event.clientY <= 0)) {
                document.removeEventListener('mouseout', left);
                callback();
            }
        }

        document.addEventListener('mouseout', left);
    },

    // The auto dialogs' memory: per dialog id, when it was last shown and
    // its state (s shown, c closed), as "id:time:state" joined by "|". With
    // remember it is the pg_popup cookie (a year; PG_POPUP_COOKIE, in the
    // cookie notice's marketing row), and the per-row cookie written before
    // (software[auto_dialog_<id>]) still gives a dialog's last time;
    // without it, sessionStorage, for this visit only.
    popup_memory: function(remember) {
        var name = 'pg_popup';

        function load() {
            var value = '';

            if (remember) {
                value = software.read_cookie(name);
            } else {
                try {
                    value = window.sessionStorage.getItem(name) || '';
                } catch (e) {
                    value = '';
                }
            }

            var entries = {};

            software_$.each(String(value).split('|'), function(index, part) {
                var bits = part.split(':');
                var id = parseInt(bits[0], 10);

                if (id > 0) {
                    entries[id] = {at: parseInt(bits[1], 10) || 0, state: bits[2] || 's'};
                }
            });

            return entries;
        }

        function save(entries) {
            var parts = [];

            for (var id in entries) {
                if (entries.hasOwnProperty(id)) {
                    parts.push(id + ':' + entries[id].at + ':' + entries[id].state);
                }
            }

            if (remember) {
                document.cookie = name + '=' + parts.join('|') + '; Max-Age=31536000; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
            } else {
                try {
                    window.sessionStorage.setItem(name, parts.join('|'));
                } catch (e) {}
            }
        }

        return {
            last: function(id) {
                var entry = load()[id];
                var at = entry ? entry.at : 0;

                if (remember) {
                    var old = parseInt(software.read_cookie('software[auto_dialog_' + id + ']') || software.read_cookie('software%5Bauto_dialog_' + id + '%5D'), 10) || 0;

                    if (old > at) {
                        at = old;
                    }
                }

                return at;
            },

            mark: function(id, state) {
                var entries = load();
                var at = Math.floor(Date.now() / 1000);

                if ((state !== 's') && entries[id]) {
                    at = entries[id].at;
                }

                entries[id] = {at: at, state: state};
                save(entries);
            }
        };
    },

    // A cookie's value by its exact name, '' when the browser has none.
    read_cookie: function(name) {
        var pairs = document.cookie ? document.cookie.split(';') : [];

        for (var i = 0; i < pairs.length; i++) {
            var pair = pairs[i].replace(/^\s+/, '');
            var at = pair.indexOf('=');

            if ((at > 0) && (pair.slice(0, at) === name)) {
                return pair.slice(at + 1);
            }
        }

        return '';
    },

    // Used by express order to allow visitor to copy shipping info to billing info

    init_billing_same_as_shipping: function(properties) {

        var id = properties.id;

        software_$('#billing_same_as_shipping').change(function () {

            if (!this.checked) {
                return;
            }

            software_$('[name=billing_salutation]').val(
                software_$('[name=shipping_' + id + '_salutation]').val());

            software_$('[name=billing_first_name]').val(
                software_$('[name=shipping_' + id + '_first_name]').val());

            software_$('[name=billing_last_name]').val(
                software_$('[name=shipping_' + id + '_last_name]').val());

            software_$('[name=billing_company]').val(
                software_$('[name=shipping_' + id + '_company]').val());

            software_$('[name=billing_address_1]').val(
                software_$('[name=shipping_' + id + '_address_1]').val());

            software_$('[name=billing_address_2]').val(
                software_$('[name=shipping_' + id + '_address_2]').val());

            software_$('[name=billing_city]').val(
                software_$('[name=shipping_' + id + '_city]').val());

            software_$('[name=billing_country]').val(
                software_$('[name=shipping_' + id + '_country]').val());

            // Trigger change event for country field so that separate functions will run that
            // will decide if state field needs to be a pick list or text box
            software_$('[name=billing_country]').trigger('change');

            software_$('[name=billing_state]').val(
                software_$('[name=shipping_' + id + '_state]').val());

            software_$('[name=billing_zip_code]').val(
                software_$('[name=shipping_' + id + '_zip_code]').val());

            software_$('[name=billing_phone_number]').val(
                software_$('[name=shipping_' + id + '_phone_number]').val());
        });

    },

    // The value of the state pick list's option that a filled state names, by its
    // code or its name (case and accents ignored; either name of a state named in
    // two scripts, as pg_state_name_is() finds it), or '' when none does.

    state_option: function(list, state) {

        var fold = function(text) {
            return String(text || '').replace(/[\u0130I\u0131]/g, 'i').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        };

        var named = function(text) {
            var names = /^([^A-Za-z]+) \((.+)\)$/.exec(text) || [];

            return [text, names[1], names[2]].map(fold).indexOf(fold(state)) !== -1;
        };

        var options = software_$.makeArray(list.options);

        var found = software_$.grep(options, function(option) {
            return option.value === state;
        })[0] || software_$.grep(options, function(option) {
            return state && (named(option.text) || fold(option.value) === fold(state));
        })[0];

        return found ? found.value : '';
    },

    // Deals with updating state field pick list options or text box field when a country is
    // selected based on whether country has states or not.  It also updates zip code to be required
    // or not based on the country.

    init_country: function(properties) {

        var country_id = properties.country_id;
        var state_text_box_id = properties.state_text_box_id;
        var state_pick_list_id = properties.state_pick_list_id;
        var zip_code_id = properties.zip_code_id;
        
        var countries = software.countries;

        var first_time = true;

        var country_pick_list = software_$('#' + country_id);
        var state_text_box_label = software_$('label[for="' + state_text_box_id + '"]');
        var state_text_box = software_$('#' + state_text_box_id);
        var state_pick_list_label = software_$('label[for="' + state_pick_list_id + '"]');
        var state_pick_list = software_$('#' + state_pick_list_id);
        var state_field_name = state_text_box.attr('name');
        var zip_code_text_box = software_$('#' + zip_code_id);
        var zip_code_required = software_$('#' + zip_code_id + '_required');
        var address_labels = properties.address_labels ? software.address_labels(properties) : null;

        var previous_country = country_pick_list.val();
        var state_typed_at = 0;

        // A state the browser or a password manager writes into the text box
        // after the pick list took over is chosen in the pick list.
        state_text_box.on('input change', function(event) {

            if (event.type == 'input') {
                state_typed_at = Date.now();
            }

            if (state_pick_list.attr('name') && state_text_box.val()) {
                var filled = software.state_option(state_pick_list[0], state_text_box.val());

                if (filled !== '' && filled !== state_pick_list.val()) {
                    state_pick_list.val(filled).trigger('change');
                }
            }
        });

        // When the user changes the country pick list, then update state and zip code.
        country_pick_list.change(function() {

            var selected_country = country_pick_list.val();
            var uses_pick_list = !first_time && !!state_pick_list.attr('name');
            var state = '';

            // A state filled together with the country (within a second before
            // it, or while no country was selected) is kept; a state of the
            // country left behind is not.
            if (first_time || selected_country === previous_country) {
                state = (uses_pick_list ? state_pick_list : state_text_box).val();
            } else if (!uses_pick_list && (!previous_country || Date.now() - state_typed_at < 1000)) {
                state = state_text_box.val();
            }

            previous_country = selected_country;

            // If a country has been selected and the selected country has states,
            // then show pick list for the state.
            if (selected_country && countries[selected_country].states) {

                state_pick_list.empty();

                state_pick_list.append('<option value=""></option>');

                // Loop through the states in order to add them to the pick list.
                software_$.each(countries[selected_country].states, function(index, state) {
                    state_pick_list.append('<option value="' + software.h(state.code) + '">' + software.h(state.name) + '</option>');
                });

                state_pick_list.val(software.state_option(state_pick_list[0], state));

                // Update the field names so that the correct value will be submitted.
                state_text_box.attr('name', '');
                state_pick_list.attr('name', state_field_name);

                // If the country is required, then require the state.
                if (country_pick_list.attr('required')) {
                    state_pick_list.attr('required', true);
                }

                // At once, not faded: a browser that fills the address fills the
                // control the country brought only while it can be seen.
                state_text_box_label.hide();
                state_pick_list_label.show();
                state_text_box.hide();
                state_pick_list.show();

            // Otherwise the selected country does not have states, so show text box field.
            } else {

                if (!first_time) {
                    state_text_box.val(state);
                }

                // Update the field names so that the correct value will be submitted.
                state_text_box.attr('name', state_field_name);
                state_pick_list.attr('name', '');

                state_pick_list.attr('required', false);

                state_pick_list_label.hide();
                state_text_box_label.show();
                state_pick_list.hide();
                state_text_box.show();
            }

            // If the country is required and the visitor has selected a country and the country
            // requires a zip, then make zip code field required and fade in required content
            // (e.g. asterisk).
            if (
                country_pick_list.attr('required')
                && selected_country
                && countries[selected_country].zip == 1
            ) {
                zip_code_text_box.attr('required', true);
                zip_code_required.fadeIn();

            // Otherwise make field optional and fade out required content.
            } else {
                zip_code_text_box.attr('required', false);
                zip_code_required.fadeOut();
            }

            if (address_labels) {
                address_labels(selected_country);
            }

            first_time = false;
            
        });

        // Trigger a change event so the fields will be updated during initial page load.
        country_pick_list.trigger('change');
    },

    // The city, state and zip labels of an address form take the country's
    // words: İlçe and İl for Turkey, County and Postcode for the United
    // Kingdom, City and State / Province elsewhere
    // (pg_address_labels_init_props()). Only a label holding a default word
    // swaps, with its spacing and asterisk kept; a layout's own words stay.
    // Returns the function init_country() calls with the picked country.
    address_labels: function(properties) {

        var config = properties.address_labels;
        var items = [];

        var key = function(text) {
            return software_$.trim(String(text).replace(/[*:]/g, '').replace(/\s*\/\s*/g, '/').replace(/\s+/g, ' ')).toLowerCase();
        };

        var add = function(id, slot) {
            var defaults = software_$.map(config.words[slot].defaults, key);

            if (!id) {
                return;
            }

            software_$('label[for="' + id + '"]').each(function() {
                var node = this.firstChild;
                var match = (node && node.nodeType === 3) ? /^(\s*)([\s\S]*?)(\s*\*?\s*:?\s*)$/.exec(node.nodeValue) : null;

                if (match && match[2] !== '' && software_$.inArray(key(match[2]), defaults) !== -1) {
                    items.push({node: node, before: match[1], own: match[2], after: match[3], slot: slot});
                }
            });
        };

        add(properties.city_id, 'city');
        add(properties.state_text_box_id, 'state');
        add(properties.state_pick_list_id, 'state');
        add(properties.zip_code_id, 'zip');

        return function(country) {
            var form = software_$.inArray(country, config.codes) !== -1 ? 'tr' : (software_$.inArray(country, ['GB', 'JE', 'GG', 'IM']) !== -1 ? 'gb' : 'other');

            software_$.each(items, function(index, item) {
                item.node.nodeValue = item.before + (config.words[item.slot][form] || item.own) + item.after;
            });
        };
    },

    // Updates the currency pick list so that it automatically submits
    // the update currency form when the pick list is changed.

    init_currency: function() {
        software_$('#currency_id').change(function() {
            this.form.submit();
        });
    },

    // Setup a custom arrival date field that appears on a shipping address & arrival page.
    // The date field carries data-pg-date, or is bound by its id
    // (pg_site_datetime_bind()): the date-and-time control draws it.
    init_custom_arrival_date: function(properties) {

        var radio_field_id = properties.radio_field_id;
        var date_field_id = properties.date_field_id;

        // When the radio button for this arrival date is selected,
        // then place the focus in the custom arrival date field,
        // so that its calendar automatically appears.
        software_$('#' + radio_field_id).click(function() {
            if (this.checked) {
                software.focus_date_field(document.getElementById(date_field_id));
            }
        });

        // When the custom date field value is changed,
        // then, if the field contains something, select the radio button
        // for this arrival date, because the visitor might forget to select it.
        // The checked property, not the attribute: a radio the visitor has
        // clicked no longer follows its attribute.
        software_$('#' + date_field_id).change(function() {
            if (software_$.trim(software_$(this).val()).length != 0) {
                software_$('#' + radio_field_id).prop('checked', true);
            }
        });
    },

    // A pop-up menu opens its sub-items on hover. A finger has none: the tap
    // that was to show them followed the item's own link. The first tap on an
    // item whose sub-items are closed only opens them, the next one follows
    // the link, and a touch outside the item closes them. open(link) and
    // close(link) do the opening and closing. Heard on the way down: a
    // design's own script may stop a menu item's click on its way up.
    open_sub_items_by_touch: function(root, open, close) {
        if (root.pg_sub_items_by_touch) {
            return;
        }

        root.pg_sub_items_by_touch = true;

        var opening = null;
        var opened = [];

        document.addEventListener('touchstart', function(event) {
            opened = opened.filter(function(link) {
                if (link.parentNode.contains(event.target)) {
                    return true;
                }

                close(link);

                return false;
            });
        }, {capture: true, passive: true});

        root.addEventListener('touchstart', function(event) {
            var link = event.target.closest('a');

            opening = null;

            if (!link || link.classList.contains('software_pinegrap_inline_edit_button')) {
                return;
            }

            Array.prototype.forEach.call(link.parentNode.children, function(child) {
                if ((child.nodeName === 'UL') && !child.getClientRects().length) {
                    opening = link;
                }
            });
        }, {capture: true, passive: true});

        // The finger scrolls the page instead.
        root.addEventListener('touchmove', function() {
            opening = null;
        }, {capture: true, passive: true});

        root.addEventListener('click', function(event) {
            var link = opening;

            opening = null;

            // No detail: a key pressed the link, after a finger that was held
            // down on it and gave no click.
            if (!link || !event.detail || !link.contains(event.target)) {
                return;
            }

            event.preventDefault();
            opened.push(link);
            open(link);
        }, true);
    },

    init_menu: function(properties) {
        var name = properties.name;
        var effect = properties.effect;
        var first_level_popup_position = properties.first_level_popup_position;
        var second_level_popup_position = properties.second_level_popup_position;

        var root_ul = software_$('#software_menu_' + name);

        // If this menu already has the requested effect, then do nothing and exit this function.
        // We do this check to improve performance, in case someone has added custom code for a responsive design
        // that calls this function when browser is resized.
        if (root_ul.hasClass('software_menu_' + effect) == true) {
            return;
        }

        // Remove all event listeners that might have already been added previously.
        root_ul.find('*').off();

        if (effect == 'popup') {
            // Update the CSS for all sub-menus so that the display is none and they are ready to be visible.
            // We have to do this because there might be incorrect or old CSS in the theme that sets visibility
            // to hidden, which causes the jQuery animations to not work.
            software_$('#software_menu_' + name + ' ul').css({
                'position': 'absolute',
                'display': 'none',
                'visibility': 'visible'
            });
            
            // display all popup menu items inline block
            software_$('#software_menu_' + name + ' li').css({'display': 'inline-block'});

            // Add event listeners to all li's for this menu.
            software_$('#software_menu_' + name + ' li').hover(
                // Add event listener for when a visitor hovers over this li.
                function () {
                    // Add on class to this li.
                    software_$(this).addClass('on');

                    // Add on class to the anchor under this li.
                    software_$(this).children('a').addClass('on');

                    // Store ul in variable because we will use it in several places below.
                    var ul = software_$(this).children('ul');

                    // If this menu item has a sub-menu, then prepare to show and animate sub-menu.
                    if (ul.length != 0) {
                        // We are going to update the position of the sub-menu before the delay
                        // in order to make sure the position is ready before the animation runs.

                        // If this li is a top level item, then set position to first level position.
                        if (software_$(this).hasClass('top_level') == true) {
                            var position = first_level_popup_position;

                        // Otherwise this li is a sub level item, so set position to second level position
                        } else {
                            var position = second_level_popup_position;
                        }

                        // Set the position of the ul differently based on the position setting for the menu.
                        switch (position) {
                            case 'top':
                                ul.css({
                                    'left': '0',
                                    'top': '-' + ul.outerHeight() + 'px'
                                });
                                break
                                    
                            case 'bottom':
                                ul.css({
                                    'left': '0',
                                    'top': software_$(this).outerHeight() + 'px'
                                });
                                break
                                    
                            case 'left':
                                ul.css({
                                    'left': '-' + ul.outerWidth() + 'px',
                                    'top': '0'
                                });
                                break;
                                
                            case 'right':
                                ul.css({
                                    'left': software_$(this).outerWidth() + 'px',
                                    'top': '0'
                                });
                                break;
                        }

                        // Store this li in a variable so we can access it in the setTimeout function below.
                        var li = this;

                        // Show and animate menu after a certain period of time.
                        // We add a delay in order to improve the UX and avoid flickering issues.
                        setTimeout (function () {
                            // If the visitor is still hovered over this li, then continue to show and animate sub-menu.
                            // We add this check in order to make sure that the visitor has not hovered off of this li,
                            // since the event was triggered.
                            if (software_$(li).hasClass('on') == true) {
                                // Update z-index for this li.  This is the only place that the z-index for pop-up menus is set.
                                // We have to put the z-index on the li and not the ul that is actually popping up,
                                // because IE 7 requires it.  Otherwise, IE 7 shows the pop-up menu behind other things (e.g. ad region).
                                software_$(li).css({
                                    'z-index': '4'
                                });

                                // Show and animate ul.
                                ul.slideDown(200);
                            }
                        }, 100);
                    }
                },
                
                // Add event listener for when a visitor hovers off this li.
                function () {
                    // A browser reports the pointer gone a moment after a
                    // tap; sub-items a tap opened stay until a touch outside.
                    if (this.pg_opened_by_touch) {
                        return;
                    }

                    // Remove on class from this li.
                    software_$(this).removeClass('on');

                    // Remove on class from the anchor under this li.
                    software_$(this).children('a').removeClass('on');

                    // Store ul in variable because we will use it in several places below.
                    var ul = software_$(this).children('ul');

                    // If this menu item has a sub-menu, then prepare to hide and animate sub-menu.
                    if (ul.length != 0) {
                        // Store this li in a variable so we can access it in the setTimeout function below.
                        var li = this;

                        // Hide and animate menu after a certain period of time.
                        // We add a delay in order to improve the UX and avoid flickering issues.
                        setTimeout (function () {
                            // If the visitor is still hovered off of this li, then continue to hide and animate sub-menu.
                            // We add this check in order to make sure that the visitor has not hovered back on this li,
                            // since the event was triggered.
                            if (software_$(li).hasClass('on') == false) {
                                // Remove z-index because pop-up will no longer appear.
                                software_$(li).css({
                                    'z-index': '0'
                                });

                                ul.slideUp(200);
                            }
                        }, 250);
                    }
                }
            );

            // Add focus event listeners to all anchors for this menu.
            // This allows someone to tab into the menu for 508 compliance.
            software_$('#software_menu_' + name + ' li a').focus(function () {
                var li = software_$(this).parent();

                // Add on class to li above this anchor.
                li.addClass('on');

                // Add on class to this anchor.
                software_$(this).addClass('on');

                // Store ul in variable because we will use it in several places below.
                var ul = li.children('ul');

                // If this menu item has a sub-menu, then prepare to show and animate sub-menu.
                if (ul.length != 0) {
                    // We are going to update the position of the sub-menu before the delay
                    // in order to make sure the position is ready before the animation runs.

                    // If this li is a top level item, then set position to first level position.
                    if (li.hasClass('top_level') == true) {
                        var position = first_level_popup_position;

                    // Otherwise this li is a sub level item, so set position to second level position
                    } else {
                        var position = second_level_popup_position;
                    }

                    // Set the position of the ul differently based on the position setting for the menu.
                    switch (position) {
                        case 'top':
                            ul.css({
                                'left': '0',
                                'top': '-' + ul.outerHeight() + 'px'
                            });
                            break
                                
                        case 'bottom':
                            ul.css({
                                'left': '0',
                                'top': li.outerHeight() + 'px'
                            });
                            break
                                
                        case 'left':
                            ul.css({
                                'left': '-' + ul.outerWidth() + 'px',
                                'top': '0'
                            });
                            break;
                            
                        case 'right':
                            ul.css({
                                'left': li.outerWidth() + 'px',
                                'top': '0'
                            });
                            break;
                    }

                    // Show and animate menu after a certain period of time.
                    // We add a delay in order to improve the UX and avoid flickering issues.
                    setTimeout (function () {
                        // If the visitor is still hovered over this li, then continue to show and animate sub-menu.
                        // We add this check in order to make sure that the visitor has not hovered off of this li,
                        // since the event was triggered.
                        if (li.hasClass('on') == true) {
                            // Update z-index for this li.  This is the only place that the z-index for pop-up menus is set.
                            // We have to put the z-index on the li and not the ul that is actually popping up,
                            // because IE 7 requires it.  Otherwise, IE 7 shows the pop-up menu behind other things (e.g. ad region).
                            li.css({
                                'z-index': '4'
                            });

                            // Show and animate ul.
                            ul.slideDown(200);
                        }
                    }, 100);
                }
            });
            
            // Add focusout event listeners to all li's for this menu.
            // This allows someone to tab into/out of the menu for 508 compliance.
            // We use focusout instead of blur because if a visitor tabs out
            // of a deep child anchor, then we need events to fire for all parent li's
            // in order to determine if they need to be closed.
            software_$('#software_menu_' + name + ' li').focusout(function () {
                var li = software_$(this);

                // We found that we had to wrap all of this code in a setTimeout
                // in order to add a very slight delay so that when we check if any child items
                // are in focus below, the browser has had time to move the focus
                // to the next item and determine what is now in focus. We seem
                // to be able to get away with setting the delay to 0.  That appears
                // to add the tiny delay that we need for the focus check below to work.
                setTimeout (function () {
                    // If there are not any children of this li now in focus,
                    // then that means that the visitor has tabbed out to another menu item
                    // or outside the menu entirely, so update this li to have an off status.
                    if (li.find(':focus').length == 0) {
                        // Remove on class from this li.
                        li.removeClass('on');

                        // Remove on class from the anchor under this li.
                        li.children('a').removeClass('on');

                        // Store ul in variable because we will use it in several places below.
                        var ul = li.children('ul');

                        // If this menu item has a sub-menu, then prepare to hide and animate sub-menu.
                        if (ul.length != 0) {
                            // Hide and animate menu after a certain period of time.
                            // We add a delay in order to improve the UX and avoid flickering issues.
                            setTimeout (function () {
                                // If the visitor is still hovered off of this li, then continue to hide and animate sub-menu.
                                // We add this check in order to make sure that the visitor has not hovered back on this li,
                                // since the event was triggered.
                                if (li.hasClass('on') == false) {
                                    // Remove z-index because pop-up will no longer appear.
                                    li.css({
                                        'z-index': '0'
                                    });

                                    ul.slideUp(200);
                                }
                            }, 250);
                        }
                    }
                }, 0);
            });

            // Remove accordion class (if one exists) and
            // add class to mark that this menu is a popup menu,
            // so that if this function is run again, we know whether
            // or not the popup effect has already been added, which helps performance.
            root_ul.removeClass('software_menu_accordion');
            root_ul.addClass('software_menu_popup');

            if (root_ul.length) {
                software.open_sub_items_by_touch(root_ul[0], function(link) {
                    link.parentNode.pg_opened_by_touch = true;
                    software_$(link).triggerHandler('focus');
                }, function(link) {
                    link.parentNode.pg_opened_by_touch = false;
                    software_$(link).parent().triggerHandler('mouseleave');
                });
            }

        } else if (effect == 'accordion') {
            // Hide all sub-menus by default and reset their positions.
            software_$('#software_menu_' + name + ' ul').css({
                'display': 'none',
                'position': 'static',
                'top': '0',
                'left': '0'
            });

            // display all accordion menu items as block
            software_$('#software_menu_' + name + ' li').css({'display': 'block'});

            // Loop through all the menu items in order to add click handler to ones
            // that contain a submenu. A screen reader hears from aria-expanded
            // whether the sub-menu is open.
            software_$('#software_menu_' + name + ' li:has(ul) > a:not(.software_pinegrap_inline_edit_button)').attr('aria-expanded', 'false').click(function(e) {
                // Disable link in case menu item has a link to another page,
                // because this menu item has a sub menu that needs to be shown when clicked.
                e.preventDefault();

                var anchor = software_$(this);

                var li = anchor.parent();

                // Remember whether this menu item was expanded or not,
                // before we possibly collapse it below (if it was expanded),
                // so later we know whether we need to expand it or not.
                var expanded = li.hasClass('expanded');

                // Get the first old expanded menu item that does not contain the menu item
                // that was clicked, so that we can collapse it (one might not exist).
                // This could even be the menu item that was clicked.
                var old_expanded_li = software_$('#software_menu_' + name + ' li.expanded:not(:has(#' + li.attr('id') + '))').first();

                // If an old expanded menu item was found, then collapse it.
                if (old_expanded_li.length) {
                    old_expanded_li.find('a[aria-expanded]').attr('aria-expanded', 'false');

                    // Slide the old expanded menu item up, and after that finishes,
                    // collapse children menu items under it and remove expanded classes.
                    old_expanded_li.children('ul').slideUp('fast', function() {
                        old_expanded_li.find('ul').hide();
                        old_expanded_li.removeClass('expanded');
                        old_expanded_li.find('li').removeClass('expanded');
                        old_expanded_li.find('a').removeClass('expanded');
                    });
                }

                // If this menu item was not expanded before the visitor clicked it,
                // then expand it and add classes.
                if (expanded == false) {
                    anchor.attr('aria-expanded', 'true');

                    li.children('ul').slideDown('fast', function() {
                        li.addClass('expanded');
                        anchor.addClass('expanded');
                    });
                }
            });
            
            // Expand to the menu item for the page that the visitor is currently on.
            software_$('#software_menu_' + name + ' li:has(ul):has(.current)').each(function() {
                var li = software_$(this);

                li.children('a[aria-expanded]').attr('aria-expanded', 'true');

                li.children('ul').slideDown('fast', function() {
                    li.addClass('expanded');
                    li.children('a').addClass('expanded');
                });
            });

            // Remove popup class (if one exists) and
            // add class to mark that this menu is an accordion menu,
            // so that if this function is run again, we know whether
            // or not the accordion effect has already been added, which helps performance.
            root_ul.removeClass('software_menu_popup');
            root_ul.addClass('software_menu_accordion');
        }
    },

    // Create a function that will prepare the search feature for a form list view.
    init_form_list_view: function (properties) {

        var page_id = properties.page_id;
        var dynamic_fields = properties.dynamic_fields;

        var browse_pick_list = software_$('#' + page_id + '_browse_field_id');
        var simple_query = software_$('#'+ page_id + '_query');
        var advanced_status_hidden_field = software_$('#'+ page_id + '_advanced');
        var advanced_toggle = software_$('.software_form_list_view .page_' + page_id + ' .advanced_toggle');
        var advanced_toggle_expand_label = software_$('.software_form_list_view .page_' + page_id + ' .advanced_toggle .expand_label');
        var advanced_toggle_collapse_label = software_$('.software_form_list_view .page_' + page_id + ' .advanced_toggle .collapse_label');
        var advanced = software_$('.software_form_list_view .page_' + page_id + ' .advanced');

        // If the browse pick list exists, then browse is enabled so initialize browse features.
        if (browse_pick_list.length) {
            // Remember the currently selected browse field id, so that we can close the correct filter container when it changes.
            // This value might change.
            var browse_field_id = software_$('#' + page_id + '_browse_field_id option:selected').val();

            // Remember the original browse field id value when the page first loaded,
            // so later we know if we need to submit the form/refresh the page when the browse toggle is clicked.
            // This value will not change.
            var original_browse_field_id = browse_field_id;

            var browse_toggle = software_$('.software_form_list_view .page_' + page_id + ' .browse_toggle');

            // Complete tasks when visitor changes the browse pick list selection.
            browse_pick_list.change(function () {
                var new_browse_field_id = software_$('#' + page_id + '_browse_field_id option:selected').val();

                // If search is enabled, then clear search field.
                if (simple_query.length) {
                    simple_query[0].value = '';

                    // Add default class so that text in field can appear lighter.
                    simple_query.addClass('default');
                }

                // If advanced search is enabled and it is expanded, then collapse it.
                if (
                    (advanced_toggle.length)
                    && (advanced_status_hidden_field[0].value == 'true')
                ) {
                    // Update advanced status hidden field so that when the form is submitted
                    // we can know that the advanced search was collapsed.
                    advanced_status_hidden_field[0].value = 'false';

                    advanced.slideUp('slow', function () {
                        // Remove advanced_expanded class from search container.
                        software_$('.software_form_list_view .page_' + page_id).removeClass('advanced_expanded');

                        // Update label for toggle.
                        advanced_toggle_collapse_label.hide();
                        advanced_toggle_expand_label.show();

                        // Update title for toggle.
                        advanced_toggle[0].title = 'Add Advanced Search';

                        // If there is a new browse field selected, then show browse toggle.
                        if (new_browse_field_id != '') {
                            browse_toggle.show();

                        // Otherwise there is not a new browse field selected, so hide browse toggle.
                        } else {
                            browse_toggle.hide();
                        }

                        // If there was a browse field selected before, then hide filter container for it.
                        if (browse_field_id != '') {
                            software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + browse_field_id).slideUp('slow', function () {
                                // If there is a new browse field selected, then show filter container for it.
                                if (new_browse_field_id != '') {
                                    software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + new_browse_field_id).slideDown('slow');
                                    software_$('.software_form_list_view .page_' + page_id).addClass('browse_expanded');
                                } else {
                                    software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');
                                }
                            });

                        } else {
                            // If there is a new browse field selected, then show filter container for it.
                            if (new_browse_field_id != '') {
                                software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + new_browse_field_id).slideDown('slow');
                                software_$('.software_form_list_view .page_' + page_id).addClass('browse_expanded');
                            } else {
                                software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');
                            }
                        }

                        browse_field_id = new_browse_field_id;
                    });

                } else {
                    // If there is a new browse field selected, then show browse toggle.
                    if (new_browse_field_id != '') {
                        browse_toggle.show();

                    // Otherwise there is not a new browse field selected, so hide browse toggle.
                    } else {
                        browse_toggle.hide();
                    }

                    // If there was a browse field selected before, then hide filter container for it.
                    if (browse_field_id != '') {
                        software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + browse_field_id).slideUp('slow', function () {
                            // If there is a new browse field selected, then show filter container for it.
                            if (new_browse_field_id != '') {
                                software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + new_browse_field_id).slideDown('slow');
                                software_$('.software_form_list_view .page_' + page_id).addClass('browse_expanded');
                            } else {
                                software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');

                                // If the browse was expanded when the page originally loaded
                                // then submit form in order to refresh page because results might be different
                                // without browse.  This also changes the address in the address bar
                                // so if the visitor browses away and comes back, the system will remember
                                // that the browse is collapsed.  This also allows a visitor to copy address
                                // in address bar and send to someone else and have the results be the same.
                                if (original_browse_field_id != '') {
                                    software_$('.software_form_list_view .browse_and_search_form.page_' + page_id).submit();
                                }
                            }
                        });

                    } else {
                        // If there is a new browse field selected, then show filter container for it.
                        if (new_browse_field_id != '') {
                            software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + new_browse_field_id).slideDown('slow');
                            software_$('.software_form_list_view .page_' + page_id).addClass('browse_expanded');
                        } else {
                            software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');
                        }
                    }

                    browse_field_id = new_browse_field_id;
                }
            });
            
            // Deactivate browse field when toggle is clicked.
            browse_toggle.click(function () {
                // Hide toggle.
                browse_toggle.hide();

                // Set browse pick list to default value.
                browse_pick_list.val('');

                // Slide filter container up and then remove browse expanded class.
                software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + browse_field_id).slideUp('slow', function () {
                    software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');

                    // If the browse was expanded when the page originally loaded
                    // then submit form in order to refresh page because results might be different
                    // without browse.  This also changes the address in the address bar
                    // so if the visitor browses away and comes back, the system will remember
                    // that the browse is collapsed.  This also allows a visitor to copy address
                    // in address bar and send to someone else and have the results be the same.
                    if (original_browse_field_id != '') {
                        software_$('.software_form_list_view .browse_and_search_form.page_' + page_id).submit();
                    }
                });

                browse_field_id = '';

                // Prevent link from going anywhere.
                return false;
            });
        }

        // If search is enabled, then prepare search.
        if (simple_query.length) {
            // If the simple query field does not have a value, then add class.
            if (simple_query[0].value == '') {
                // Add default class so that text in field can appear lighter.
                simple_query.addClass('default');
            };

            // Set simple query field so that the default value is removed when focus is placed on the field.
            simple_query[0].onfocus = function () {
                // If browse is enabled and browse is active, then deactivate it.
                if ((browse_pick_list.length) && (browse_field_id != '')) {
                    
                    browse_toggle.hide();

                    // Set browse pick list to default value.
                    browse_pick_list.val('');

                    // Slide filter container up and then remove browse expanded class.
                    software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + browse_field_id).slideUp('slow', function () {
                        software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');
                    });

                    // Remember that browse is inactive.
                    browse_field_id = '';
                }

                if (simple_query[0].value == '') {
                    // Remove default class so that text in field can appear darker now that default text is removed.
                    simple_query.removeClass('default');
                }
            };

            // Set simple query field so that the default value is restored when focus is removed from the field and the field is empty.
            simple_query[0].onblur = function () {
                if (simple_query[0].value == '') {
                    // Add default class so that text in field can appear lighter.
                    simple_query.addClass('default');
                }
            };

            // If the advanced toggle exists, then prepare it.
            if (advanced_toggle.length) {
                // Assume that the advanced search is not expanded until we find out otherwise.
                // We use this later in order to determine if we need to submit the form.
                var original_advanced_expanded = false;

                // If the advanced search is expanded, then remember that.
                if (advanced_status_hidden_field[0].value == 'true') {
                    original_advanced_expanded = true;
                }

                advanced_toggle.click(function () {
                    // If the advanced search is collapsed, then expand it.
                    if (advanced_status_hidden_field[0].value == 'false') {
                        // Update advanced status hidden field so that when the form is submitted
                        // we can know that the advanced search was expanded.
                        advanced_status_hidden_field[0].value = 'true';

                        // If browse is enabled and browse is active, then deactivate it and then activate advanced search.
                        if ((browse_pick_list.length) && (browse_field_id != '')) {
                            
                            browse_toggle.hide();

                            // Set browse pick list to default value.
                            browse_pick_list.val('');

                            // Slide filter container up and then remove browse expanded class and activate advanced search.
                            software_$('.software_form_list_view .page_' + page_id + ' .browse_filter_container.field_' + browse_field_id).slideUp('slow', function () {
                                software_$('.software_form_list_view .page_' + page_id).removeClass('browse_expanded');

                                // Add advanced_expanded class to search container.
                                software_$('.software_form_list_view .page_' + page_id).addClass('advanced_expanded');

                                // Update label for toggle.
                                advanced_toggle_expand_label.hide();
                                advanced_toggle_collapse_label.show();

                                // Update title for toggle.
                                advanced_toggle[0].title = lang('Remove Advanced Search');

                                advanced.slideDown('slow');
                            });

                            // Remember that browse is inactive.
                            browse_field_id = '';

                        // Otherwise browse is not enabled or not active, so just deal with advanced search.
                        } else {
                            // Add advanced_expanded class to search container.
                            software_$('.software_form_list_view .page_' + page_id).addClass('advanced_expanded');

                            // Update label for toggle.
                            advanced_toggle_expand_label.hide();
                            advanced_toggle_collapse_label.show();

                            // Update title for toggle.
                            advanced_toggle[0].title = lang('Remove Advanced Search');

                            advanced.slideDown('slow');
                        }

                    // Otherwise the advanced search is expanded, so collapse it.
                    } else {
                        // Update advanced status hidden field so that when the form is submitted
                        // we can know that the advanced search was collapsed.
                        advanced_status_hidden_field[0].value = 'false';

                        // Update label for toggle.
                        advanced_toggle_collapse_label.hide();
                        advanced_toggle_expand_label.show();

                        // Update title for toggle.
                        advanced_toggle[0].title = lang('Add Advanced Search');

                        advanced.slideUp('slow', function () {
                            // Remove advanced_expanded class from search container.
                            software_$('.software_form_list_view .page_' + page_id).removeClass('advanced_expanded');

                            // If the advanced search was expanded when the page originally loaded
                            // then submit form in order to refresh page because results might be different
                            // without advanced search.  This also changes the address in the address bar
                            // so if the visitor browses away and comes back, the system will remember
                            // that the advanced search is collapsed.  This also allows a visitor to copy address
                            // in address bar and send to someone else and have the search be the same.
                            if (original_advanced_expanded == true) {
                                software_$('.software_form_list_view .browse_and_search_form.page_' + page_id).submit();
                            }
                        });
                    }

                    // Prevent link from going anywhere.
                    return false;
                });

                // If there are advanced search dynamic fields, then update them
                // so they only contain options that are still relevant.
                if (!software_$.isEmptyObject(dynamic_fields)) {

                    // Update all dynamic field pick lists when page is loaded.
                    update_dynamic_fields();

                    // Set dynamic fields so they are updated when they are changed.
                    software_$('.software_form_list_view .page_' + page_id + ' .dynamic').change(function() {
                        update_dynamic_fields();
                    });

                    function update_dynamic_fields() {

                        // Figure out which fields have a selected option.
                        var selected_fields = [];

                        software_$.each(dynamic_fields, function(index, field) {

                            var selected_filter = software_$('.software_form_list_view .page_' + page_id + ' #' + field.html_field_name).val();

                            // If a pick list could not be found for the dynamic
                            // field (e.g. missing in custom layout) or if the filter
                            // has not been selected for this field, then skip to the
                            // next field.
                            if (
                                (typeof selected_filter === 'undefined')
                                || (selected_filter == '')
                            ) {
                                return true;
                            }

                            // Get the forms that match this selected attribute.

                            var matched_forms = [];

                            // Loop through the filters for this field in order
                            // to find the forms for the selected filter.
                            software_$.each(field.filters, function(index, filter) {

                                // If this is the selected filter, then store forms.
                                if (filter.name == selected_filter) {

                                    matched_forms = filter.forms.slice();

                                    // Break out of loop because we found the forms.
                                    return false;
                                }

                            });

                            selected_fields.push({
                                name: field.name,
                                html_field_name: field.html_field_name,
                                filter: selected_filter,
                                matched_forms: matched_forms});

                        });

                        // Loop through all fields in order to determine which
                        // filters are valid based on which fields are selected,
                        // and determine if the field should be shown or hidden.
                        software_$.each(dynamic_fields, function(index, field) {

                            var filters = [];

                            // If there are no selected fields, or if this is the only selected field,
                            // then all of the filters are valid.
                            if (
                                (selected_fields.length == 0)
                                || ((selected_fields.length == 1) && (selected_fields[0].name == field.name))
                            ) {

                                filters = field.filters.slice();

                            // Otherwise there are selected fields that are not this field,
                            // so get all of the forms that are valid for those fields,
                            // in order to figure out which filters are valid for this field.
                            } else {

                                var matched_forms = [];

                                var first_field = true;

                                // Loop through the selected fields in order to find matched forms.
                                software_$.each(selected_fields, function(index, selected_field) {

                                    // If this field is the current field that we are dealing with,
                                    // then skip to the next field.  We don't care about the forms for
                                    // this field that we are dealing with.
                                    if (selected_field.name == field.name) {
                                        return true;
                                    }

                                    // If this is the first selected field, then set the matched forms
                                    // to all of the matched forms for this selected field.
                                    if (first_field) {

                                        matched_forms = selected_field.matched_forms.slice();

                                    // Otherwise, this is not the first field,
                                    // so determine which forms are matched forms.
                                    } else {

                                        // Loop through all of the forms that we have so far,
                                        // and see if they are also a matched form for this field.
                                        var index = matched_forms.length;

                                        // Go through the array backwards, so if we remove an item
                                        // while in the loop, it does not cause a problem to the loop.
                                        while (index--) {

                                            var form = matched_forms[index];

                                            var match = false;

                                            // Loop through the matched forms for this selected field,
                                            // in order to see if the form also appears in that array.
                                            software_$.each(selected_field.matched_forms, function(index, form_2) {
                                                // If we found the form in this selected field's matched forms
                                                // then remember that and break out of the loop.
                                                if (form == form_2) {
                                                    match = true;
                                                    return false;
                                                }
                                            });

                                            // If a match was not found, then the form is not a matched form,
                                            // so remove it from the array.
                                            if (match == false) {
                                                matched_forms.splice(index, 1);
                                            }

                                        }
                                    }

                                    first_field = false;

                                });

                                // Loop through the filters in order to determine if the filter
                                // is valid for any of the matched forms.
                                software_$.each(field.filters, function(index, filter) {

                                    // Loop through the forms for this filter, to determine
                                    // if form is a matched form.
                                    software_$.each(filter.forms, function(index, form){

                                        // If this form is a matched form, then this filter
                                        // is valid for the matched forms, so add
                                        // it to filters array and break out of the form loop.
                                        if (software_$.inArray(form, matched_forms) != -1){
                                            filters.push(filter);
                                            return false;
                                        }

                                    });

                                });

                            }

                            // If there are valid filters, then update attribute pick list filters,
                            // and show the attribute row.
                            if (filters.length) {

                                var pick_list = software_$('.software_form_list_view .page_' + page_id + ' #' + field.html_field_name);

                                var value = pick_list.val();

                                pick_list.empty();

                                var clear = software_$('.software_form_list_view .page_' + page_id + ' .' + field.html_field_name + '_clear');

                                // If a filter is not selected, or no clear button
                                // was found, then add blank option.  A clear button
                                // might not be found if a custom layout was used and
                                // the designer chose not to include a clear button.
                                if ((value == '') || !clear.length) {
                                    pick_list.append('<option value=""></option>');
                                }

                                // Loop through the filters in order to add them to the pick list.
                                software_$.each(filters, function(index, filter) {
                                    pick_list.append('<option value="' + software.h(filter.name) + '">' + software.h(filter.name) + '</option>');
                                });

                                // Select the filter that was previously selected before we updated the filters.
                                pick_list.val(value);

                                // If a clear button was found, then deal with it.
                                // A clear button might not be found if a custom layout
                                // was used and the designer chose not to include
                                // a clear button.
                                if (clear.length) {

                                    // Hide clear button and unbind any click events,
                                    // until we find out if it is necessary to show it.
                                    clear.hide();
                                    clear.unbind('click');

                                    // If a filter is selected then set what should
                                    // happen when it is clicked and show it.
                                    if (value != '') {

                                        // When the user clicks the clear button,
                                        // then reset the pick list.
                                        clear.click(function() {

                                            pick_list.prepend('<option value=""></option>');
                                            pick_list.val('');

                                            // A selection has changed so trigger
                                            // change event so all pick lists are
                                            // updated again.
                                            pick_list.trigger('change');

                                        });

                                        clear.show();
                                    }

                                }

                                software_$('.software_form_list_view .page_' + page_id + ' .' + field.html_field_name + '_row').fadeIn(400, function() {

                                    // Have to show it when done fading in for
                                    // some reason (maybe related to advanced
                                    // being expanded or collapsed).
                                    software_$(this).show();

                                });

                            // Otherwise, there are not any valid filters, so hide dynamic field row.
                            } else {

                                // Have to hide it when done fading out for
                                // some reason (maybe related to advanced
                                // being expanded or collapsed).
                                software_$('.software_form_list_view .page_' + page_id + ' .' + field.html_field_name + '_row').fadeOut(400, function() {
                                    software_$(this).hide();
                                });

                            }

                        });

                    }

                }

            }
        }
    },

    init_payment_method: function() {

        var card_number = software_$('input[name=card_number]');

        var payment_card = false;

        // If there is a card number field, then prepare payment card fields
        if (card_number.length) {

            // Remember that there are payment card fields for later.
            payment_card = true;

            var expiration = software_$('input[name=expiration]');
            var cardholder = software_$('input[name=cardholder]');
            var card_verification_number = software_$('input[name=card_verification_number]');
        }

        // Store purchase now button label in custom data attribute,
        // so that we can retrieve it in case the label gets changed for PayPal or iyzico.

        var purchase_now_button = software_$('.purchase_button');

        // If the purchase button is an input button, then get label from the value attribute.
        if (purchase_now_button.is('input')) {
            var label = purchase_now_button.val();

        // Otherwise it should be a button element, so get html inside button element.
        } else {
            var label = purchase_now_button.html();
        }

        purchase_now_button.attr('data-label', label);

        // A page without a card number field (only offline payment, an outside payment page,
        // a gift card) has no payment card fields to require.
        function require_card_fields(required) {

            if (!payment_card) {
                return;
            }

            card_number.prop('required', required);
            expiration.prop('required', required);
            cardholder.prop('required', required);
            card_verification_number.prop('required', required);
        }

        // Bootstrap's d-flex on a row is display: flex !important, which a plain inline "none"
        // does not beat: the row is hidden with !important once it has slid up, and that is
        // taken back before it slides down.
        function show(selector) {

            software_$(selector).queue(function(next) {

                if (this.style.getPropertyPriority('display')) {
                    this.style.setProperty('display', 'none');
                }

                next();

            }).slideDown();
        }

        function hide(selector) {

            software_$(selector).slideUp(function() {
                this.style.setProperty('display', 'none', 'important');
            });
        }

        function update() {

            // First check for a value from a hidden payment method field, in case there are no
            // radio buttons because there is only one payment method.
            var payment_method = software_$('input[type=hidden][name=payment_method]').val();

            // If a hidden value was not found, then there are multiple payment methods with radio
            // buttons, so get value for selected radio button.
            if (!payment_method) {
                payment_method = software_$('input[type=radio][name=payment_method]:checked').val();
            }

            if (payment_method == 'Credit/Debit Card') {

                show('.credit_debit_card');

                require_card_fields(true);

                // If a surcharge is enabled, then add it.
                if (software_$('.surcharge_row').length) {

                    // Hide total row that does not include surcharge.
                    hide('.total_row');

                    // Show surcharge row and total row that includes surcharge.
                    show('.surcharge_row');
                    show('.surcharge_total_row');
                }

            } else {

                hide('.credit_debit_card');

                require_card_fields(false);

                // If a surcharge is enabled, then remove it.
                if (software_$('.surcharge_row').length) {

                    // Hide surcharge row and total row that includes surcharge.
                    hide('.surcharge_row');
                    hide('.surcharge_total_row');

                    // Show total row that does not include surcharge.
                    show('.total_row');
                }
            }

            // The button names the service the visitor goes on at, where the page has the words
            // for it, and says its own text for every other method.
            var label = (payment_method == 'PayPal Express Checkout' && purchase_now_button.attr('data-paypal-label'))
                || (payment_method == 'Pay With Iyzico' && purchase_now_button.attr('data-iyzico-label'))
                || purchase_now_button.attr('data-label');

            // If the purchase button is an input button, then set label by setting value.
            if (purchase_now_button.is('input')) {
                purchase_now_button.val(label);

            // Otherwise it should be a button element, so set label by updating inner html.
            } else {
                purchase_now_button.html(label);
            }
        }

        // Add click event to all payment method radio buttons so update is run.
        software_$('input[type=radio][name=payment_method]').click(function () {
            update();
        });

        // Update for initial page load.
        update();

        // If there are payment card fields then use jQuery.payment library to enhance fields.
        if (payment_card) {

            card_number.payment('formatCardNumber');

            if (expiration.length) {

                expiration.payment('formatCardExpiry');

                // jQuery.payment adds spaces before and after the slash in the expiration.
                // This causes an issue where Chrome won't offer to save the payment card info,
                // because the spaces confuse Chrome. Therefore, once the form is submitted, remove
                // the spaces, so Chrome won't see them.

                var form = expiration.closest('form');

                form.submit(function() {
                    var expiration_value = expiration.val();
                    expiration_value = expiration_value.replace(/\s+/g, '');
                    expiration.val(expiration_value);
                });
            }

            if (card_verification_number.length) {
                card_verification_number.payment('formatCardCVC');
            }
        }
    },

    init_product_attributes: function(properties) {

        // Hide various content that was outputted by the server, as soon as possible, because we
        // are going to fade in the proper content once we figure out the matched products.
        // The ":first" part prevents updating other content areas, like cross-sell.
        // The "not cross-sell" is necessary for the image, because there might not be a .image
        // for the main item, so the first image might be the cross-sell, which we don't want to
        // update.
        software_$('.software_catalog_detail .image:first').not('.cross-sell .image').hide();
        software_$('.software_catalog_detail .short_description:first').html('').hide();
        software_$('.software_catalog_detail .price:first').html('').hide();
        software_$('.software_catalog_detail .full_description').html('').hide();
        software_$('.software_catalog_detail .details').html('').hide();
        software_$('.software_catalog_detail .code').html('').hide();
        
        var attributes = properties.attributes;
        var products = properties.products;
        var default_image_name = properties.default_image_name;
        var default_short_description = properties.default_short_description;
        var default_full_description = properties.default_full_description;
        var default_details = properties.default_details;
        var default_code = properties.default_code;
        var discounted_product_prices = properties.discounted_product_prices;
        var visitor_currency_symbol = properties.visitor_currency_symbol;
        var visitor_currency_exchange_rate = properties.visitor_currency_exchange_rate;
        var visitor_currency_code_for_output = properties.visitor_currency_code_for_output;

        var current_product_id = 0;
        var product_asked = 0;
        var current_image_name = '';
        var current_short_description = '';
        var current_price = '';
        var current_full_description = '';
        var current_details = '';
        var current_code = '';

        // Loop through the attributes to prepare pick list or buttons.
        software_$.each(attributes, function(index, attribute) {

            // Check if there is a pick list for this attribute.
            var pick_list = software_$('.attribute_' + attribute.id + ' select');

            // If there is a pick list, then prepare it.
            if (pick_list.length) {

                // Update when the pick list is changed.
                pick_list.change(function() {

                    // Remember whether the user has unselected the pick list or not for this
                    // attribute. We do this so later we will know whether we should change the
                    // default selected option when there is only one option or not.

                    // If the user specifically unselected the pick list,
                    // then remember that.
                    if (pick_list.val() == '') {
                        attributes[index].unselected = true;

                    // Otherwise the user did not unselect the pick list,
                    // so remember that.
                    } else {
                        attributes[index].unselected = false;
                    }

                    update();
                });

            // Otherwise there is not a pick list, so prepare option buttons.
            } else {

                // Loop through the options for this attribute in order to prepare option buttons.
                software_$.each(attribute.options, function(option_index, option) {

                    var option_button = software_$('.option_' + option.id);

                    // When the customer clicks this option button, then update option and attributes.
                    option_button.click(function() {

                        // If the option button is already selected, then deselect it.
                        if (option_button.hasClass('selected')) {

                            option_button.removeClass('selected');
                            software_$('[name=attribute_' + attribute.id + ']').val('');
                            attributes[index].unselected = true;

                        // Otherwise the option button is not already selected, so select it.
                        } else {

                            option_button.addClass('selected');
                            software_$('[name=attribute_' + attribute.id + ']').val(option.id);
                            attributes[index].unselected = false;
                        }

                        update();
                    });
                });
            }
        });
        
        // Update all pick lists for the first time that this function is run.
        update();

        function update(number_of_updates) {

            number_of_updates = number_of_updates || 1;

            // Figure out which attributes have a selected option.
            var selected_attributes = [];

            software_$.each(attributes, function(index, attribute) {
                // If this attribute is not currently shown,
                // then skip to the next attribute.
                if (attribute.enabled == false) {
                    return true;
                }

                var selected_option = software_$('[name=attribute_' + attribute.id + ']').val();

                // If an option has not been selected for this attribute,
                // then skip to the next attribute.
                if (selected_option == '') {
                    return true;
                }

                // Assume the selected option is not a no value option,
                // until we find out otherwise.
                var no_value = 0;

                // Loop through the options for this attribute,
                // in order to determine if selected option is a no value option.
                software_$.each(attribute.options, function(index, option) {
                    // If this is the selected option, then continue.
                    if (option.id == selected_option) {
                        // If this is a no value option, then remember that.
                        if (option.no_value == 1) {
                            no_value = 1;
                        }

                        // Break out of loop because we found the option.
                        return false;
                    }
                });

                // Get the products that match this selected attribute.

                var matched_products = [];

                // Loop through the products to determine if product matches this attribute.
                software_$.each(products, function(index, product) {
                    var match = false;
                    var attribute_exists = false;

                    // Loop through the product's attributes to determine
                    // if this product matches the selected attribute.
                    software_$.each(product.attributes, function(index, product_attribute) {
                        if (product_attribute.id == attribute.id) {
                            // Remember that the attribute exists for this product,
                            // because we might need to know this later,
                            // when dealing with the no value feature.
                            attribute_exists = true;

                            // If this product has an attribute option that matches
                            // the selected attribute option, then remember that
                            // and break out of this loop.
                            if (product_attribute.option_id == selected_option) {
                                match = true;

                                // Break out of the loop
                                return false;
                            }
                        }
                    });

                    // If there was no attribute match, and the attribute did not exist
                    // for the product, but the selected attribute option is a no value option
                    // (e.g. "No Thanks", then consider that an attribute match.
                    if (
                        (match == false)
                        && (attribute_exists == false)
                        && (no_value == 1)
                    ) {
                        match = true;
                    }

                    if (match == true) {
                        matched_products.push(product);
                    }
                });

                selected_attributes.push({
                    id: attribute.id,
                    option_id: selected_option,
                    no_value: no_value,
                    matched_products: matched_products});
            });

            var matched_products = [];

            // If there are no selected attributes, then all products match,
            // because none have been filtered.
            if (selected_attributes.length == 0) {
                matched_products = products.slice();

            // Otherwise there is at least one selected attribute,
            // so figure out which are the matched products from all of the selected attributes.
            } else {
                var first_attribute = true;

                software_$.each(selected_attributes, function(index, selected_attribute) {
                    // If this is the first selected attribute, then set the matched products
                    // to all of the matched products for this selected attribute.
                    if (first_attribute == true) {
                        matched_products = selected_attribute.matched_products.slice();

                    // Otherwise, this is not the first attribute,
                    // so determine which products are matched products.
                    } else {
                        // Loop through all of the products that we have so far,
                        // and see if they are also a matched product for this attribute.
                        var index = matched_products.length;

                        // Go through the array backwards, so if we remove an item
                        // while in the loop, it does not cause a problem to the loop.
                        while (index--) {
                            var product = matched_products[index];

                            var match = false;

                            // Loop through the matched products for this selected attribute,
                            // in order to see if the product also appears in that array.
                            software_$.each(selected_attribute.matched_products, function(index, product_2) {
                                // If we found the product in this selected attribute's matched products
                                // then remember that and break out of the loop.
                                if (product.id == product_2.id) {
                                    match = true;
                                    return false;
                                }
                            });

                            // If a match was not found, then the product is not a matched product,
                            // so remove it from the array.
                            if (match == false) {
                                matched_products.splice(index, 1);
                            }
                        }
                    }

                    first_attribute = false;
                });
            }

            // Prepare variable that we will use to keep track of whether
            // the state of an attribute changed, so we will need to update again.
            var update_again = false;

            // Loop through all attributes in order to determine which options are valid
            // based on which attributes are selected, and determine if the attribute
            // should be shown or hidden.
            software_$.each(attributes, function(index, attribute) {

                var options = [];

                // If there are no selected attributes, or if this is the only selected attribute,
                // then all of the options are valid.
                if (
                    (selected_attributes.length == 0)
                    || ((selected_attributes.length == 1) && (selected_attributes[0].id == attribute.id))
                ) {
                    options = attribute.options.slice();

                // Otherwise there are selected attributes that are not this attribute,
                // so get all of the products that are valid for those attributes,
                // in order to figure out which options are valid for this attribute.
                } else {
                    var matched_products = [];

                    var first_attribute = true;

                    // Loop through the selected attributes in order to find matched products.
                    software_$.each(selected_attributes, function(index, selected_attribute) {
                        // If this attribute is the current attribute that we are dealing with,
                        // then skip to the next attribute.  We don't care about the products for
                        // this attribute that we are dealing with.
                        if (selected_attribute.id == attribute.id) {
                            return true;
                        }

                        // If this is the first selected attribute, then set the matched products
                        // to all of the matched products for this selected attribute.
                        if (first_attribute == true) {
                            matched_products = selected_attribute.matched_products.slice();

                        // Otherwise, this is not the first attribute,
                        // so determine which products are matched products.
                        } else {
                            // Loop through all of the products that we have so far,
                            // and see if they are also a matched product for this attribute.
                            var index = matched_products.length;

                            // Go through the array backwards, so if we remove an item
                            // while in the loop, it does not cause a problem to the loop.
                            while (index--) {
                                var product = matched_products[index];

                                var match = false;

                                // Loop through the matched products for this selected attribute,
                                // in order to see if the product also appears in that array.
                                software_$.each(selected_attribute.matched_products, function(index, product_2) {
                                    // If we found the product in this selected attribute's matched products
                                    // then remember that and break out of the loop.
                                    if (product.id == product_2.id) {
                                        match = true;
                                        return false;
                                    }
                                });

                                // If a match was not found, then the product is not a matched product,
                                // so remove it from the array.
                                if (match == false) {
                                    matched_products.splice(index, 1);
                                }
                            }
                        }

                        first_attribute = false;
                    });
                    
                    options = [];

                    // Assume there is not a real option, until we find out otherwise.
                    // A real option is an option that is not a no value option.
                    // We don't want to show a pick list with only no value options.
                    var real_option = false;

                    // Loop through the options in order to determine if the option
                    // is valid for any of the matched products.
                    software_$.each(attribute.options, function(index, option) {
                        // Loop through the matched products in order to determine
                        // if there is at least one matched product that has this attribute.
                        software_$.each(matched_products, function(index, product) {
                            var match = false;

                            // If this is a "no thanks" option, then check if product
                            // matches this option in a certain way.
                            if (option.no_value == 1) {
                                // Assume that this product does not have a real option,
                                // for this attribute, until we find out otherwise.
                                var product_has_real_option = false;

                                // Loop through the product's attributes to determine,
                                // if this product matches this option.
                                software_$.each(product.attributes, function(index, product_attribute) {
                                    // If this product has this "no thanks" option
                                    // then we know this product matches, so remember that
                                    // and break out of the attribute loop.
                                    if (product_attribute.option_id == option.id) {
                                        match = true;
                                        return false;
                                    }

                                    // If this attribute matches the attribute for
                                    // this "no thanks" option, then we know
                                    // that this product matches a real option,
                                    // so remember that for later.
                                    if (product_attribute.id == attribute.id) {
                                        product_has_real_option = true;
                                    }
                                });

                                // If this product does not have this "no thanks" option
                                // specifically set, however the product does not have a real option
                                // set for this attribute, then it still matches.
                                if (
                                    (match == false)
                                    && (product_has_real_option == false)
                                ) {
                                    match = true;
                                }

                            // Otherwise, this is NOT a "no thanks" option, so check
                            // in a different way.
                            } else {
                                // Loop through the product's attributes to determine
                                // if this product matches the selected attribute.
                                software_$.each(product.attributes, function(index, product_attribute) {
                                    // If this product has an attribute option that matches
                                    // this option then remember that and break out of this loop.
                                    if (product_attribute.option_id == option.id) {
                                        match = true;
                                        return false;
                                    }
                                });
                            }

                            // If this product matches this option, then we know we want
                            // to include this option, so we don't need to loop through
                            // any more products, so break out of loop.
                            if (match == true) {
                                options.push(option);

                                // If this is a real option (i.e. not a "no thanks" option)
                                // then remember that for later, because we only want
                                // to show a pick list if there is at least one real option.
                                if (option.no_value != 1) {
                                    real_option = true;
                                }

                                return false;
                            }
                        });
                    });

                    // If there are only no value options, then clear the array,
                    // because we don't want to show the pick list in that case.
                    if (real_option == false) {
                        options = [];
                    }
                }

                var attribute_enabled_before = attribute.enabled;

                // If there are valid options, then update attribute pick list options,
                // and show the attribute row.
                if (options.length > 0) {

                    attributes[index].enabled = true;

                    // Get the field that stores the selected option which is either the pick list
                    // of options or the hidden field for buttons.
                    var option_field = software_$('[name=attribute_' + attribute.id + ']');

                    // If the attribute was disabled before, then we don't care
                    // what was previously selected, so just set the value to blank.
                    if (attribute_enabled_before == false) {
                        var value = '';

                    // Otherwise the attribute was enabled before, so we do care
                    // what the previously value was, so store it, so we can set it later.
                    } else {
                        var value = option_field.val();
                    }

                    var default_option_exists = false;
                    var selected_option_exists = false;

                    // Loop through the options in order to determine if default option exists
                    // and if a selected option exists.
                    software_$.each(options, function(index, option) {
                        if (option.id == attribute.default_option_id) {
                            default_option_exists = true;
                        }

                        if (option.id == value) {
                            selected_option_exists = true;
                        }
                    });

                    var pick_list = software_$('.attribute_' + attribute.id + ' select');

                    if (pick_list.length) {

                        pick_list.empty();

                        // If a selected option does not exist and a default option does not exist,
                        // then add a blank option.
                        if ((selected_option_exists == false) && (default_option_exists == false)) {
                            pick_list.append('<option value=""></option>');
                        }

                        // Loop through the options in order to add them to the pick list.
                        software_$.each(options, function(index, option) {
                            pick_list.append('<option value="' + option.id + '">' + software.h(option.label) + '</option>');
                        });

                        // Select the option that was previously selected before we updated the options.
                        pick_list.val(value);

                        var clear = software_$('.attribute_' + attribute.id + ' .clear');

                        // Hide clear button unbind any click events,
                        // until we find out if it is necessary to show it.
                        clear.hide();
                        clear.unbind('click');

                        // If an option is selected that is not the blank option or the default option,
                        // then show clear button.
                        if (
                            (value != '')
                            && (value != attribute.default_option_id)
                        ) {
                            // When the user clicks the clear button, then reset the pick list.
                            clear.click(function() {
                                // If the default option exists in the pick list, then select that option.
                                if (default_option_exists == true) {
                                    pick_list.val(attribute.default_option_id);

                                // Otherwise the default option does not exist in the pick list,
                                // so add a blank option and select it.
                                } else {
                                    pick_list.prepend('<option value=""></option>');
                                    pick_list.val('');
                                }

                                // An attribute selection has changed so trigger change event
                                // so all pick lists are updated again.
                                pick_list.trigger('change');
                            });

                            // Show clear button.
                            clear.show();
                        }

                    // Otherwise there must be buttons for options instead of a pick list.
                    } else {

                        // Loop through all options to determine which should be shown or hidden.
                        software_$.each(attribute.options, function(index, option) {

                            var option_button = software_$('.option_' + option.id);

                            // If this is one of the valid options, then show option.
                            if (software.find(options, 'id', option.id)) {

                                // If this is the option that should be selected, then select it.
                                if (option.id == value) {
                                    option_button.addClass('selected');
                                } else {
                                    option_button.removeClass('selected');
                                }

                                option_button.fadeIn();

                            // Otherwise this option is not valid right now, so hide it.
                            } else {
                                option_button.fadeOut();
                            }
                        });

                        // Store the value in the hidden field.
                        option_field.val(value);
                    }

                    software_$('.attribute_' + attribute.id + '.attribute_row').fadeIn();

                    // If there is only one option, and it is not already selected,
                    // and the user has not specifically unselected the pick list recently,
                    // then select it by default, and remember that we need to update again.
                    if (
                        (options.length == 1)
                        && (value != options[0].id)
                        && (attribute.unselected == false)
                    ) {

                        if (pick_list.length) {
                            pick_list.val(options[0].id);

                        } else {
                            software_$('.option_' + options[0].id).addClass('selected');
                            option_field.val(options[0].id);
                        }

                        update_again = true;

                    // Otherwise if there is no selected option, and there is a default option,
                    // then select that option by default, and remember that we need to update again.
                    } else if (
                        (selected_option_exists == false)
                        && (default_option_exists == true)
                    ) {

                        if (pick_list.length) {
                            pick_list.val(attribute.default_option_id);

                        } else {
                            software_$('.option_' + attribute.default_option_id).addClass('selected');
                            option_field.val(attribute.default_option_id);
                        }

                        update_again = true;
                    }

                // Otherwise, there are not any valid options, so hide attribute row.
                } else {
                    attributes[index].enabled = false;

                    software_$('.attribute_' + attribute.id + '.attribute_row').fadeOut();
                }

                if (attribute_enabled_before != attributes[index].enabled) {
                    update_again = true;
                }
            });

            // If the state of an attribute was changed, and we have not
            // already updated too many times, then update everthing again,
            // and exit this function.  We added the number of updates check
            // because it is possible for an admin to setup default options for
            // attributes that conflict with each other which caused endless recursion.
            if ((update_again == true) && (number_of_updates < 5)) {
                update(number_of_updates + 1);
                return;
            }

            // If there is one matched product, then update hidden product field
            // so when the form is submitted, we know which product was matched.
            if (matched_products.length == 1) {
                software_$('.product_id').val(matched_products[0].id);

            // Otherwise one product has not been matched yet, so clear hidden product
            // field value.
            } else {
                software_$('.product_id').val('');
            }

            var image = software_$('.software_catalog_detail .image:first').not('.cross-sell .image');

            // If there is an image in the content, then determine if we should update it.
            if (image.length) {

                // If there is only one matched product, and that product has an image name,
                // then use that product's image name.
                if (
                    (matched_products.length == 1)
                    && (matched_products[0].image_name != '')
                ) {
                    var image_name = matched_products[0].image_name;

                // Otherwise use the default image name for the product group.
                } else {
                    var image_name = default_image_name;
                }

                // The alt text of that product's picture, else what the page
                // printed there. Set with the picture, once the old one is gone.
                if (image.data('pg_drawn_alt') === undefined) {
                    image.data('pg_drawn_alt', image.attr('alt') || '');
                    image.data('pg_alt', (image.attr('data-pg-alt') !== undefined) ? image.attr('data-pg-alt') : image.data('pg_drawn_alt'));
                }

                var image_alt = ((matched_products.length == 1) && (matched_products[0].image_name != ''))
                    ? (matched_products[0].image_alt || '')
                    : image.data('pg_drawn_alt');
                var set_image_alt = function() {
                    if (image_alt || (image.attr('data-pg-alt') !== undefined)) {
                        image.attr('data-pg-alt', image.data('pg_alt'));
                        image.attr('alt', image_alt || image.data('pg_alt'));
                    }
                };

                if (image_name == current_image_name) {
                    set_image_alt();
                }

                // If the new image name is different from the current image name,
                // then update the image.
                if (image_name != current_image_name) {

                    // If an image name was found, then fade out the current image,
                    // update the source, and then fade in the new image.
                    if (image_name != '') {
                        image.fadeOut(function() {
                            image.attr('src', software_path + encodeURI(image_name));
                            set_image_alt();
                        }).fadeIn();

                    // Otherwise there is no image name, so hide the image.
                    } else {
                        image.fadeOut();
                    }

                    current_image_name = image_name;

                }
            }

            var short_description_container = software_$('.software_catalog_detail .short_description:first');

            // If there is a short description container in the content, then determine if we should update it.
            if (short_description_container.length) {

                // If there is only one matched product, and that product has a short description,
                // then use that product's short description.
                if (
                    (matched_products.length == 1)
                    && (matched_products[0].short_description != '')
                ) {
                    var short_description = matched_products[0].short_description;

                // Otherwise use the default short description for the product group.
                } else {
                    var short_description = default_short_description;
                }

                // If the new short description is different from the current short description,
                // then update the short description.
                if (short_description != current_short_description) {

                    // If a short description was found, then fade out the current short description,
                    // update the content, and then fade in the new short description.
                    if (short_description != '') {
                        short_description_container.fadeOut(function() {
                            short_description_container.html(software.h(short_description));
                            short_description_container.trigger('content_change');
                        }).fadeIn();

                    // Otherwise there is no short description, so hide it
                    // and then clear the content.
                    } else {
                        short_description_container.fadeOut(function() {
                            short_description_container.html('');
                            short_description_container.trigger('content_change');
                        });
                    }

                    current_short_description = short_description;

                }
            }

            // The chosen product's pre-order note ("Pre-order, ships from <date>"),
            // none while more than one product still matches.
            software_$('.software_catalog_detail .preorder_label:first').text(
                (matched_products.length == 1) ? (matched_products[0].preorder_label || '') : ''
            );
            // The most one customer can buy of it, by the same rule.
            software_$('.software_catalog_detail .customer_quantity_label:first').text(
                (matched_products.length == 1) ? (matched_products[0].customer_quantity_label || '') : ''
            );

            // What only the chosen product is (its options of an attribute a product can have several of).
            software_$('.software_catalog_detail [data-pg-quality-of]').each(function() {
                this.hidden = (matched_products.length != 1) || (this.getAttribute('data-pg-quality-of') != matched_products[0].id);
            });

            // The answer about a product picked before this one is dropped.
            var asked = ++product_asked;

            // If there is only one matched product, and it is different from the
            // current matched product, then get product info.
            if (
                (matched_products.length == 1)
                && (matched_products[0].id != current_product_id)
            ) {
                var product = matched_products[0];

                // Use AJAX to get various product info.
                software_$.ajax({
                    contentType: 'application/json',
                    url: software_path + software_directory + '/api.php',
                    data: JSON.stringify({
                        action: 'get_product',
                        product: {id: product.id}
                    }),
                    type: 'POST',
                    // Without an answer the texts of the product picked before
                    // do not stay under this one's name.
                    error: function() {
                        this.success(null);
                    },
                    success: function(response) {
                        if (asked != product_asked) {
                            return;
                        }

                        // A product that is gone answers with an error and no
                        // product: the default texts, and it is asked for again
                        // at the next choice.
                        product = (response && response.product) || {id: 0, full_description: '', details: '', code: ''};

                        // If there is a full description for the product, then use it.
                        if ((product.full_description != '') && (product.full_description != '<p></p>')) {
                            var full_description = product.full_description;

                        // Otherwise the product does not have a full description so use the default.
                        } else  {
                            var full_description = default_full_description;
                        }

                        // if the inventory is enabled for the product,
                        // and the product is out of stock,
                        // and there is an out of stock message
                        // then append out of stock message to full description
                        if (
                            (product.inventory == 1)
                            && (product.inventory_quantity == 0)
                            && (product.out_of_stock_message != '')
                            && (product.out_of_stock_message != '<p></p>')
                        ) {
                            full_description += ' ' + product.out_of_stock_message;
                        }

                        full_description = full_description.replace(/{path}/g, software_path);

                        // If the full description is different from the current full description,
                        // then update the full description.
                        if (full_description != current_full_description) {
                            software_$('.software_catalog_detail .full_description').fadeOut(function() {
                                software_$(this).html(full_description);
                                software_$(this).trigger('content_change');
                                software.init_accordions('.software_catalog_detail .full_description ul.list-accordion, .software_catalog_detail .full_description ol.list-accordion');
                                software.init_tabs('.software_catalog_detail .full_description ul.list-tabs, .software_catalog_detail .full_description ol.list-tabs');
                            }).fadeIn();

                            current_full_description = full_description;
                        }

                        // If there is a details for the product, then use it.
                        if ((product.details != '') && (product.details != '<p></p>')) {
                            var details = product.details;

                        // Otherwise the product does not have a details so use the default.
                        } else  {
                            var details = default_details;
                        }

                        details = details.replace(/{path}/g, software_path);

                        // If the details is different from the current details,
                        // then update the details.
                        if (details != current_details) {
                            software_$('.software_catalog_detail .details').fadeOut(function() {
                                software_$(this).html(details);
                                software_$(this).trigger('content_change');
                                software.init_accordions('.software_catalog_detail .details ul.list-accordion, .software_catalog_detail .details ol.list-accordion');
                                software.init_tabs('.software_catalog_detail .details ul.list-tabs, .software_catalog_detail .details ol.list-tabs');
                            }).fadeIn();

                            current_details = details;
                        }

                        // If there is code for the product, then use it.
                        if (product.code != '') {
                            var code = product.code;

                        // Otherwise the product does not have code so use the default.
                        } else  {
                            var code = default_code;
                        }

                        code = code.replace(/{path}/g, software_path);

                        // If the code is different from the current code,
                        // then update the code.
                        if (code != current_code) {
                            software_$('.software_catalog_detail .code').fadeOut(function() {
                                software_$(this).html(code);
                                software_$(this).trigger('content_change');
                            }).fadeIn();

                            current_code = code;
                        }

                        // Remember that the full description, details, and code have been updated
                        // for this product, so we don't have to do it again for the same product.
                        current_product_id = product.id;
                    }
                });

            // Otherwise, if there is not one matched product, and this state is different
            // from last time, or this is the first time this function has run,
            // then update default values.
            } else if (
                (matched_products.length != 1)
                &&
                (
                    (current_product_id != 0)
                    ||
                    (
                        (current_full_description == '')
                        && (current_details == '')
                        && (current_code == '')
                    )
                )
            ) {
                var full_description = default_full_description;

                // If the full description is different from the current full description,
                // then update the full description.
                if (full_description != current_full_description) {
                    software_$('.software_catalog_detail .full_description').fadeOut(function() {
                        software_$(this).html(full_description);
                        software_$(this).trigger('content_change');
                        software.init_accordions('.software_catalog_detail .full_description ul.list-accordion, .software_catalog_detail .full_description ol.list-accordion');
                        software.init_tabs('.software_catalog_detail .full_description ul.list-tabs, .software_catalog_detail .full_description ol.list-tabs');
                    }).fadeIn();

                    current_full_description = full_description;
                }

                var details = default_details;

                // If the details is different from the current details,
                // then update the details.
                if (details != current_details) {
                    software_$('.software_catalog_detail .details').fadeOut(function() {
                        software_$(this).html(details);
                        software_$(this).trigger('content_change');
                        software.init_accordions('.software_catalog_detail .details ul.list-accordion, .software_catalog_detail .details ol.list-accordion');
                        software.init_tabs('.software_catalog_detail .details ul.list-tabs, .software_catalog_detail .details ol.list-tabs');
                    }).fadeIn();

                    current_details = details;
                }

                var code = default_code;

                // If the code is different from the current code,
                // then update the code.
                if (code != current_code) {
                    software_$('.software_catalog_detail .code').fadeOut(function() {
                        software_$(this).html(code);
                        software_$(this).trigger('content_change');
                    }).fadeIn();

                    current_code = code;
                }

                // Remember that the full description, details, and code have been updated
                // to the default, so we don't have to set the default values again.
                current_product_id = 0;
            }

            var output_price = '';

            // If there is at least one matched product, then get price.
            if (matched_products.length > 0) {
                var smallest_price = 0;
                var largest_price = 0;
                var first_product = true;
                var number_of_products = 0;
                var discounted_products_exist = false;
                var original_price = 0;
                // "Tax included" from the server, on each product whose price holds its tax.
                var tax_note = '';
                // The price per kilo, litre, metre or piece of the cheapest product, written
                // by the server; none when products at that price do not say the same.
                var unit_price_note = '';

                // Loop through the matched products in order to calculate the new price range.
                software_$.each(matched_products, function(index, product) {
                    // If this is a donation product, then skip to next product.
                    if (product.selection_type == 'donation') {
                        return true;
                    }

                    number_of_products++;
                    tax_note = tax_note || product.tax_note || '';

                    var price = parseInt(product.price);

                    // If this product is discounted, then remember that.
                    if (discounted_product_prices[product.id]) {
                        discounted_products_exist = true;
                        original_price = price;
                        price = parseInt(discounted_product_prices[product.id]);
                    }

                    // If this is the first product,
                    // then set both the smallest and largest prices to this product's prices.
                    if (first_product == true) {
                        smallest_price = price;
                        largest_price = price;
                        unit_price_note = product.unit_price_note || '';
                        first_product = false;

                    // Otherwise, this is not the first product,
                    // so determine if we should update prices.
                    } else {
                        if (price < smallest_price) {
                            smallest_price = price;
                            unit_price_note = product.unit_price_note || '';
                        } else if ((price == smallest_price) && (unit_price_note != (product.unit_price_note || ''))) {
                            unit_price_note = '';
                        }

                        if (price > largest_price) {
                            largest_price = price;
                        }
                    }
                });

                // If there is at least one product that is not a donation product,
                // then get price.
                if (number_of_products > 0) {
                    // If the smallest and largest price is the same, then show one price.
                    if (smallest_price == largest_price) {
                        // If there is only one product and it is discounted,
                        // then show original price and discounted price.
                        if ((number_of_products == 1) && (discounted_products_exist == true)) {

                            var original_price = software_money_figure(original_price / 100 * visitor_currency_exchange_rate, visitor_currency_code_for_output);
                            var discounted_price = software_money_figure(smallest_price / 100 * visitor_currency_exchange_rate, visitor_currency_code_for_output);

                            output_price =
                                '<span style="text-decoration: line-through; white-space: nowrap">' + software_place_money(original_price, visitor_currency_symbol, visitor_currency_code_for_output) + '</span>\
                                <span style="white-space: nowrap" class="software_discounted_price">' + software_place_money(discounted_price, visitor_currency_symbol, visitor_currency_code_for_output) + '</span>';
                            
                        // Otherwise there is more than one product or there are no discounted products,
                        // so prepare to just show original price.
                        } else {
                            var output_discount_class = '';

                            // If there is a discounted product, then add discount class.
                            if (discounted_products_exist == true) {
                                output_discount_class = ' class="software_discounted_price"';
                            }

                            var price = software_money_figure(smallest_price / 100 * visitor_currency_exchange_rate, visitor_currency_code_for_output);

                            output_price = '<span style="white-space: nowrap"' + output_discount_class + '>' + software_place_money(price, visitor_currency_symbol, visitor_currency_code_for_output) + '</span>';
                        }

                    // Otherwise the smallest and largest prices are different so show a range.
                    } else {
                        var output_discount_container_start = '';
                        var output_discount_container_end = '';

                        // If there is a discounted product, then output discount container.
                        if (discounted_products_exist == true) {
                            output_discount_container_start = '<span class="software_discounted_price">';
                            output_discount_container_end = '</span>';
                        }

                        var output_smallest_price = software_money_figure(smallest_price / 100 * visitor_currency_exchange_rate, visitor_currency_code_for_output);
                        var output_largest_price = software_money_figure(largest_price / 100 * visitor_currency_exchange_rate, visitor_currency_code_for_output);

                        output_price =
                            output_discount_container_start +
                                '<span style="white-space: nowrap">' + software_place_money(output_smallest_price, visitor_currency_symbol) + '</span> - \
                                <span style="white-space: nowrap">' + software_place_money(output_largest_price, visitor_currency_symbol, visitor_currency_code_for_output) + '</span>' +
                            output_discount_container_end;
                    }

                    output_price += unit_price_note + tax_note;
                }
            }

            var price_container = software_$('.software_catalog_detail .price:first');

            // If a price was found, then determine if we need to update price.
            if (output_price != '') {
                // If the price has changed then fade out current price and fade in new price.
                if (output_price != current_price) {
                    price_container.fadeOut(function() {
                        price_container.html(output_price);
                    }).fadeIn();

                    current_price = output_price;
                }

            // Otherwise there is no price info, so hide it, and remove content.
            } else {
                price_container.fadeOut(function() {
                    price_container.html('');
                });

                current_price = '';
            }

            // Store matched products globally and trigger event, so that cross-sell can update,
            // based on the new matched products from the customer's attribute selection.
            software.matched_products = matched_products;
            software_$('body').trigger('attribute_update');
    
            // If edit mode is enabled, then show attribute helper.
            if (software_$('.edit_mode').length) {
                // If the attribute helper does not exist yet, then create it.
                if (!software_$('.attribute_helper').length) {
                    var attribute_helper = software_$(
                        '<div class="attribute_helper" style="border: 2px #69A823 solid; margin: 2.5em .5em 1em .5em">\
                            <div class="title" style="background-color: #69A823; color: white; padding: .25em .5em">' + lang('Attribute Helper') + ': <span class="number_of_products"></span> &nbsp;<span class="arrow">&#9660;</span></div>\
                            <div class="products" style="display: none; background-color: white; padding: .25em .5em">\
                                <table style="width: 100%">\
                                    <tbody></tbody>\
                                </table>\
                            </div>\
                        </div>');

                    // Add the helper at the top of the catalog detail.
                    software_$('.software_catalog_detail').prepend(attribute_helper);

                    // Change the cursor to a pointer when the user hovers over the title.
                    software_$('.attribute_helper .title').css('cursor', 'pointer');

                    software_$('.attribute_helper .title').click(function() {
                        if (software_$('.attribute_helper .products').is(':visible')) {
                            software_$('.attribute_helper .products').slideUp();
                            software_$('.attribute_helper .arrow').html('&#9660;');

                        } else {
                            software_$('.attribute_helper .products').slideDown();
                            software_$('.attribute_helper .arrow').html('&#9650;');
                        }
                    });
                }

                
                var output_matched_product_attribute_helper_content = '';

                if (matched_products.length != 1) {
                    output_matched_product_attribute_helper_content =  matched_products.length + ' ' + lang('products matched');
                }else{
                    output_matched_product_attribute_helper_content =  matched_products.length + ' ' + lang('product matched');
                }

                // Update the helper title so it contains the number of matched products.
                software_$('.attribute_helper .title .number_of_products').html(output_matched_product_attribute_helper_content);
                    

                // Clear the current list of products.
                software_$('.attribute_helper .products tbody').html('');

                // Loop through the matched products in order to add them to helper.
                software_$.each(matched_products, function(index, product) {
                    var output_product = software.h(product.name);

                    if (product.short_description != '') {
                        if (output_product != '') {
                            output_product += ' - ';
                        }

                        output_product += software.h(product.short_description);
                    }

                    // Add product to list of products.
                    software_$('.attribute_helper .products tbody').append(
                        '<tr class="product_' + product.id + '" style="color: #69A823; cursor: pointer">\
                            <td style="padding: .15em; text-align: left; vertical-align: middle">' + output_product + '</td>\
                            <td style="padding: .15em; text-align: left; vertical-align: middle">' + product.relative_time + '</td>\
                        </tr>');

                    // When a user clicks the product row, then send user to edit the product.
                    software_$('.attribute_helper .products .product_' + product.id).click(function() {
                        window.location.href = software_path + software_directory + '/edit_product.php?id=' + product.id + '&send_to=' + software.h(encodeURIComponent(window.location.pathname + window.location.search));
                    });
                });
            }
        }
    },

    init_quick_add: function() {

        software_$('#quick_add_product_id').change(function() {
            change_quick_add_product_id(this.options[this.selectedIndex].value);
        });

        // Remember the quantity so that we can set the quantity back.
        var quantity = software_$('#quick_add_quantity').val();

        software_$('#quick_add_product_id').trigger('change');

        // Set quantity back to what it was when page was originall loaded,
        // in case there was an error and we need to show the quantity that
        // the customer originally entered and not the default quantity
        // for the product.
        software_$('#quick_add_quantity').val(quantity);

    },

    // The address of one comment of a thread drawn in pages: the page asked
    // for by number gives way to the comment, whose page the server works out.
    comment_part_url: function(address, id) {

        var parts = address.split('#')[0].split('?');
        var path = parts.shift();
        var query = [];

        software_$.each(parts.join('?').split('&'), function(index, pair) {
            var name = pair.split('=')[0];

            if ((pair !== '') && (name !== 'comment') && (name !== 'comments_page')) {
                query.push(pair);
            }
        });

        query.push('comment=' + id);

        return path + '?' + query.join('&') + '#c-' + id;

    },

    init_share_comment: function(properties) {

        var comment_label = properties.comment_label;

        // A link that names a comment only by its anchor, from before the
        // thread was drawn in pages: when the comment is not on this page,
        // open the page that holds it.
        var linked = properties.in_parts ? /^#c-([0-9]{1,10})$/.exec(window.location.hash) : null;

        if (linked && !document.getElementById('c-' + linked[1])) {

            var linked_url = software.comment_part_url(window.location.href, linked[1]);

            if (linked_url !== window.location.href) {
                window.location.replace(linked_url);
            }
        }

        software_$('.comment .share').click(function () {

            var width = software_$(window).width() * .75;

            var id = software_$(this).attr('data-id');

            // Prepare URL by removing current fragment and adding comment fragment.
            var url = properties.in_parts
                ? software.comment_part_url(window.location.href, id)
                : window.location.href.split('#')[0] + '#c-' + id;

            // Create unique id from number of milliseconds since epoch
            // so that multiple dialogs can exist at once.
            var date = new Date;
            var unique_id = date.getTime();

            var share_comment = software_$(
                '<div\
                    id="software_dialog_' + unique_id + '"\
                    style="display: none; padding: 1em"\
                >\
                    <div style="margin-bottom: 1em">\
                        <input type="text" style="width: 100%" value="' + software.h(url) + '">\
                    </div>\
                    \
                    <div>\
                        <button class="copy software_button_small_primary btn btn-sm btn-primary">\
                        ' + lang('Copy to Clipboard') + '\
                        </button>&nbsp;\
                        <button class="cancel software_button_small_secondary btn btn-sm btn-default btn-secondary">\
                            ' + lang('Cancel') + '\
                        </button>\
                    </div>\
                </div>');

            software_$('body').append(share_comment);

            // Open jQuery dialog.
            software_$('#software_dialog_' + unique_id).dialog({

                autoOpen: true,

                open: function() {

                    var text_box = software_$('.share_comment input');

                    text_box[0].select();

                    text_box.click(function () {
                        this.select();
                    });

                    var copy_button = software_$('.share_comment .copy');

                    copy_button.click(function () {

                        text_box[0].select();

                        document.execCommand('copy');

                        software_$('#software_dialog_' + unique_id).dialog('close');

                    });

                    var cancel_button = software_$('.share_comment .cancel');

                    cancel_button.click(function () {
                        software_$('#software_dialog_' + unique_id).dialog('close');
                    });

                    software_$('.ui-widget-overlay').bind('click', function() {
                        software_$('#software_dialog_' + unique_id).dialog('close');
                    });

                },

                close: function() {
                    // Remove iframe and iframe container.
                    software_$('#software_dialog_' + unique_id).remove();
                    software_$('#software_dialog_' + unique_id + '_container').remove();
                },

                dialogClass: 'software mobile_dialog share_comment',
                modal: true,
                title: lang('Share') + ': ' + software.h(comment_label),
                width: width,
                show: {effect: 'fade'},
                hide: {effect: 'fade'}

            });

        });

    },

    // Used by express order to get shipping methods and show them for the address and arrival date
    // that the visitor entered.

    init_shipping: function(properties) {

        var ship_to_id = properties.ship_to_id;
        var prefix = properties.prefix;
        var selected_method_id = properties.selected_method_id;

        var message = software_$('#' + prefix + 'message');
        message.hide();

        var heading = software_$('#' + prefix + 'method_heading');
        heading.hide();

        var methods = software_$('#' + prefix + 'methods');
        methods.hide();

        // If the methods container is a table, then set the methods body to the tbody, so that we
        // can later easily remove all rows in the table without affecting the heading row, which
        // can be isolated in a thead.
        if (methods.is('table')) {
            var methods_body = software_$('tbody', methods);

        // Otherwise the methods container is some other type of element, like a div,
        // so set the methods body to the same methods container, because we don't need to worry
        // about preserving the heading row.
        } else {
            var methods_body = methods;
        }
        
        var row_content = software_$('.method_row', methods).prop('outerHTML');

        // Prepare a variable to remember the old request, so we can compare to the new request,
        // to determine if an API request is necessary.
        var old_request = '';

        // The number of the last request, so the answer to an earlier one, whose address is no
        // longer the one on the page, is not drawn.
        var request_number = 0;

        // Waits for the visitor to stop typing, or to ask again after a lost connection.
        var update_timer;

        // Sets what this recipient's shipping adds to the totals.
        function set_shipping_cost(cost) {

            // If there is a gift card discount or surcharge, then we don't need to do
            // anything because we don't currently support dynamically updating
            // totals for those two features.
            if (software.gift_card_discount || software.surcharge) {
                return;
            }

            software.recipients = software.recipients || {};
            software.recipients[ship_to_id] = software.recipients[ship_to_id] || {};
            software.recipients[ship_to_id].shipping_cost = cost;

            update_totals();
        }

        // With no method ticked, takes the shipping of the earlier one out of the totals.
        function clear_shipping_cost() {
            if (selected_method_id > 0 || (software.recipients && software.recipients[ship_to_id])) {
                set_shipping_cost(0);
            }
        }

        // The address on the page is not complete: no request belongs to it.
        function forget_request() {
            old_request = '';
            request_number++;
        }

        function update_shipping_methods() {

            // The address is read now, so nothing is left to wait for.
            clearTimeout(update_timer);

            var address_1 = software_$('[name=' + prefix + 'address_1]').val();

            // Get state field, because we need to check later if it is required.
            var state_field = software_$('[name=' + prefix + 'state]');
            var state = state_field.val();
            
            // Get zip code field, because we need to check later if it is required.
            var zip_code_field = software_$('[name=' + prefix + 'zip_code]');
            var zip_code = zip_code_field.val();

            var country = software_$('[name=' + prefix + 'country]').val();

            // If any of the fields that affect shipping methods are not complete yet, then abort.
            // The special logic for state & zip is necessary because the state & zip is only
            // required for certain countries.
            if (
                !address_1
                || !country
                || (!state && state_field.prop('required'))
                || (!zip_code && zip_code_field.prop('required'))
            ) {
                forget_request();
                return;
            }

            var arrival_date_id = 0
            var arrival_date = '';

            // If there are arrival dates then deal with them
            if (software_$('[name=' + prefix + 'arrival_date]').length) {

                arrival_date_id = software_$('[name=' + prefix + 'arrival_date]:checked').val();

                if (!arrival_date_id) {
                    forget_request();
                    return;
                }

                var custom_arrival_date_field =
                    software_$('[name=' + prefix + 'custom_arrival_date_' + arrival_date_id + ']');

                if (custom_arrival_date_field.length) {

                    arrival_date = custom_arrival_date_field.val();

                    if (!arrival_date) {
                        forget_request();
                        return;
                    }
                }
            }

            // Prepare data for API request.
            var request = {
                action: 'get_shipping_methods',
                ship_to_id: ship_to_id,
                address_1: address_1,
                state: state,
                zip_code: zip_code,
                country: country,
                arrival_date_id: arrival_date_id,
                arrival_date: arrival_date};

            // If the new request is the same as the old request, then we don't need to do anything.
            if (JSON.stringify(request) === old_request) {
                return;
            }

            old_request = JSON.stringify(request);
            request.chosen_method_id = selected_method_id;
            request_number++;

            var this_request_number = request_number;

            // Send the address info and arrival date to the API in order to get shipping methods
            var get_shipping_methods = software_$.ajax({
                contentType: 'application/json',
                url: software_path + software_directory + '/api.php',
                data: JSON.stringify(request),
                type: 'POST'});

            // When the methods cannot be read (e.g. the connection is gone), then take the methods
            // of the earlier address off the page, say so, and ask for this address again later.
            get_shipping_methods.fail(function(xhr) {

                if (this_request_number != request_number) {
                    return;
                }

                old_request = '';

                heading.fadeOut();
                methods.fadeOut(function() {

                    if (this_request_number != request_number) {
                        return;
                    }

                    methods_body.empty();
                    message.html(software.h(lang('The shipping methods cannot be read now. They will be asked for again when there is a connection.')));
                    message.fadeIn();
                });

                // The browser does not always report that the connection is back, so when no server
                // was reached at all, then also ask again after a while.
                if (!xhr.status) {
                    update_timer = setTimeout(update_shipping_methods, 10000);
                }
            });

            get_shipping_methods.done(function(response) {

                if (this_request_number != request_number) {
                    return;
                }

                message.fadeOut();
                heading.fadeOut();
                methods.fadeOut(function() {

                    // The address might have been changed while the old methods faded out.
                    if (this_request_number != request_number) {
                        return;
                    }

                    methods_body.empty();

                    if (response.status == 'error') {
                        message.html(software.h(response.message));
                        message.fadeIn();
                        clear_shipping_cost();
                        return;
                    }

                    var shipping_methods = response.shipping_methods;

                    software_$.each(shipping_methods, function(index, shipping_method) {

                        var row = software_$(row_content);

                        var radio_button = software_$('input', row);

                        radio_button.prop('name', prefix + 'method');
                        radio_button.prop('value', shipping_method.id);

                        // The server says which method is ticked: the visitor's own or a
                        // single one that sends the goods (pg_shipping_method_choice()).
                        if (shipping_method.id == response.choice.chosen) {
                            radio_button.prop('checked', true);
                            set_shipping_cost(shipping_method.cost);
                        }

                        radio_button.prop('required', true);

                        software_$('.name', row).html(software.h(shipping_method.name));
                        software_$('.cost', row).html(shipping_method.cost_info);
                        software_$('.description', row).html(software.h(shipping_method.description));

                        if (shipping_method.protected) {
                            row.addClass('protected');
                        }

                        // Hide delivery date container, so we don't show an empty container, until
                        // the delivery is requested further below.
                        software_$('.delivery_date', row).hide();

                        methods_body.append(row);

                        // If the arrival date is not "at once" or there is no service, or the
                        // service is UPS (we don't support real-time delivery date for UPS), then
                        // we are done (don't need to get delivery date), so move to next shipping
                        // method.
                        if (
                            (response.arrival_date != '0000-00-00')
                            || (!shipping_method.service)
                            || (shipping_method.service.substr(0, 3) == 'ups')
                        ) {
                            return true;
                        }

                        // Otherwise we need to get the delivery date.

                        var get_delivery_date = software_$.ajax({
                            contentType: 'application/json',
                            url: software_path + software_directory + '/api.php',
                            data: JSON.stringify({
                                action: 'get_delivery_date',
                                ship_to_id: ship_to_id,
                                shipping_method: {id: shipping_method.id},
                                zip_code: zip_code,
                                country: country,
                                only_from_carrier: true,
                                formatted: true}),
                            type: 'POST'});

                        get_delivery_date.done(function(response) {

                            // If there was a problem getting the delivery date, then just return
                            // and don't do anything.
                            if (!response.delivery_date_info) {
                                return;
                            }

                            // Fade out any content that designer has marked to be hidden after a
                            // delivery date is found.
                            software_$('.delivery_date_hide', row).fadeOut();

                            // Insert date into HTML.
                            software_$('.date', row).html(response.delivery_date_info);

                            // Fade in the delivery date container.
                            software_$('.delivery_date', row).fadeIn();
                        });
                    });

                    // When the visitor selects a shipping method, then remember that method
                    // for the future, so if the methods are updated, the selected method
                    // from the past can be auto-selected for the visitor. A click on the method
                    // the page has ticked already is a choice too, and sends no change.
                    software_$('[name=' + prefix + 'method]').on('change click', function () {
                        selected_method_id = software_$('[name=' + prefix + 'method]:checked').val();
                        message.fadeOut();
                        set_shipping_cost(software.find(shipping_methods, 'id', selected_method_id).cost);
                    });

                    // The visitor's method is gone: the page says so.
                    if (response.choice.notice) {
                        message.html(software.h(response.choice.notice));
                        message.fadeIn();
                    }

                    if (!response.choice.chosen) {
                        clear_shipping_cost();
                    }

                    heading.fadeIn();
                    methods.fadeIn();
                });
            });
        }

        // Update now for the first time when the page is first loaded
        update_shipping_methods();

        // When a field, that affects shipping methods, is changed, then update shipping methods.
        // A field that is left unchanged only asks again for an address whose methods could not be
        // read.
        software_$(
            '[name=' + prefix + 'address_1],\
            #' + prefix + 'state_text_box,\
            #' + prefix + 'state_pick_list,\
            [name=' + prefix + 'zip_code],\
            [name=' + prefix + 'country],\
            [name=' + prefix + 'arrival_date],\
            [name^=' + prefix + 'custom_arrival_date]'
        ).on('change blur', update_shipping_methods);

        software_$(window).on('online', update_shipping_methods);

        // JS only triggers a change event for text boxes when the user removes focus from the field.
        // A change event is not triggered as the user types or when the user is done typing. So,
        // we add a solution for them, using the input event, so that the methods are updated any
        // time a user types, pastes, deletes, and etc. in the field.  We only update after a 2
        // second delay of inactivity, when the user is done typing, so we don't update too often
        // for performance reasons.

        software_$(
            '[name=' + prefix + 'address_1],\
            #' + prefix + 'state_text_box,\
            [name=' + prefix + 'zip_code],\
            [name^=' + prefix + 'custom_arrival_date]'
        ).on('input', function() {
            clearTimeout(update_timer);
            update_timer = setTimeout(update_shipping_methods, 2000);
        });

        // Update shipping and total in total area.

        function update_totals() {

            var shipping_container = software_$('.shipping');
            var total_container = software_$('.total');

            // If the shipping container or total container does not exist, then we don't need to
            // update totals.
            if (!shipping_container.length || !total_container.length) {
                return;
            }

            // Loop through the recipients in order to calculate the total shipping cost.

            var shipping = 0;

            software_$.each(software.recipients, function(index, recipient) {
                shipping += recipient.shipping_cost;
            });

            // If the total shipping cost is the same as before, then we don't need to do anything.
            if (shipping == software.shipping) {
                return;
            }

            // Fade out and then fade in new shipping total.

            software.shipping = shipping;

            shipping_container.fadeOut(function () {
                shipping_container.html(software.prepare_price({price: shipping}));
                shipping_container.fadeIn();
            });

            // Fade out and then fade in new total.

            var total = software.total_without_shipping + shipping;

            total_container.fadeOut(function () {
                total_container.html(software.prepare_price({price: total}));
                total_container.fadeIn();
            });

            // Fade out and then fade in new base currency total, if it exists.

            var base_currency_total_container = software_$('.base_currency_total');

            if (base_currency_total_container.length) {

                base_currency_total_container.fadeOut(function () {

                    base_currency_total_container.html(software.prepare_price({
                        symbol: software.base_currency_symbol,
                        price: total,
                        base_price: true,
                        code: software.base_currency_code}));

                    base_currency_total_container.fadeIn();
                });
            }

            // Update hidden field with total, so when the order is submitted, we can check if the
            // total has changed from what the customer saw, so we can alert customer.  We use
            // toFixed(2) in order to just include 2 decimal places because the total might be
            // a floating point number with many decimal places.
            software_$('input[name=total]').val(total.toFixed(2));
        }
    },

    tab_count: 0,

    init_tabs: function(selector) {
        if (typeof selector === 'undefined') {
            selector = 'ul.list-tabs, ol.list-tabs';
        }

        // Loop through all tab unordered and ordered lists in order to prepare tabs.
        software_$(selector).each(function() {
            // Store list in variable because we will reference it multiple times.
            var list = software_$(this);

            // If tabs have already been enabled for this list, then skip to the next list.
            // This is necessary because on the catalog detail screen,
            // we dynamically load full description and etc. and then enable tabs,
            // however the default enable tabs process for a page also tries to enable
            // tabs, so tabs were being enabled twice before we added this check.
            if (list.parent().hasClass('software_list_tabs_container')) {
                return true;
            }

            // Add a div around the list, because jQuery requires that for tabs.
            list.wrap('<div class="software_list_tabs_container" />');

            // Loop through all list items in order to prepare them.
            list.children('li').each(function() {
                // Store list item in variable because we will reference it multiple times.
                var li = software_$(this);

                // Store anchor in variable before we remove it, because we will need to add it back later.
                var anchor = li.find('a:first');

                // Remove anchor so we can isolate the rest of the content and move it into a div.
                anchor.remove();

                // Remove line break that might exist at the beginning of the list item content.
                li.find(':first').filter('br').remove();

                // Get item content without anchor. We will use this later.
                var item_content = li.html();

                // Remove all content from the list item.
                li.empty();

                // Increase the item count in order to have a unique ID for the item.
                software.tab_count++;

                // Prepare item id which will be used in anchor's href and the id of the item's div.
                var item_id = 'list_tab_item_' + software.tab_count;

                // Update href for anchor so that it will be connected to the item's div.
                anchor.attr('href', '#' + item_id);

                // Add anchor back into list item content. It will be the only content in the list item.
                li.append(anchor);

                // Prepare content for item's div.
                item_content = '<div id="' + item_id + '" class="item_content">' + item_content + '</div>';

                // Add div for item below list.
                list.parent().append(item_content);
            });
            
            // Add jQuery tab effect to list.
            list.parent().tabs();
        });
    },

    inline_editing: {
        cancel: function() {
            var length = software.inline_editing.regions.length;

            for (var i = 0; i < length; i++) {
                var container_id = software.inline_editing.regions[i].container_id;

                if (CKEDITOR.instances[container_id].checkDirty() == true) {
                    CKEDITOR.instances[container_id].setData(software.inline_editing.regions[i].content);
                    
                    CKEDITOR.instances[container_id].resetDirty();
                    

                    CKEDITOR.instances[container_id].once('change', function() {
                        software.inline_editing.show_buttons();
                    });
                }
            }

            // If there is an active confirmation, then remove it.
            if (software_$('#software_inline_editing_confirmation').length) {
                software_$('#software_inline_editing_confirmation').remove();
            }

            // Prepare cancel confirmation message.
            software_$('body').append('\
                <div id="software_inline_editing_confirmation" style="background-color: #edfced; border-bottom: 1px solid #428221; border-left: 1px solid #428221; border-right: 1px solid #428221; border-bottom-left-radius: 7px; border-bottom-right-radius: 7px; color: #428221; display: none; font-family: \'Lucida Grande\',\'Lucida Sans Unicode\',\'Lucida Sans\',Lucida,Arial,Verdana,sans-serif; left: 0; margin-left: auto; margin-right: auto; padding: .5em; position: fixed; right: 0; text-align: center; top: 0; width: 40%; z-index: 2147483647">\
                    <img src="' + software_path + software_directory + '/assets/images/icon_notice.png" width="16" height="16" alt="' + lang('Notice') + '" title="" style="margin-right: 7px; margin-bottom: 2px; vertical-align: middle" /><span style="font-size: 14px; font-weight: bold">' + lang('Notice') + ':</span> <span style="font-size: 13px">' + lang('Your updates have been <strong>canceled</strong>') + '.</span>\
                </div>');

            // Slide down cancel confirmation message, wait a few seconds, slide it back up, and then remove it.
            software_$('#software_inline_editing_confirmation').slideDown('slow').delay(3000).slideUp('slow', function() {software_$(this).remove()});

            // Slide save & cancel buttons out of view, to the right.
            software_$('#software_inline_editing_buttons').hide('slide', {direction: 'up'});
        },

        init_region: function(properties) {
            var container_id = properties.container_id;
            var type = properties.type;
            var id = properties.id;
            var order = properties.order;
            var collection = properties.collection;
            var count = properties.count;

            switch (type) {
                case 'page':
                    software.inline_editing.regions.push({container_id: container_id, type: type, id: id, order: order, collection: collection, count: count, content: document.getElementById(container_id).innerHTML});
                    break;

                case 'common':
                case 'system_region_header':
                case 'system_region_footer':
                    software.inline_editing.regions.push({container_id: container_id, type: type, id: id, count: count, content: document.getElementById(container_id).innerHTML});
                    break;
            }

            software_$('#' + container_id).attr('contenteditable','true',);
           
            CKEDITOR.inline(container_id, software_ckeditor_config);
            CKEDITOR.instances[container_id].once('change', function() {
                software.inline_editing.show_buttons();
            });

            switch (type) {
                case 'page':
                    var image_editor_object_type = 'pregion';
                    break;

                case 'common':
                    var image_editor_object_type = 'cregion';
                    break;

                case 'system_region_header':
                    var image_editor_object_type = 'system_region_header';
                    break;

                case 'system_region_footer':
                    var image_editor_object_type = 'system_region_footer';
                    break;
            }

            CKEDITOR.instances[container_id].on('instanceReady', function() {
                software_$('#' + container_id).on('mouseenter', 'img[data-cke-saved-src]', function () {
                    var image = software_$(this);

                    var image_name = software.inline_editing.picture_name(image.attr('src'));

                    // If the picture is one the Artifact Canvas opens by its name,
                    // then continue to show image editor button.
                    if (image_name) {
                        // If the image does not have an image id, then give it an id.
                        // This is necessary because later we will use this id in order to 
                        // hide the corresponding image editor button.
                        if (!image.data('image_id')) {
                            var image_id = ++software.inline_editing.last_image_id;
                            image.data('image_id', image_id);

                        // Otherwise the image already has an image id, so store it.
                        } else {
                            var image_id = image.data('image_id');
                        }

                        // If there is not already an active image editor button for this image,
                        // then create one.
                        if (software_$('#software_image_editor_button_' + image_id).length == 0) {
                            var image_editor_button = software_$('<a href="#" data-pg-image-edit="' + prepare_content_for_html(image_name) + '" data-pg-image-object="' + image_editor_object_type + '" data-pg-image-object-id="' + prepare_content_for_html(String(id)) + '" id="software_image_editor_button_' + image_id + '" style="border: 0; left: ' + image.offset().left + 'px; margin: 0 0 0 1.5em; padding: .15em; position: absolute; text-decoration: none; top: ' + image.offset().top + 'px; z-index: 9" title="' + lang('Edit in Artifact Canvas') + ' (' + prepare_content_for_html(image_name) + ')"><img src="' + software_path + software_directory + '/assets/images/pinegrap-mascot.svg" style="display:block;" width="36" height="36" alt="' + lang('Edit in Artifact Canvas') + '" /></a>').appendTo('body');

                            image_editor_button.on('mouseleave', function () {
                                setTimeout (function () { 
                                    if (
                                        (image.is(':hover') == false)
                                        && (image_editor_button.is(':hover') == false)
                                    ) {
                                        image_editor_button.remove();
                                    }
                                }, 0);
                            });
                        }
                    }
                });

                software_$('#' + container_id).on('mouseleave', 'img[data-cke-saved-src]', function () {
                    var image = software_$(this);

                    var image_id = image.data('image_id');

                    var image_editor_button = software_$('#software_image_editor_button_' + image_id);

                    if (image_editor_button.length) {
                        setTimeout (function () {
                            if (
                                (image.is(':hover') == false)
                                && (image_editor_button.is(':hover') == false)
                            ) {
                                image_editor_button.remove();
                            }
                        }, 0);
                    }
                });
            });

            // If this is the first region, then setup a function that runs when a user
            // attempts to leave page in order to ask for confirmation if there are unsaved changes.
            if (software.inline_editing.regions.length == 1) {
                software_$(window).on('beforeunload', function() {
                    var length = software.inline_editing.regions.length;

                    // Loop through the regions in order to determine if there are unsaved changes.
                    for (var i = 0; i < length; i++) {
                        var container_id = software.inline_editing.regions[i].container_id;

                        if (CKEDITOR.instances[container_id].checkDirty() == true) {
                            return lang('WARNING: If you leave this page, then your unsaved changes will be lost.');
                        }
                    }
                });
            }
        },

        last_image_id: 0,

        // The file name of a picture's address, or '' when the Artifact Canvas
        // cannot open the picture: one of another host, or of another kind.
        // A picture of the site carries its version (?v=), so the query and
        // the fragment are cut before the address is decoded: an encoded ? or
        // # belongs to the name.
        picture_name: function(address) {
            address = String(address || '').trim();

            var url;

            try {
                url = new URL(address, window.location.href);
            } catch (error) {
                return '';
            }

            if (url.host != window.location.host) {
                return '';
            }

            var name = address.split(/[?#]/)[0].split('/').pop();

            // A percent sign that encodes nothing leaves the name as written.
            try {
                name = decodeURIComponent(name);
            } catch (error) {}

            return (/\.(gif|jpe?g|png)$/i).test(name) ? name : '';
        },

        regions: [],

        // A region's content as it is stored: without the version the page's
        // output adds to an address of the site (?v= and the file's change
        // time, pg_version_assets()). Stored, that version would stay when the
        // file is replaced, and browsers would keep showing the old file.
        without_versions: function(content) {
            return String(content).replace(/(\s(?:src|href)=")([^"?#]+)\?v=\d{9,}(?=["#])/g, function(match, start, address) {
                try {
                    return (new URL(address, window.location.href).host == window.location.host) ? start + address : match;
                } catch (error) {
                    return match;
                }
            });
        },

        save: function() {
            // Slide save & cancel buttons out of view, to the right.
            software_$('#software_inline_editing_buttons').hide('slide', {direction: 'up'});

            // If there is an active confirmation, then remove it.
            if (software_$('#software_inline_editing_confirmation').length) {
                software_$('#software_inline_editing_confirmation').remove();
            }

            // Prepare saving confirmation message.
            software_$('body').append('\
                <div id="software_inline_editing_confirmation" class="notice" style="background-color: #edfced; border-bottom: 1px solid #428221; border-left: 1px solid #428221; border-right: 1px solid #428221; border-bottom-left-radius: 7px; border-bottom-right-radius: 7px; color: #428221; display: none; font-family: \'Lucida Grande\',\'Lucida Sans Unicode\',\'Lucida Sans\',Lucida,Arial,Verdana,sans-serif; left: 0; margin-left: auto; margin-right: auto; padding: .5em; position: fixed; right: 0; text-align: center; top: 0; width: 40%; z-index: 2147483647">\
                    <img src="' + software_path + software_directory + '/assets/images/icon_notice.png" width="16" height="16" alt="' + lang('Notice') + '" title="" style="margin-right: 7px; margin-bottom: 2px; vertical-align: middle" /><span style="font-size: 14px; font-weight: bold">' + lang('Notice') + ':</span> <span class="message" style="font-size: 13px">' + lang('Saving... (please wait)') + '</span>\
                </div>');

            // Slide down saving confirmation message.
            software_$('#software_inline_editing_confirmation').slideDown('slow');

            var modified_region_indexes = [];

            var length = software.inline_editing.regions.length;

            for (var index = 0; index < length; index++) {
                var container_id = software.inline_editing.regions[index].container_id;

                if (CKEDITOR.instances[container_id].checkDirty() == true) {
                    modified_region_indexes.push(index);
                }
            }

            var number_of_modified_regions = modified_region_indexes.length;

            if (number_of_modified_regions > 0) {
                var any_region_error;

                var number_of_processed_regions = 0;

                for (var i = 0; i < number_of_modified_regions; i++) {
                    var index = modified_region_indexes[i];

                    var container_id = software.inline_editing.regions[index].container_id;

                    var collection = '';

                    switch (software.inline_editing.regions[index].type) {
                        case 'page':
                            var region_type = 'pregion';
                            var region_order = software.inline_editing.regions[index].order;
                            collection = software.inline_editing.regions[index].collection;
                            break;

                        case 'common':
                            var region_type = 'cregion';
                            var region_order = '';
                            break;

                        case 'system_region_header':
                            var region_type = 'system_region_header';
                            var region_order = '';
                            break;

                        case 'system_region_footer':
                            var region_type = 'system_region_footer';
                            var region_order = '';
                            break;
                    }

                    var content = software.inline_editing.without_versions(CKEDITOR.instances[container_id].getData());

                    software_$.ajax({
                        type: 'POST',
                        url: software_path + software_directory + '/save_region_content.php',
                        data: {
                            inline: 'true',
                            page_id: software_page_id,
                            region_content: content,
                            region_type: region_type,
                            region_id: software.inline_editing.regions[index].id,
                            region_order: region_order,
                            collection: collection,
                            token: software_token
                        },
                        async: true,
                        index: index,
                        complete: function (response, status) {
                            number_of_processed_regions++;

                            var index = this.index;

                            var container_id = software.inline_editing.regions[index].container_id;                            

                            var this_region_error = false;

                            if (status != 'success') {
                                this_region_error = true;
                                any_region_error = true;
                            }

                            if (this_region_error == false) {
                                CKEDITOR.instances[container_id].resetDirty();
                                software.inline_editing.regions[index].content = CKEDITOR.instances[container_id].getData();
                            }

                            // If this is the last AJAX request to complete,
                            // then deal with confirmation and errors.
                            if (number_of_processed_regions == number_of_modified_regions) {
                                if (any_region_error == true) {
                                    software_$('#software_inline_editing_confirmation').remove();

                                    // Prepare error message.
                                    software_$('body').append('\
                                        <div id="software_inline_editing_confirmation" class="error" style="background-color: #fdd5ce; border-bottom: 2px solid red; border-left: 2px solid red; border-right: 2px solid red; border-bottom-left-radius: 7px; border-bottom-right-radius: 7px; color: red; display: none; font-family: \'Lucida Grande\',\'Lucida Sans Unicode\',\'Lucida Sans\',Lucida,Arial,Verdana,sans-serif; left: 0; margin-left: auto; margin-right: auto; padding: .5em; position: fixed; right: 0; text-align: center; top: 0; width: 50%; z-index: 2147483647">\
                                            <img src="' + software_path + software_directory + '/assets/images/icon_error.png" width="16" height="16" alt="' + lang('Error') + '" title="" style="margin-right: 7px; margin-bottom: 2px; vertical-align: middle" /><span style="font-size: 14px; font-weight: bold">' + lang('An error occurred') + ':</span> <span style="font-size: 13px">' + lang('Sorry, your updates could not be saved. Please try again later.') + '</span>\
                                        </div>');

                                    // Slide down saving confirmation message.
                                    software_$('#software_inline_editing_confirmation').slideDown('slow').delay(6000).slideUp('slow', function() {software_$(this).remove()});

                                    software_$('#software_inline_editing_buttons').show('slide', {direction: 'up'});

                                } else {
                                    software_$('#software_inline_editing_confirmation .message').html(lang('Your updates have been <strong>saved</strong>.'));

                                    software_$('#software_inline_editing_confirmation').delay(3000).slideUp('slow', function() {software_$(this).remove()});
                                }
                            }
                        }
                    });

                    CKEDITOR.instances[container_id].once('change', function() {
                        software.inline_editing.show_buttons();
                    });
                }
            }
        },

        show_buttons: function() {
            if (software_$('#software_inline_editing_buttons').length == 0) {
                // The "display: block" in the img tags is necessary to avoid extra space
                // around the save and cancel buttons when there is an HTML 5 doctype.
                software_$('body #software_pinegrap_button_container').append('\
                    <div id="software_inline_editing_buttons">\
                        <span id="software_inline_editing_save_button" title="' + lang('Save current page edits') + ' (Ctrl+S | &#8984;+S)."></span>\
                        <span id="software_inline_editing_cancel_button" title="' + lang('Cancel current page edits.') + '"></span>\
                    </div>');

                software_$('#software_inline_editing_save_button').click(function() {
                    software.inline_editing.save();
                });

                software_$('#software_inline_editing_cancel_button').click(function() {
                    software.inline_editing.cancel();
                });
            }

            if (software_$('#software_inline_editing_buttons').css('display') == 'none') {
                software_$('#software_inline_editing_buttons').show('slide', {direction: 'up'});
            }
        }
    },

    // A kiosk is one browser many people use in turn. Its open tabs work as
    // one: they share the time of the last activity and the id of the present
    // visitor's round through localStorage, so the warning and the reset come
    // only when nobody uses any of them. Without localStorage each tab counts
    // for itself.
    kiosk: {
        // The round: {id, url}. The tab that resets writes a new id without a
        // url; the page the kiosk starts again on fills in its address, which
        // is where the other tabs go. No key when the reset emptied the storage.
        round_key: 'pg_kiosk_round',

        // The time of the last activity in any tab, in milliseconds.
        activity_key: 'pg_kiosk_activity',

        round_id: '',
        last: 0,
        written: 0,
        started: false,
        warning: null,
        ending: '',
        ending_since: 0,
        timer: null,

        init: function() {
            var kiosk = software.kiosk;

            // Scrolling is not listened to by itself: a page that scrolls on
            // its own (a slider) would keep the kiosk from ever being reset.
            // The finger that scrolls sends the touch events.
            ['keydown', 'mousedown', 'mousemove', 'wheel', 'pointerdown', 'touchstart', 'touchmove'].forEach(function(name) {
                document.addEventListener(name, kiosk.touch, {capture: true, passive: true});
            });

            // A page of this site in a frame of a kiosk page is a part of that
            // page: it only passes the activity on.
            if (kiosk.outer()) {
                return;
            }

            var now = Date.now();
            var round = kiosk.read(kiosk.round_key);
            var last = kiosk.read_last(now);
            var over = (software_kiosk_inactivity_time + software_kiosk_dialog_time) * 1000;

            // An unused session that finds the time of a round long over (the
            // browser was closed meanwhile) begins a new round.
            if (!round || !round.id || !round.url || (!software_kiosk_activity && last && (now - last >= over))) {
                round = {
                    id: (round && round.id && !round.url) ? round.id : kiosk.new_id(),
                    url: window.location.href.split('#')[0]
                };
                kiosk.write(kiosk.round_key, round);

                if (!software_kiosk_activity) {
                    kiosk.write(kiosk.activity_key, null);
                    last = 0;
                }
            }

            kiosk.round_id = round.id;
            kiosk.last = last || now;

            // Before the first activity there is nobody to sign out. A page
            // that opens in a used kiosk is activity itself, unless it opens
            // out of sight.
            if (software_kiosk_activity || last) {
                kiosk.start();

                if (!document.hidden) {
                    kiosk.touch();
                }
            }

            window.addEventListener('storage', kiosk.tick);
            document.addEventListener('visibilitychange', kiosk.tick);

            // Back to a page the browser kept: it may be the last visitor's.
            window.addEventListener('pageshow', function(event) {
                if (event.persisted && (kiosk.ending === 'reset')) {
                    kiosk.end();
                } else if (event.persisted) {
                    kiosk.tick();
                }
            });

            kiosk.timer = setInterval(kiosk.tick, 500);
        },

        // The kiosk of the page this one is framed by, or null.
        outer: function() {
            try {
                if ((window.top !== window) && (window.top.software_kiosk == true) && window.top.software.kiosk) {
                    return window.top.software.kiosk;
                }
            } catch (e) {}

            return null;
        },

        read: function(key) {
            try {
                return JSON.parse(window.localStorage.getItem(key));
            } catch (e) {
                return null;
            }
        },

        // Writes a value, or removes it when it is null.
        write: function(key, value) {
            try {
                if (value === null) {
                    window.localStorage.removeItem(key);
                } else {
                    window.localStorage.setItem(key, JSON.stringify(value));
                }
            } catch (e) {}
        },

        // The time of the last activity in any tab, 0 for none. A time to come
        // (the clock was set back) counts as now.
        read_last: function(now) {
            return Math.min(Number(software.kiosk.read(software.kiosk.activity_key)) || 0, now);
        },

        new_id: function() {
            return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
        },

        // Whether another tab has reset the kiosk since this page opened.
        is_over: function() {
            var round = software.kiosk.read(software.kiosk.round_key);

            return !!(round && round.id && (round.id !== software.kiosk.round_id));
        },

        // Somebody uses this tab. Once the warning is open only its buttons
        // answer it.
        touch: function() {
            var kiosk = software.kiosk;
            var outer = kiosk.outer();

            if (outer) {
                outer.touch();
                return;
            }

            if (kiosk.warning || kiosk.ending || kiosk.is_over()) {
                return;
            }

            var now = Date.now();

            kiosk.last = now;

            // Moving the mouse sends many events a second.
            if (Math.abs(now - kiosk.written) >= 500) {
                kiosk.written = now;
                kiosk.write(kiosk.activity_key, now);
            }

            if (!software_kiosk_activity) {
                software_kiosk_activity = true;
                software_$.ajax(software_path + software_directory + '/kiosk.php?action=update_activity');
            }

            kiosk.start();
        },

        // The visitor's time begins to count and the Exit button appears, once
        // a page.
        start: function() {
            if (!software.kiosk.started) {
                software.kiosk.started = true;
                software.kiosk.show_logout_button();
            }
        },

        tick: function() {
            var kiosk = software.kiosk;

            if (kiosk.ending) {
                kiosk.follow();
                return;
            }

            if (kiosk.is_over()) {
                kiosk.end();
                return;
            }

            var now = Date.now();
            var shared = kiosk.read_last(now);

            kiosk.last = Math.min(Math.max(kiosk.last, shared), now);

            if (!kiosk.started) {
                if (!shared) {
                    return;
                }

                // The visitor began in another tab.
                kiosk.start();
            }

            kiosk.place_logout_button();

            var idle = now - kiosk.last;
            var left = (software_kiosk_inactivity_time + software_kiosk_dialog_time) * 1000 - idle;

            if (idle < software_kiosk_inactivity_time * 1000) {
                kiosk.close_dialog();

            } else if (left <= -kiosk.patience()) {
                kiosk.logout();

            // Out of sight nobody could answer the warning.
            } else if (!document.hidden) {
                kiosk.show_dialog(Math.max(0, Math.ceil(left / 1000)));
            }
        },

        // How long after the time this tab leaves the reset to another one, in
        // milliseconds: the tab in use resets first, and two never at once.
        patience: function() {
            if (document.hidden) {
                return 2000 + Math.random() * 3000;
            }

            return document.hasFocus() ? 0 : 500 + Math.random() * 1000;
        },

        logout: function() {
            var kiosk = software.kiosk;

            if (kiosk.ending) {
                return;
            }

            if (kiosk.is_over()) {
                kiosk.end();
                return;
            }

            kiosk.ending = 'reset';
            kiosk.write(kiosk.round_key, {id: kiosk.new_id(), url: ''});
            kiosk.write(kiosk.activity_key, null);
            kiosk.leave(function() {
                kiosk.leave_unasked();
                window.location.href = kiosk.logout_url();
            });
        },

        // Goes on once the site answers. Without a connection the browser puts
        // its own error page here, which nothing of the kiosk ever leaves: the
        // page stays instead, without what the last visitor left on it, and
        // asks again until the connection is back.
        leave: function(go) {
            var kiosk = software.kiosk;
            var done = false;

            if (typeof window.fetch !== 'function') {
                go();
                return;
            }

            var answer = function(reached) {
                if (done) {
                    return;
                }

                done = true;

                if (reached) {
                    go();
                    return;
                }

                kiosk.show_waiting();
                setTimeout(function() {
                    kiosk.leave(go);
                }, 3000);
            };

            setTimeout(function() {
                answer(false);
            }, 15000);

            window.fetch(software_path + software_directory + '/kiosk.php?action=keep_alive', {cache: 'no-store', credentials: 'same-origin'}).then(function(response) {
                answer(response.ok);
            }, function() {
                answer(false);
            });
        },

        show_waiting: function() {
            if (document.getElementById('software_kiosk_waiting')) {
                return;
            }

            document.title = '';
            document.body.innerHTML = '<p id="software_kiosk_waiting" role="status" style="max-width: 30em; margin: 30vh auto 0; padding: 0 1em; text-align: center; font-size: 1.25rem">' + prepare_content_for_html(lang('There is no connection. This page starts again as soon as it is back.')) + '</p>';
            document.documentElement.style.setProperty('display', '');
        },

        logout_url: function() {
            return software_path + software_directory + '/kiosk.php?action=logout&token=' + encodeURIComponent(software_token);
        },

        // Another tab has reset the kiosk: the last visitor's page goes out of
        // sight at once, then to where the kiosk starts again.
        end: function() {
            var kiosk = software.kiosk;

            kiosk.ending = 'over';
            kiosk.ending_since = Date.now();
            kiosk.close_dialog();
            document.documentElement.style.setProperty('display', 'none', 'important');
            document.title = '';
            kiosk.follow();
        },

        follow: function() {
            var kiosk = software.kiosk;

            if (kiosk.ending !== 'over') {
                return;
            }

            var round = kiosk.read(kiosk.round_key);
            var url = '';

            if (round && round.url && (round.id !== kiosk.round_id) && (String(round.url).indexOf(window.location.origin + '/') === 0)) {
                url = round.url;

            // The other tab was closed before its page came: a tab somebody
            // looks at resets the kiosk itself.
            } else if (!document.hidden && (Date.now() - kiosk.ending_since > 10000)) {
                url = kiosk.logout_url();
            }

            if (url) {
                kiosk.ending = 'left';
                clearInterval(kiosk.timer);
                kiosk.leave(function() {
                    kiosk.leave_unasked();
                    window.location.replace(url);
                });
            }
        },

        // A form that asks before its text is lost would keep the last
        // visitor's page open with nobody there to answer. A capturing
        // listener on the window runs before the page's own.
        leave_unasked: function() {
            window.addEventListener('beforeunload', function(event) {
                event.stopImmediatePropagation();
            }, true);
        },

        // Opens the warning, or tells the time left in the open one.
        show_dialog: function(seconds) {
            var kiosk = software.kiosk;
            var dialog = kiosk.warning;
            var time = seconds + ' ' + lang('seconds');

            if (dialog) {
                var shown = document.getElementById('software_kiosk_dialog_countdown_seconds');

                if (shown.textContent !== time) {
                    shown.textContent = time;

                    // Read out now and then, not every second.
                    if ((seconds === 5) || (seconds === 10) || (seconds === 30) || (seconds && (seconds % 60 === 0))) {
                        document.getElementById('software_kiosk_dialog_status').textContent = time;
                    }
                }

                kiosk.raise_dialog();
                return;
            }

            software.dialog_style();
            kiosk.style();

            var countdown = lang('Please make a choice before the time runs out') + ' (<span id="software_kiosk_dialog_countdown_seconds">' + time + '</span>).';

            dialog = document.createElement('dialog');
            dialog.id = 'software_kiosk_dialog';
            dialog.className = 'pg-dialog software mobile_dialog';
            dialog.setAttribute('role', 'alertdialog');
            dialog.setAttribute('aria-labelledby', 'software_kiosk_dialog_message');
            dialog.setAttribute('aria-describedby', 'software_kiosk_dialog_description');
            dialog.innerHTML =
                '<div id="software_kiosk_dialog_message">' + prepare_content_for_html(software_kiosk_dialog_message) + '</div>' +
                '<div id="software_kiosk_dialog_buttons">' +
                    '<button type="button" id="software_kiosk_dialog_continue_button" class="software_button_primary" autofocus>' + prepare_content_for_html(software_kiosk_continue_button_label) + '</button>' +
                    '<button type="button" id="software_kiosk_dialog_logout_button" class="software_button_secondary">' + prepare_content_for_html(software_kiosk_logout_button_label) + '</button>' +
                '</div>' +
                '<div id="software_kiosk_dialog_countdown">' + countdown + '</div>' +
                '<div id="software_kiosk_dialog_description" hidden>' + countdown.replace(/<[^>]*>/g, '') + '</div>' +
                '<div id="software_kiosk_dialog_status" role="status"></div>';

            document.body.appendChild(dialog);
            kiosk.warning = dialog;

            var continue_button = document.getElementById('software_kiosk_dialog_continue_button');
            var logout_button = document.getElementById('software_kiosk_dialog_logout_button');

            kiosk.dress(continue_button);
            kiosk.dress(logout_button);
            continue_button.addEventListener('click', kiosk.resume);
            logout_button.addEventListener('click', kiosk.logout);

            // Escape does not answer the warning.
            dialog.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                }
            });
            dialog.addEventListener('cancel', function(event) {
                event.preventDefault();
            });

            // The browser may close it all the same (a phone's Back gesture):
            // somebody is there.
            dialog.addEventListener('close', function() {
                if ((kiosk.warning === dialog) && !dialog.open) {
                    kiosk.resume();
                }
            });

            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.className += ' pg-dialog-plain';
                dialog.setAttribute('open', '');
                continue_button.focus();
            }

            kiosk.toggle_logout_button(false);
        },

        // A pop-up opened after the warning covers it and takes its buttons
        // away: opening the warning again puts it on top.
        raise_dialog: function() {
            var dialog = software.kiosk.warning;

            if (typeof dialog.showModal !== 'function') {
                return;
            }

            var box = dialog.getBoundingClientRect();
            var top = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

            if (top && !dialog.contains(top)) {
                dialog.close();
                dialog.showModal();
            }
        },

        // The visitor is still there.
        resume: function() {
            software.kiosk.close_dialog();
            software.kiosk.written = 0;
            software.kiosk.touch();
        },

        close_dialog: function() {
            var dialog = software.kiosk.warning;

            if (!dialog) {
                return;
            }

            software.kiosk.warning = null;

            // Closing gives the focus back to where the visitor was.
            if (dialog.open && (typeof dialog.close === 'function')) {
                dialog.close();
            }

            dialog.parentNode.removeChild(dialog);
            software.kiosk.toggle_logout_button(true);
        },

        show_logout_button: function () {
            var button = document.createElement('button');

            software.kiosk.style();
            button.type = 'button';
            button.id = 'software_kiosk_logout_button';
            button.className = 'software_button_secondary';
            button.innerHTML = prepare_content_for_html(software_kiosk_logout_button_label);
            button.addEventListener('click', software.kiosk.logout);
            document.body.appendChild(button);
            software.kiosk.dress(button);
            software.kiosk.place_logout_button();
        },

        toggle_logout_button: function(visible) {
            var button = document.getElementById('software_kiosk_logout_button');

            if (button) {
                button.style.display = visible ? '' : 'none';
            }
        },

        // The cookie notice's card stands in the same corner on a phone: the
        // Exit button goes above it while it covers one of its buttons.
        place_logout_button: function() {
            var button = document.getElementById('software_kiosk_logout_button');
            var card = document.getElementById('pg-cc-card');

            if (!button) {
                return;
            }

            var box = (card && !card.hidden) ? card.getBoundingClientRect() : null;
            var covers = box && box.height && (box.right > button.getBoundingClientRect().left) && (box.bottom > window.innerHeight - 80);

            button.style.bottom = covers ? Math.round(window.innerHeight - box.top) + 'px' : '';
        },

        // A button the page's style does not dress looks like a button without
        // its class does: it gets the kiosk's own look.
        dress: function(button) {
            var bare = document.createElement('button');

            bare.type = 'button';
            button.parentNode.insertBefore(bare, button);

            var given = window.getComputedStyle(button);
            var plain = window.getComputedStyle(bare);
            var dressed = ['backgroundColor', 'backgroundImage', 'borderTopWidth', 'borderTopColor'].some(function(name) {
                return given[name] !== plain[name];
            });

            bare.parentNode.removeChild(bare);

            if (!dressed) {
                button.className += ' software_kiosk_plain_button';
            }
        },

        // The rules of the warning and the buttons, once a page.
        style: function() {
            if (document.getElementById('software_kiosk_style')) {
                return;
            }

            var style = document.createElement('style');

            style.id = 'software_kiosk_style';
            style.textContent =
                'button#software_kiosk_logout_button{position:fixed;right:0;bottom:0;z-index:2147483647;margin:1em}' +
                'dialog#software_kiosk_dialog{width:400px;padding:1.5em;overflow:auto}' +
                '#software_kiosk_dialog_buttons{display:flex;flex-wrap:wrap;gap:.75em;margin:1em 0}' +
                '#software_kiosk_dialog_status{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}' +
                'button.software_kiosk_plain_button{margin:0;padding:.6em 1.2em;border:1px solid #1f2937;border-radius:4px;background:#fff;color:#1f2937;font:bold 14px/1.4 Arial,Helvetica,sans-serif;cursor:pointer}' +
                'button.software_kiosk_plain_button.software_button_primary{background:#1f2937;color:#fff}' +
                '#software_kiosk_logout_button:focus-visible,#software_kiosk_dialog button:focus-visible{outline:3px solid #1a73e8;outline-offset:2px;box-shadow:0 0 0 2px #fff}';

            (document.head || document.documentElement).appendChild(style);
        }
    },

    // Opens an address in the browser's own <dialog>: centred over the page,
    // which it blocks (showModal()), or with modal false over a page that
    // stays usable (show()). Auto dialogs call it, and so may a site's own
    // script. The frame is drawn like the jQuery UI dialog it replaces.
    // With modal false, place top or bottom draws it as a bar across the
    // window's edge and corner as a card in the bottom right corner.
    // With content (a node: a designed pop-up) it shows that in place of
    // an address, sized to it where width or height is left out, and a
    // press on an element marked data-pg-popup-close inside closes it;
    // content that brings such a button leaves out the frame's own. A press
    // on one marked data-pg-popup-copy copies its offer code (popup_copy()).
    // opened, a function, is called with the dialog once it is on the
    // screen: at once, or after the cookie notice's answer it waited for.
    open_dialog: function(properties) {
        var class_name = properties.class_name;
        var modal = properties.modal;
        var title = properties.title;
        var url = properties.url;
        var width = properties.width;
        var height = properties.height;
        var place = properties.place;
        var content = properties.content;

        // The iframe would run a javascript: or data: address in this page's
        // origin; the server leaves such auto dialogs out too.
        if (!content && !software.is_web_address(url)) {
            return false;
        }

        // If modal is not set, then enable it by default.
        if (modal === undefined) {
            modal = true;
        }

        // A modal dialog makes the rest of the page inert, the cookie notice
        // included: while the notice waits for an answer, the dialog opens
        // once it is given. The event comes just before the notice hides,
        // so the dialog opens a moment later. A notice a content blocker
        // hides has no box: nobody can answer it, so nothing waits for it.
        var notice = document.getElementById('pg-cc-card');

        if (modal && notice && !notice.hidden && notice.getClientRects().length) {
            document.addEventListener('pg:consent', function answered() {
                document.removeEventListener('pg:consent', answered);
                setTimeout(function() {
                    software.open_dialog(properties);
                }, 0);
            });

            return true;
        }

        software.dialog_style();

        if (content) {
            // Designed content takes its own size where a side is left out,
            // or on a mobile device; the window's edges bound it.
            height = ((height === undefined) || (software_device_type == 'mobile')) ? '' : height + 'px';
            width = ((width === undefined) || (software_device_type == 'mobile')) ? '' : width + 'px';
        } else {
            // If the height is not set, or the visitor is using a mobile device,
            // then set height as a percentage of the browser height.
            // Otherwise add the title bar's 25px to it, as before.
            if ((height === undefined) || (software_device_type == 'mobile')) {
                height = window.innerHeight * .75;
            } else {
                height = height + 25;
            }

            // If the width is not set, or the visitor is using a mobile device,
            // then set width as a percentage of the browser width.
            if ((width === undefined) || (software_device_type == 'mobile')) {
                width = window.innerWidth * .75;
            }

            height += 'px';
            width += 'px';
        }

        // A bar at the top or bottom spans the window.
        if ((place === 'top') || (place === 'bottom')) {
            width = window.innerWidth + 'px';
        }

        var dialog = document.createElement('dialog');
        var bar = document.createElement('div');
        var heading = document.createElement('span');
        var close = document.createElement('button');
        var frame = document.createElement(content ? 'div' : 'iframe');
        var label = lang('Close');

        // Asked before the content moves into the dialog and leaves the
        // fragment empty.
        var own_close = !!(content && content.querySelector && content.querySelector('[data-pg-popup-close]'));

        dialog.className = 'pg-dialog' + (content ? ' pg-dialog-content' : '') + (own_close ? ' pg-dialog-own-close' : '') + (modal ? '' : ' pg-dialog-plain') + ((!modal && ['top', 'bottom', 'corner'].indexOf(place) !== -1) ? ' pg-dialog-' + place : '') + (class_name ? ' ' + class_name : '');
        dialog.style.width = width;
        dialog.style.height = height;

        if (title) {
            dialog.setAttribute('aria-label', title);
            frame.title = title;
        }

        bar.className = 'pg-dialog-bar';
        heading.className = 'pg-dialog-title';
        heading.textContent = title || '';
        close.type = 'button';
        close.className = 'pg-dialog-close';
        close.title = label;
        close.setAttribute('aria-label', label);
        close.innerHTML = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M5 5l6 6m0-6l-6 6" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"/></svg>';
        if (content) {
            frame.className = 'pg-dialog-body';
            frame.appendChild(content);
        } else {
            frame.className = 'pg-dialog-frame';
            frame.setAttribute('frameborder', '0');
            frame.setAttribute('allowfullscreen', '');
            frame.src = url;
        }

        bar.appendChild(heading);
        bar.appendChild(close);
        dialog.appendChild(bar);
        dialog.appendChild(frame);

        function shut() {
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else if (dialog.parentNode) {
                dialog.parentNode.removeChild(dialog);
            }
        }

        close.addEventListener('click', shut);

        if (content) {
            frame.addEventListener('click', function(event) {
                if (!event.target || !event.target.closest) {
                    return;
                }

                if (event.target.closest('[data-pg-popup-close]')) {
                    event.preventDefault();
                    shut();
                    return;
                }

                var copy = event.target.closest('[data-pg-popup-copy]');

                if (copy) {
                    event.preventDefault();
                    software.popup_copy(copy, frame);
                }
            });
        }

        // Closed by its button, Escape or the backdrop: gone with its page.
        dialog.addEventListener('close', function() {
            if (dialog.parentNode) {
                dialog.parentNode.removeChild(dialog);
            }
        });

        // A press on the backdrop closes a modal dialog, as a press on the
        // overlay did: the backdrop's clicks reach the dialog itself, outside
        // its box.
        if (modal) {
            dialog.addEventListener('click', function(event) {
                if (event.target !== dialog) {
                    return;
                }

                var box = dialog.getBoundingClientRect();

                if ((event.clientX < box.left) || (event.clientX > box.right) || (event.clientY < box.top) || (event.clientY > box.bottom)) {
                    shut();
                }
            });
        }

        // A dialog opened with show() (a bar or a corner card) is not closed
        // by the browser on Escape, as a modal one is: the key closes it here.
        if (!modal) {
            dialog.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    shut();
                }
            });
        }

        // show() moves the focus into the dialog as showModal() does: a bar
        // or corner card that opens beside a usable page gives it back to
        // the element the visitor was in, so typing there goes on (a space
        // pressed its close button). A centred one keeps it.
        var focused = modal ? null : document.activeElement;

        document.body.appendChild(dialog);

        if (typeof dialog.showModal !== 'function') {
            dialog.setAttribute('open', '');
        } else if (modal) {
            dialog.showModal();
        } else {
            dialog.show();
        }

        if (focused && (focused !== document.body) && (typeof focused.focus === 'function')) {
            try {
                focused.focus({preventScroll: true});
            } catch (e) {}
        }

        // Designed content arrives after pg_fx.src.js bound the page at
        // DOMContentLoaded: its entrances, counts and Play by itself videos
        // are bound now. pgFxBind() binds the nodes under its root that are
        // not bound yet, so the dialog is the root; the file is on the page
        // only when something there has an interaction.
        if (content && window.pgFxBind) {
            window.pgFxBind(dialog);
        }

        // The caller's opened(dialog), once the dialog is on the screen.
        if (typeof properties.opened === 'function') {
            properties.opened(dialog);
        }

        return dialog;
    },

    // Copies a designed pop-up's offer code: the text of the element marked
    // data-pg-popup-code inside root. Once it is on the clipboard, the
    // button's element marked data-pg-popup-copy-label shows the button's
    // data-pg-popup-copied text for two seconds. Without the Clipboard API
    // (a page not on https) the code is selected and copied the old way.
    // Returns false when root holds no code.
    popup_copy: function(button, root) {
        var code = root.querySelector('[data-pg-popup-code]');

        if (!code) {
            return false;
        }

        var text = String(code.textContent || '').trim();

        function done() {
            var label = button.querySelector('[data-pg-popup-copy-label]');
            var copied = button.getAttribute('data-pg-popup-copied');

            if (!label || !copied || label.hasAttribute('data-pg-popup-was')) {
                return;
            }

            label.setAttribute('data-pg-popup-was', label.textContent);
            label.textContent = copied;

            setTimeout(function() {
                label.textContent = label.getAttribute('data-pg-popup-was');
                label.removeAttribute('data-pg-popup-was');
            }, 2000);
        }

        function old_way() {
            var selection = window.getSelection ? window.getSelection() : null;

            if (!selection) {
                return;
            }

            selection.selectAllChildren(code);

            try {
                if (document.execCommand('copy')) {
                    done();
                }
            } catch (error) {
                // The code stays selected for the visitor to copy.
            }
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done, old_way);
        } else {
            old_way();
        }

        return true;
    },

    // The dialog frame's rules, added to the page once, the first time a
    // dialog opens. They match the jQuery UI dialog the sites showed before
    // (white box, grey line, dark shadow, 20px close button, grey backdrop)
    // and hold their own against a theme's button and iframe rules.
    dialog_style: function() {
        if (document.getElementById('pg-dialog-style')) {
            return;
        }

        var style = document.createElement('style');

        style.id = 'pg-dialog-style';
        style.textContent =
            'dialog.pg-dialog{box-sizing:border-box;display:flex;flex-direction:column;margin:auto;padding:.2em .2em 1em;max-width:calc(100% - 16px);max-height:calc(100% - 16px);overflow:hidden;border:1px solid #c5c5c5;border-radius:0;background:#fff;color:#333;box-shadow:0 0 20px #000;font:13px/24px Arial,Helvetica,sans-serif;text-align:start}' +
            'dialog.pg-dialog:not([open]){display:none}' +
            'dialog.pg-dialog-plain{position:fixed;inset:0;z-index:2147482000}' +
            'dialog.pg-dialog-top{inset:0 0 auto 0;margin:0 auto;max-width:100%}' +
            'dialog.pg-dialog-bottom{inset:auto 0 0 0;margin:0 auto;max-width:100%}' +
            'dialog.pg-dialog-corner{inset:auto 16px 16px auto;margin:0}' +
            'dialog.pg-dialog::backdrop{background:rgba(170,170,170,.3)}' +
            'dialog.pg-dialog[open],dialog.pg-dialog[open]::backdrop{animation:pg-dialog-in .4s}' +
            '@keyframes pg-dialog-in{from{opacity:0}}' +
            '@media (prefers-reduced-motion:reduce){dialog.pg-dialog[open],dialog.pg-dialog[open]::backdrop{animation:none}}' +
            'dialog.pg-dialog .pg-dialog-bar{position:relative;flex:none;box-sizing:border-box;min-height:37px;margin:0;padding:.4em 1em;font-weight:bold}' +
            'dialog.pg-dialog .pg-dialog-title{display:block;margin:.1em 24px .1em 0;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;font-weight:normal}' +
            'dialog.pg-dialog .pg-dialog-close{position:absolute;top:50%;right:4px;display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:20px;height:20px;min-width:0;min-height:0;margin:-10px 0 0;padding:0;border:1px solid #ccc;border-radius:3px;background:#ededed;color:#555;box-shadow:none;line-height:0;text-transform:none;cursor:pointer;-webkit-appearance:none;appearance:none}' +
            // Drawn 20px large, it takes a finger on 44px.
            '@media (any-pointer:coarse){dialog.pg-dialog .pg-dialog-close::after{content:"";position:absolute;inset:-13px}}' +
            'dialog.pg-dialog .pg-dialog-close:hover{border-color:#ccc;background:#ededed;color:#2b2b2b}' +
            'dialog.pg-dialog .pg-dialog-close svg{display:block;width:16px;height:16px}' +
            'dialog.pg-dialog .pg-dialog-frame{display:block;flex:1 1 auto;box-sizing:border-box;width:100%;max-width:none;min-height:0;height:auto;margin:0;padding:0;border:0}' +
            // Designed content keeps the page's own type and fills the box;
            // only the close button stays, over its top right corner.
            'dialog.pg-dialog-content{padding:0;font:inherit;color:inherit;text-align:inherit}' +
            'dialog.pg-dialog-content .pg-dialog-bar{position:absolute;top:0;right:0;z-index:1;width:32px;min-height:32px;padding:0}' +
            'dialog.pg-dialog-content .pg-dialog-title{display:none}' +
            'dialog.pg-dialog-own-close .pg-dialog-bar{display:none}' +
            'dialog.pg-dialog .pg-dialog-body{flex:1 1 auto;box-sizing:border-box;min-height:0;overflow:auto}';

        (document.head || document.documentElement).appendChild(style);
    },

    // Create a function that will be responsible for taking an encrypted email link, decrypting it,
    // and then outputting it.  This function is used in order to protect email addresses from harvesters.
    output_email_link: function(email_link) {
        var link = this.get_rot13(this.Base64.decode(email_link));

        // Whether a script is one of the page's own that writes this link.
        var writes_link = function(script) {
            return !!script && !!document.body && document.body.contains(script)
                && (script.text.trim().indexOf('software.output_email_link(\'' + email_link + '\')') === 0);
        };
        var script = document.currentScript;

        if (document.readyState === 'loading' && writes_link(script)) {
            document.write(link);

        // jQuery runs the scripts of content it puts into the page from a copy in the head, or with no
        // current script at all. Writing to the document then would leave a blank page or put the link
        // in another place, so the link goes where the page's own script stands.
        } else {
            if (!writes_link(script)) {
                script = Array.prototype.filter.call(document.scripts, writes_link)[0];
            }

            if (!script) {
                return;
            }

            script.insertAdjacentHTML('beforebegin', link);
        }

        // Remove script tag that called this function in order to avoid a bug, where a blank white page appears,
        // if this content is located in a dynamic area that is processed by jQuery (e.g. tab content).
        // jQuery's own copy is left to jQuery, which takes it away itself.
        script.parentNode.removeChild(script);
    }

};

// Find an item with a certain property and value in an array or object.

software.find = function(items, property, value) {
    
    for (var i = 0; i < items.length; i++) {
        if (items[i][property] == value) {
            return items[i];
        }
    }
};

// Prepare a price for HTML with a negative sign (if necessary), symbol, and code ($100.00 USD),
// the symbol where the page's language writes it (software_place_money()).

software.prepare_price = function(properties) {

    var symbol = properties.symbol;
    var price = properties.price;
    var base_price = properties.base_price;
    var code = properties.code;

    // If we are not preparing a price for the base currency, then adjust price by exchange rate.
    if (!base_price) {
        price = price * software.visitor_currency_exchange_rate;
    }

    var negative_sign = '';

    // If the price is negative, then prepare to show negative sign before price, and convert price
    // to positive value.
    if (price < 0) {
        negative_sign = '-';
        price = Math.abs(price);
    }

    if (!symbol) {
        symbol = software.visitor_currency_symbol;
    }

    if (code) {
        code = ' ' + code;
    } else {
        code = software.visitor_currency_code_for_output;
    }

    // Commas and the decimals of the currency.
    price = software_money_figure(price, code);

    price =
        '<span style="white-space: nowrap">' +
            software_place_money(price, symbol, software.h(code), negative_sign !== '') +
        '</span>';

    return price;
};

software.load = function(request) {

    var module = request.module;
    var complete = request.complete;

    software.modules = software.modules || {};
    software.modules[module] = software.modules[module] || {};

    // If the module has already been loaded, then run complete function and return.
    if (software.modules[module].status == 'complete') {
        complete();
        return;
    }

    // Add complete function to the queue.  We use a queue because multiple load calls might be made
    // as the module is being loaded.  Once the module is loaded, then we can run all the queue jobs.
    software.modules[module].queue = software.modules[module].queue || [];
    software.modules[module].queue.push(complete);

    // If this module is already in the process of being loaded, then just return.
    if (software.modules[module].status == 'loading') {
        return;
    }

    // Otherwise, the module needs to be loaded, so load it.

    software.modules[module].status = 'loading';

    var script = document.createElement('script');

    // Once the module is finished loading, then update status and process queue.
    script.onload = function() {

        software.modules[module].status = 'complete';

        // Loop through the jobs in the queue to run them.
        software_$.each(software.modules[module].queue, function(index, job) {
            job();
        });

        // Clear the queue.
        software.modules[module].queue = [];
    };

    // Defer the script so it doesn't delay other page rendering.
    script.setAttribute('defer', 'defer');

    if (typeof software_environment !== 'undefined' && software_environment == 'development') {
        var environment_suffix = 'src';
    } else {
        var environment_suffix = 'min';
    }

    script.src = software_path + software_directory + '/' + module + '.' + environment_suffix + '.js';
    
    // Load the module.
    document.body.appendChild(script);
};

// Comments widgets' add-comment forms (software.init_comment_forms()) and
// their reply, cancel and share controls (software.init_comment_actions()).
software_$(document).ready(function() {
    software.init_comment_forms();
    software.init_comment_actions();
    software.keep_fields_from_zooming();
});
