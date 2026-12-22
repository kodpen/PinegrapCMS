/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Used by things like a myself upsell to add a product to the cart.  Only supports adding to myself
// recipient for now.

software.add_to_cart = {};

// Whether a cookie written here can be read back. navigator.cookieEnabled is no
// answer: Chromium says true with every cookie blocked, and in a frame of
// another site.
software.add_to_cart.keeps_cookies = function() {

    try {
        document.cookie = 'pg_cookie_test=1; path=/; SameSite=Lax';
        var kept = /(?:^|; )pg_cookie_test=1/.test(document.cookie);
        document.cookie = 'pg_cookie_test=; path=/; max-age=0; SameSite=Lax';
        return kept;
    } catch (e) {
        return false;
    }
};

software.add_to_cart.init = function(request) {

    request = request || {};

    var class_name = request.class_name;

    if (!class_name) {
        class_name = 'add-to-cart';
    }

    // Update all add-to-cart buttons so that a product is added when button is clicked.
    software_$('.' + class_name).each(function() {

        var button = software_$(this);
        var product_id = button.data('product-id');

        // If there is no product defined in the button, then we don't need to do anything,
        // so skip to next button.
        if (!product_id) {
            return true;
        }

        var product = {};
        product.id = product_id;

        // When the add-to-cart button is clicked, then send API request to add item to cart.
        button.click(function() {

            var add_to_cart = software_$.ajax({
                contentType: 'application/json',
                url: software_path + software_directory + '/api.php',
                data: JSON.stringify({
                    action: 'add_to_cart',
                    product: product,
                    form: request.form,
                    notice: request.notice,
                    // Only sent when the browser refuses cookies: the cart
                    // would be lost with the session (add_to_cart.php).
                    cookies: software.add_to_cart.keeps_cookies() ? undefined : false}),
                type: 'POST'});

            add_to_cart.done(function(response) {

                // The page the callback leads to has no session to show this
                // refusal from, so it is said here.
                if (response && (response.code === 'cookies')) {
                    window.alert(response.message);
                }

                if (typeof request.complete == 'function') {
                    request.complete(response);
                }
            });
        });

        // Fade in the button in case it has CSS to hide it until it is ready.
        button.fadeIn();
    });
};