<?php
/**
 * Plugin Name: Metadroip
 * Plugin URI: https://example.com
 * Description: Adds a View Details button below Add to Cart button on product cards and shows save amount on sale products with WhatsApp integration
 * Version:           1.4.4
 * Author: Your Name
 * Author URI: https://example.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: metadroip
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * WC requires at least: 3.0
 * WC tested up to: 9.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Declare WooCommerce HPOS compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

class Metadroip {
    
    public function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
    }
    
    public function init() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }
        
        // Add View Details button after Add to Cart on product loops
        add_action('woocommerce_after_shop_loop_item', array($this, 'add_view_details_button'), 15);
        
        // Modify price display format for both product cards and single pages
        add_filter('woocommerce_get_price_html', array($this, 'modify_price_format'), 100, 2);
        
        // Custom star rating display
        add_filter('woocommerce_product_get_rating_html', array($this, 'custom_star_rating'), 10, 3);
        
        // Add WhatsApp button (same hook as OneClick plugin - proven to work)
        add_action('woocommerce_after_add_to_cart_button', array($this, 'add_whatsapp_button'), 11);
        
        // Add download invoice button on thank you page
        add_action('woocommerce_thankyou', array($this, 'add_download_invoice_button'), 20);
        
        // Handle invoice download
        add_action('init', array($this, 'handle_invoice_download'));
        
        // Enqueue styles
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
        
        // Add shortcode
        add_shortcode('metadroip_whatsapp', array($this, 'whatsapp_shortcode'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            'Metadroip Settings',           // Page title
            'Metadroip',                    // Menu title
            'manage_options',               // Capability
            'metadroip-settings',           // Menu slug
            array($this, 'settings_page'),  // Callback function
            'dashicons-whatsapp',           // Icon
            56                              // Position
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('metadroip_settings', 'metadroip_whatsapp_number', array(
            'sanitize_callback' => array($this, 'sanitize_phone_number')
        ));
        
        add_settings_section(
            'metadroip_main_section',
            'WhatsApp Settings',
            array($this, 'section_callback'),
            'metadroip-settings'
        );
        
        add_settings_field(
            'metadroip_whatsapp_number',
            'WhatsApp Number',
            array($this, 'whatsapp_number_field'),
            'metadroip-settings',
            'metadroip_main_section'
        );
    }
    
    /**
     * Sanitize phone number
     */
    public function sanitize_phone_number($input) {
        // Remove all non-numeric characters except +
        $sanitized = preg_replace('/[^0-9+]/', '', $input);
        return $sanitized;
    }
    
    /**
     * Settings section callback
     */
    public function section_callback() {
        echo '<p>Configure your WhatsApp settings for the product inquiry button.</p>';
    }
    
    /**
     * WhatsApp number field
     */
    public function whatsapp_number_field() {
        $value = get_option('metadroip_whatsapp_number', '8801339152952');
        ?>
        <input type="text" 
               name="metadroip_whatsapp_number" 
               value="<?php echo esc_attr($value); ?>" 
               class="regular-text"
               placeholder="8801339152952">
        <p class="description">
            Enter your WhatsApp number with country code (e.g., 8801339152952 for Bangladesh).<br>
            Do not use spaces, dashes, or parentheses. Only numbers and optionally a + at the start.
        </p>
        <?php
    }
    
    /**
     * Settings page HTML
     */
    public function settings_page() {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin: 20px 0; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                <form action="options.php" method="post">
                    <?php
                    settings_fields('metadroip_settings');
                    do_settings_sections('metadroip-settings');
                    submit_button('Save Settings');
                    ?>
                </form>
            </div>
        </div>
        <?php
    }
    
    public function woocommerce_missing_notice() {
        echo '<div class="error"><p><strong>Metadroip</strong> requires WooCommerce to be installed and active.</p></div>';
    }
    
    public function add_view_details_button() {
        global $product;
        
        if (!$product) {
            return;
        }
        
        $product_link = get_permalink($product->get_id());
        
        echo '<a href="' . esc_url($product_link) . '" class="metadroip-view-details-btn button">View Details</a>';
    }
    
    public function modify_price_format($price, $product) {
        // Check if product is on sale
        if (!$product->is_on_sale()) {
            // For non-sale products, format with rounded prices
            $regular_price = (float) $product->get_regular_price();
            if ($regular_price) {
                return $this->format_price_rounded($regular_price);
            }
            return $price;
        }
        
        $regular_price = (float) $product->get_regular_price();
        $sale_price = (float) $product->get_sale_price();
        
        if (!$regular_price || !$sale_price || $regular_price <= $sale_price) {
            return $price;
        }
        
        $save_amount = $regular_price - $sale_price;
        
        // Format: ৳3,200 → ৳2,999 save ৳201 (all rounded)
        $new_price_html = '<span class="metadroip-price-wrapper">';
        $new_price_html .= '<del class="metadroip-regular-price">' . $this->format_price_rounded($regular_price) . '</del>';
        $new_price_html .= ' <span class="metadroip-arrow">→</span> ';
        $new_price_html .= '<ins class="metadroip-sale-price">' . $this->format_price_rounded($sale_price) . '</ins>';
        $new_price_html .= ' <span class="metadroip-save-inline">save ' . $this->format_price_rounded($save_amount) . '</span>';
        $new_price_html .= '</span>';
        
        // On single product page, add additional detailed save amount below
        if (is_product()) {
            $save_percentage = round(($save_amount / $regular_price) * 100);
            $new_price_html .= '<div class="metadroip-save-amount">';
            $new_price_html .= '<span class="save-text">You Save: </span>';
            $new_price_html .= '<span class="save-price">' . $this->format_price_rounded($save_amount) . '</span>';
            $new_price_html .= '<span class="save-percentage"> (' . $save_percentage . '% OFF)</span>';
            $new_price_html .= '</div>';
        }
        
        return $new_price_html;
    }
    
    /**
     * Format price without decimals (rounded)
     */
    private function format_price_rounded($price) {
        $rounded_price = round($price);
        
        $args = array(
            'currency'           => get_woocommerce_currency(),
            'decimal_separator'  => wc_get_price_decimal_separator(),
            'thousand_separator' => wc_get_price_thousand_separator(),
            'decimals'           => 0, // No decimals
            'price_format'       => get_woocommerce_price_format(),
        );
        
        return wc_price($rounded_price, $args);
    }
    
    /**
     * Custom star rating display: ★★★4.8(1.2k reviews) or "Be the first to review"
     */
    public function custom_star_rating($rating_html, $rating, $count) {
        global $product;
        
        if (!$product) {
            return $rating_html;
        }
        
        $review_count = $product->get_review_count();
        $average_rating = $product->get_average_rating();
        
        if ($review_count == 0) {
            // No reviews yet
            $html = '<div class="metadroip-rating-wrapper no-reviews">';
            $html .= '<a href="#reviews" class="metadroip-no-reviews">Be the first to review</a>';
            $html .= '</div>';
            return $html;
        }
        
        // Has reviews - show stars, rating number, and count
        $html = '<div class="metadroip-rating-wrapper has-reviews">';
        
        // Add filled stars
        $full_stars = floor($average_rating);
        $half_star = ($average_rating - $full_stars) >= 0.5;
        
        $html .= '<span class="metadroip-stars">';
        for ($i = 0; $i < $full_stars; $i++) {
            $html .= '<span class="star filled">★</span>';
        }
        if ($half_star) {
            $html .= '<span class="star half">★</span>';
        }
        // Add empty stars to make 5 total
        $remaining_stars = 5 - $full_stars - ($half_star ? 1 : 0);
        for ($i = 0; $i < $remaining_stars; $i++) {
            $html .= '<span class="star empty">☆</span>';
        }
        $html .= '</span>';
        
        // Rating number
        $html .= '<span class="metadroip-rating-number">' . number_format($average_rating, 1) . '</span>';
        
        // Review count with formatting
        $formatted_count = $this->format_review_count($review_count);
        $html .= '<span class="metadroip-review-count">(' . $formatted_count . ' reviews)</span>';
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Format review count (1200 -> 1.2k)
     */
    private function format_review_count($count) {
        if ($count >= 1000) {
            return number_format($count / 1000, 1) . 'k';
        }
        return $count;
    }
    
    public function add_whatsapp_button() {
        global $product;
        
        if (!$product) {
            $product = wc_get_product(get_the_ID());
        }
        
        if (!$product) {
            return;
        }
        
        // Get fresh product data for current page
        $product_id = $product->get_id();
        $product_title = $product->get_name();
        $product_link = get_permalink($product_id);
        
        // Get WhatsApp number from settings
        $whatsapp_number = get_option('metadroip_whatsapp_number', '8801339152952');
        
        // If number is empty, use default
        if (empty($whatsapp_number)) {
            $whatsapp_number = '8801339152952';
        }
        
        // Build WhatsApp message
        $message = "Hi, I'm interested in this product:\n\n" . $product_title . "\n\n" . $product_link;
        
        // Build complete WhatsApp URL on server side (like OneClick plugin does)
        $whatsapp_url = 'https://wa.me/' . $whatsapp_number . '?text=' . urlencode($message);
        
        // Create truly unique ID using uniqid() like OneClick plugin
        $unique_id = 'metadroip-wa-' . uniqid();
        
        ?>
        <div class="metadroip-whatsapp-container">
            <button type="button" 
                    id="<?php echo esc_attr($unique_id); ?>" 
                    class="metadroip-whatsapp-btn button" 
                    data-wa-url="<?php echo esc_attr($whatsapp_url); ?>">
                <svg class="whatsapp-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" width="20" height="20" fill="currentColor">
                    <path d="M380.9 97.1C339 55.1 283.2 32 223.9 32c-122.4 0-222 99.6-222 222 0 39.1 10.2 77.3 29.6 111L0 480l117.7-30.9c32.4 17.7 68.9 27 106.1 27h.1c122.3 0 224.1-99.6 224.1-222 0-59.3-25.2-115-67.1-157zm-157 341.6c-33.2 0-65.7-8.9-94-25.7l-6.7-4-69.8 18.3L72 359.2l-4.4-7c-18.5-29.4-28.2-63.3-28.2-98.2 0-101.7 82.8-184.5 184.6-184.5 49.3 0 95.6 19.2 130.4 54.1 34.8 34.9 56.2 81.2 56.1 130.5 0 101.8-84.9 184.6-186.6 184.6zm101.2-138.2c-5.5-2.8-32.8-16.2-37.9-18-5.1-1.9-8.8-2.8-12.5 2.8-3.7 5.6-14.3 18-17.6 21.8-3.2 3.7-6.5 4.2-12 1.4-32.6-16.3-54-29.1-75.5-66-5.7-9.8 5.7-9.1 16.3-30.3 1.8-3.7.9-6.9-.5-9.7-1.4-2.8-12.5-30.1-17.1-41.2-4.5-10.8-9.1-9.3-12.5-9.5-3.2-.2-6.9-.2-10.6-.2-3.7 0-9.7 1.4-14.8 6.9-5.1 5.6-19.4 19-19.4 46.3 0 27.3 19.9 53.7 22.6 57.4 2.8 3.7 39.1 59.7 94.8 83.8 35.2 15.2 49 16.5 66.6 13.9 10.7-1.6 32.8-13.4 37.4-26.4 4.6-13 4.6-24.1 3.2-26.4-1.3-2.5-5-3.9-10.5-6.6z"/>
                </svg>
                <span>Chat on WhatsApp</span>
            </button>
        </div>
        
        <script type="text/javascript">
        document.getElementById('<?php echo esc_js($unique_id); ?>').addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            window.open('<?php echo esc_js($whatsapp_url); ?>', '_blank');
            return false;
        }, true);
        </script>
        <?php
    }
    
    public function whatsapp_shortcode($atts) {
        global $product;
        
        if (!$product) {
            $product = wc_get_product(get_the_ID());
        }
        
        if (!$product) {
            return '';
        }
        
        ob_start();
        $this->add_whatsapp_button();
        return ob_get_clean();
    }
    
    public function enqueue_styles() {
        wp_enqueue_style(
            'metadroip-styles',
            plugin_dir_url(__FILE__) . 'css/metadroip-styles.css',
            array(),
            '1.4.2'
        );
    }
    
    /**
     * Add download invoice button on thank you page
     */
    public function add_download_invoice_button($order_id) {
        if (!$order_id) {
            return;
        }
        
        $download_url = add_query_arg(array(
            'download_invoice' => 'true',
            'order_id' => $order_id,
            'security' => wp_create_nonce('metadroip_invoice_' . $order_id)
        ), home_url());
        
        ?>
        <div class="metadroip-invoice-button-wrapper">
            <a href="<?php echo esc_url($download_url); ?>" class="button metadroip-download-invoice-btn" target="_blank">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px; vertical-align: middle;">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Download Invoice
            </a>
        </div>
        <?php
    }
    
    /**
     * Handle invoice download
     */
    public function handle_invoice_download() {
        if (!isset($_GET['download_invoice']) || $_GET['download_invoice'] !== 'true') {
            return;
        }
        
        if (!isset($_GET['order_id']) || !isset($_GET['security'])) {
            return;
        }
        
        $order_id = intval($_GET['order_id']);
        
        // Verify nonce
        if (!wp_verify_nonce($_GET['security'], 'metadroip_invoice_' . $order_id)) {
            wp_die('Security check failed');
        }
        
        $order = wc_get_order($order_id);
        
        if (!$order) {
            wp_die('Order not found');
        }
        
        // Generate HTML invoice with auto-print JavaScript for PDF
        $html = $this->generate_invoice_html($order);
        
        // Output HTML that will auto-trigger print dialog (user can save as PDF)
        echo $html;
        exit;
    }
    
    /**
     * Generate invoice HTML
     */
    private function generate_invoice_html($order) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Invoice #<?php echo $order->get_order_number(); ?></title>
            <style>
                @media print {
                    body { margin: 0; }
                    .no-print { display: none !important; }
                }
                body { font-family: Arial, sans-serif; margin: 40px; color: #333; }
                .print-notice { 
                    background: #410516; 
                    color: white; 
                    padding: 15px; 
                    text-align: center; 
                    margin-bottom: 20px; 
                    border-radius: 5px;
                    font-size: 14px;
                }
                .download-btn {
                    display: inline-block;
                    background: white;
                    color: #410516;
                    padding: 10px 20px;
                    margin: 10px 5px;
                    border-radius: 5px;
                    text-decoration: none;
                    font-weight: bold;
                    border: 2px solid white;
                }
                .download-btn:hover {
                    background: #f0f0f0;
                }
                .invoice-header { text-align: center; margin-bottom: 40px; border-bottom: 3px solid #410516; padding-bottom: 20px; }
                .invoice-header h1 { color: #410516; margin: 0; font-size: 32px; }
                .invoice-info { display: table; width: 100%; margin-bottom: 30px; }
                .invoice-info .left, .invoice-info .right { display: table-cell; width: 50%; vertical-align: top; }
                .invoice-info h3 { color: #410516; margin-top: 0; }
                .order-details { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
                .order-details th { background: #410516; color: white; padding: 12px; text-align: left; }
                .order-details td { padding: 10px; border-bottom: 1px solid #ddd; }
                .order-details tr:last-child td { border-bottom: 2px solid #410516; }
                .totals { text-align: right; margin-top: 20px; }
                .totals .total-row { margin: 8px 0; font-size: 14px; }
                .totals .grand-total { font-size: 20px; font-weight: bold; color: #410516; margin-top: 15px; padding-top: 15px; border-top: 2px solid #410516; }
                .footer { margin-top: 50px; text-align: center; color: #666; font-size: 12px; border-top: 1px solid #ddd; padding-top: 20px; }
            </style>
            <script>
                window.onload = function() {
                    // Auto-trigger print dialog after a brief delay
                    setTimeout(function() {
                        window.print();
                    }, 500);
                };
            </script>
        </head>
        <body>
            <div class="print-notice no-print">
                <p style="margin: 0 0 10px 0; font-size: 16px;"><strong>📄 Save Invoice as PDF</strong></p>
                <p style="margin: 0;">The print dialog will open automatically. Select "Save as PDF" or "Microsoft Print to PDF" as your printer to save this invoice.</p>
                <button onclick="window.print();" class="download-btn" style="cursor: pointer; border: 2px solid white;">🖨️ Print Again</button>
                <button onclick="window.close();" class="download-btn" style="cursor: pointer; border: 2px solid white;">❌ Close</button>
            </div>
            <div class="invoice-header">
                <h1>INVOICE</h1>
                <p style="font-size: 16px; margin: 10px 0;">Order #<?php echo $order->get_order_number(); ?></p>
                <p>Date: <?php echo $order->get_date_created()->date('F j, Y'); ?></p>
            </div>
            
            <div class="invoice-info">
                <div class="left">
                    <h3>Billing Address:</h3>
                    <p>
                        <?php echo $order->get_formatted_billing_address(); ?>
                    </p>
                    <?php if ($order->get_billing_phone()) : ?>
                        <p><strong>Phone:</strong> <?php echo $order->get_billing_phone(); ?></p>
                    <?php endif; ?>
                    <?php if ($order->get_billing_email()) : ?>
                        <p><strong>Email:</strong> <?php echo $order->get_billing_email(); ?></p>
                    <?php endif; ?>
                </div>
                <div class="right">
                    <?php if ($order->get_formatted_shipping_address()) : ?>
                        <h3>Shipping Address:</h3>
                        <p>
                            <?php echo $order->get_formatted_shipping_address(); ?>
                        </p>
                    <?php endif; ?>
                    <p><strong>Payment Method:</strong> <?php echo $order->get_payment_method_title(); ?></p>
                    <p><strong>Order Status:</strong> <?php echo wc_get_order_status_name($order->get_status()); ?></p>
                </div>
            </div>
            
            <h3>Order Items:</h3>
            <table class="order-details">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th style="text-align: center;">Quantity</th>
                        <th style="text-align: right;">Price</th>
                        <th style="text-align: right;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order->get_items() as $item) : ?>
                        <tr>
                            <td><?php echo $item->get_name(); ?></td>
                            <td style="text-align: center;"><?php echo $item->get_quantity(); ?></td>
                            <td style="text-align: right;"><?php echo wc_price($item->get_total() / $item->get_quantity()); ?></td>
                            <td style="text-align: right;"><?php echo wc_price($item->get_total()); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div class="totals">
                <div class="total-row">
                    <strong>Subtotal:</strong> <?php echo wc_price($order->get_subtotal()); ?>
                </div>
                
                <?php if ($order->get_shipping_total() > 0) : ?>
                    <div class="total-row">
                        <strong>Shipping:</strong> <?php echo wc_price($order->get_shipping_total()); ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($order->get_total_tax() > 0) : ?>
                    <div class="total-row">
                        <strong>Tax:</strong> <?php echo wc_price($order->get_total_tax()); ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($order->get_total_discount() > 0) : ?>
                    <div class="total-row">
                        <strong>Discount:</strong> -<?php echo wc_price($order->get_total_discount()); ?>
                    </div>
                <?php endif; ?>
                
                <div class="grand-total">
                    <strong>Total:</strong> <?php echo wc_price($order->get_total()); ?>
                </div>
            </div>
            
            <div class="footer">
                <p>Thank you for your purchase!</p>
                <p>If you have any questions, please contact us.</p>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
}

// Initialize the plugin
new Metadroip();
