document.addEventListener("DOMContentLoaded", function () {
    // Get all tabs and tab panes
    const tabs = document.querySelectorAll(".tab");
    const tabPanes = document.querySelectorAll(".tab-pane");

    // Add click event to each tab
    tabs.forEach((tab) => {
        tab.addEventListener("click", function () {
            // Remove active class from all tabs and tab panes
            tabs.forEach((t) => t.classList.remove("active"));
            tabPanes.forEach((pane) => pane.classList.remove("active"));

            // Add active class to the clicked tab and its corresponding tab pane
            this.classList.add("active");
            const targetTab = this.getAttribute("data-tab");
            document.getElementById(targetTab).classList.add("active");
        });
    });
    
});






jQuery(document).ready(function ($) {
    $(".tab").click(function () {
        var tabName = $(this).data("tab");

        $(".tab").removeClass("active");
        $(this).addClass("active");

        $(".tab-pane").removeClass("active");
        $("#" + tabName).addClass("active");

        if (tabName !== "Product") {
            $("#product-content-result").empty();
        }
        if (tabName !== "Cart") {
            $("#cart-content-result").empty();
        }
        if (tabName !== "Checkout") {
            $("#checkout-content-result").empty();
        }

        $('input[name="product_option"]').prop("checked", false);
        $('input[name="cart_option"]').prop("checked", false);
        $('input[name="checkout_option"]').prop("checked", false);
    });

    $('#ok-product').click(function () {
        const selectedProductOption = $('input[name="product_option"]:checked').val();

        if (!selectedProductOption) {
            alert('Please select an option for the Product Page!');
            return;
        }

        $.ajax({
            type: 'POST',
            url: dashboardAjax.ajax_url,
            data: {
                action: 'handle_product_option_selection',
                product_option: selectedProductOption,
                security: dashboardAjax.product_security
            },
            success: function (response) {
                if (response.success) {
                    $('#product-content-result').html(response.data.message);
                } else {
                    alert(response.data.message || 'Error processing request.');
                }
            },
            error: function () {
                alert('AJAX request failed. Check console for details.');
            }
        });
    });

    //chart tab js 
    $('#ok-cart').click(function () {
        const selectedCartOption = $('input[name="cart_option"]:checked').val();

        if (!selectedCartOption) {
            alert('Please select an option for the Cart Page!');
            return;
        }

        $.ajax({
            type: 'POST',
            url: dashboardAjax.ajax_url,
            data: {
                action: 'handle_cart_option_selection',
                cart_option: selectedCartOption,
                security: dashboardAjax.cart_security
            },
            success: function (response) {
                if (response.success) {
                    $('#cart-content-result').html(response.data.message);
                } else {
                    alert(response.data.message || 'Error processing request.');
                }
            },
            error: function () {
                alert('AJAX request failed. Check console for details.');
            }
        });
    });

    // checkout tab -+

    $('#ok-checkout').click(function () {
        const selectedCheckoutOption = $('input[name="checkout_option"]:checked').val();

        if (!selectedCheckoutOption) {
            alert('Please select an option for the Checkout Page!');
            return;
        }

        $.ajax({
            type: 'POST',
            url: dashboardAjax.ajax_url,
            data: {
                action: 'handle_checkout_option_selection',
                checkout_option: selectedCheckoutOption,
                security: dashboardAjax.checkout_security
            },
            success: function (response) {
                if (response.success) {
                    $('#checkout-content-result').html(response.data.message);
                } else {
                    alert(response.data.message || 'Error processing request.');
                }
            },
            error: function () {
                alert('AJAX request failed. Check console for details.');
            }
        });
    });

    $('#cancel-product').click(function () {
        $('input[name="product_option"]').prop('checked', false);
        $('#product-content-result').empty();
        $.ajax({
            type: 'POST',
            url: dashboardAjax.ajax_url,
            data: {
                action: 'reset_product_option',
                security: dashboardAjax.product_security
            },
            success: function (response) {
                console.log('Product option reset:', response);
            },
            error: function () {
                console.log('Failed to reset product option.');
            }
        });
    });

    $('#cancel-cart').click(function () {
        $('input[name="cart_option"]').prop('checked', false);
        $('#cart-content-result').empty();
        $.ajax({
            type: 'POST',
            url: dashboardAjax.ajax_url,
            data: {
                action: 'reset_cart_option',
                security: dashboardAjax.cart_security
            },
            success: function (response) {
                console.log('Cart option reset:', response);
            },
            error: function () {
                console.log('Failed to reset cart option.');
            }
        });
    });

    $('#cancel-checkout').click(function () {
        $('input[name="checkout_option"]').prop('checked', false);
        $('#checkout-content-result').empty();
        $.ajax({
            type: 'POST',
            url: dashboardAjax.ajax_url,
            data: {
                action: 'reset_checkout_option',
                security: dashboardAjax.checkout_security
            },
            success: function (response) {
                console.log('Checkout option reset:', response);
            },
            error: function () {
                console.log('Failed to reset checkout option.');
            }
        });
    });
});


jQuery(document).ready(function($) {
    if (window.location.href.includes('show_purchase_popup=true')) {
        $.ajax({
            url: epePurchaseData.ajax_url,
            method: 'POST',
            data: {
                action: 'get_purchase_image_ajax'
            },
            success: function(response) {
                if (response.success) {
                    $('#purchase-popup').html(response.data.html).fadeIn();
                } else {
                    console.log('Error:', response);
                }
            },
            error: function(err) {
                console.error('AJAX error:', err);
            }
        });
    }
});

document.getElementById('smart-search-btn').addEventListener('click', function () {
    const query = document.getElementById('smart-search-input').value.trim();
    if (query) {
        // Redirect to the shop page with the search query
        window.location.href = `/shop/?s=${encodeURIComponent(query)}`;
    }
});

// Optional: Trigger search on Enter key
document.getElementById('smart-search-input').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
        document.getElementById('smart-search-btn').click();
    }
});

