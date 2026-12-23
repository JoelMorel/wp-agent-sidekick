<?php
/**
 * Plugin Name:       Agent Sidekick – AI Assistant & Chatbot for WordPress
 * Plugin URI:        https://morelmedia.org
 * Description:       Lightweight, standalone AI Agent & Assistant for WordPress. Connects directly to Google Gemini, OpenAI, Groq, or an n8n webhook—no external server required.
 * Version:           1.13.0
 * Author:            Morel Media
 * Author URI:        https://morelmedia.org
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-ai-chatbot
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WP_AI_CHATBOT_VERSION', '1.13.0');
define('WP_AI_CHATBOT_FILE', __FILE__);
define('WP_AI_CHATBOT_PATH', plugin_dir_path(__FILE__));
define('WP_AI_CHATBOT_URL', plugin_dir_url(__FILE__));

// Require plugin classes
require_once WP_AI_CHATBOT_PATH . 'includes/class-security.php';
require_once WP_AI_CHATBOT_PATH . 'includes/class-llm-service.php';
require_once WP_AI_CHATBOT_PATH . 'includes/class-api-handler.php';
require_once WP_AI_CHATBOT_PATH . 'includes/class-admin-settings.php';

/**
 * Main Plugin Class
 */
class WP_AI_Chatbot {

    private static $instance = null;

    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        register_activation_hook(WP_AI_CHATBOT_FILE, [$this, 'activate']);

        // Initialize admin settings
        if (is_admin()) {
            new WP_AI_Chatbot_Admin_Settings();
            add_filter('plugin_action_links_' . plugin_basename(WP_AI_CHATBOT_FILE), [$this, 'add_plugin_action_links']);
        }

        // Initialize REST API handler & lead listener
        $api_handler = new WP_AI_Chatbot_API_Handler();
        add_action('rest_api_init', [$api_handler, 'register_routes']);

        // Enqueue frontend scripts & styles
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Register Shortcode
        add_shortcode('wp_ai_chat', [$this, 'render_shortcode']);

        // Auto-clear cached WooCommerce catalog index when products change
        add_action('save_post_product', [$this, 'clear_wc_catalog_cache']);
        add_action('woocommerce_update_product', [$this, 'clear_wc_catalog_cache']);
        add_action('trashed_post', [$this, 'clear_wc_catalog_cache']);
        add_action('deleted_post', [$this, 'clear_wc_catalog_cache']);

        // WordPress GDPR / Privacy Tools hooks (Export & Erase Personal Data)
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_privacy_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_privacy_eraser']);
    }

    /**
     * Register Captured Leads with WordPress Personal Data Exporter
     */
    public function register_privacy_exporter($exporters) {
        $exporters['wp-ai-chatbot-leads'] = [
            'exporter_friendly_name' => __('Agent Sidekick Captured Leads', 'wp-ai-chatbot'),
            'callback'               => [$this, 'export_personal_data'],
        ];
        return $exporters;
    }

    public function export_personal_data($email_address, $page = 1) {
        $email = strtolower(trim((string) $email_address));
        $leads = get_option('wp_ai_chatbot_leads', []);
        $export_items = [];

        if (is_array($leads) && !empty($email)) {
            foreach ($leads as $idx => $lead) {
                if (strtolower(trim((string) ($lead['email'] ?? ''))) === $email) {
                    $export_items[] = [
                        'group_id'    => 'wp-ai-chatbot-leads',
                        'group_label' => __('Agent Sidekick Captured Leads', 'wp-ai-chatbot'),
                        'item_id'     => 'lead-' . $idx,
                        'data'        => [
                            ['name' => __('Date', 'wp-ai-chatbot'), 'value' => $lead['date'] ?? ''],
                            ['name' => __('Name', 'wp-ai-chatbot'), 'value' => $lead['name'] ?? ''],
                            ['name' => __('Email', 'wp-ai-chatbot'), 'value' => $lead['email'] ?? ''],
                            ['name' => __('Phone', 'wp-ai-chatbot'), 'value' => $lead['phone'] ?? ''],
                            ['name' => __('Inquiry / Notes', 'wp-ai-chatbot'), 'value' => $lead['notes'] ?? ''],
                        ],
                    ];
                }
            }
        }

        $subscribers = get_option('wp_ai_chatbot_subscribers', []);
        if (is_array($subscribers) && !empty($email)) {
            foreach ($subscribers as $idx => $sub) {
                if (strtolower(trim((string) ($sub['email'] ?? ''))) === $email) {
                    $export_items[] = [
                        'group_id'    => 'wp-ai-chatbot-subscribers',
                        'group_label' => __('Agent Sidekick Newsletter Subscribers', 'wp-ai-chatbot'),
                        'item_id'     => 'subscriber-' . $idx,
                        'data'        => [
                            ['name' => __('Date', 'wp-ai-chatbot'), 'value' => $sub['date'] ?? ''],
                            ['name' => __('Email', 'wp-ai-chatbot'), 'value' => $sub['email'] ?? ''],
                            ['name' => __('Source Page', 'wp-ai-chatbot'), 'value' => $sub['page_url'] ?? ''],
                        ],
                    ];
                }
            }
        }

        return [
            'data' => $export_items,
            'done' => true,
        ];
    }

    /**
     * Register Captured Leads with WordPress Personal Data Eraser
     */
    public function register_privacy_eraser($erasers) {
        $erasers['wp-ai-chatbot-leads'] = [
            'eraser_friendly_name' => __('Agent Sidekick Captured Leads', 'wp-ai-chatbot'),
            'callback'             => [$this, 'erase_personal_data'],
        ];
        return $erasers;
    }

    public function erase_personal_data($email_address, $page = 1) {
        $email = strtolower(trim((string) $email_address));
        $leads = get_option('wp_ai_chatbot_leads', []);
        $removed = false;

        if (is_array($leads) && !empty($email)) {
            $filtered = [];
            foreach ($leads as $lead) {
                if (strtolower(trim((string) ($lead['email'] ?? ''))) === $email) {
                    $removed = true;
                    continue;
                }
                $filtered[] = $lead;
            }
            if ($removed) {
                update_option('wp_ai_chatbot_leads', $filtered);
            }
        }

        $subscribers = get_option('wp_ai_chatbot_subscribers', []);
        if (is_array($subscribers) && !empty($email)) {
            $filtered_subs = [];
            $sub_removed = false;
            foreach ($subscribers as $sub) {
                if (strtolower(trim((string) ($sub['email'] ?? ''))) === $email) {
                    $sub_removed = true;
                    $removed = true;
                    continue;
                }
                $filtered_subs[] = $sub;
            }
            if ($sub_removed) {
                update_option('wp_ai_chatbot_subscribers', $filtered_subs);
            }
        }

        return [
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }

    /**
     * Clear cached WooCommerce compact catalog index transient
     */
    public function clear_wc_catalog_cache() {
        delete_transient('wp_ai_wc_catalog_index');
    }

    /**
     * Set default options on activation
     */
    public function activate() {
        if (!get_option('wp_ai_chatbot_settings')) {
            update_option('wp_ai_chatbot_settings', WP_AI_Chatbot_Admin_Settings::get_defaults());
        }
    }

    /**
     * Add "Settings" shortcut link on Plugins screen
     */
    public function add_plugin_action_links($links) {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=wp-agent-sidekick')) . '">' . __('Settings', 'wp-ai-chatbot') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }


    /**
     * Enqueue assets on frontend if widget is enabled
     */
    public function enqueue_assets() {
        $settings = wp_parse_args(get_option('wp_ai_chatbot_settings', []), WP_AI_Chatbot_Admin_Settings::get_defaults());

        // Check if floating widget is enabled
        if (empty($settings['enabled'])) {
            return;
        }

        // Enqueue CSS
        wp_enqueue_style(
            'wp-ai-chatbot-css',
            WP_AI_CHATBOT_URL . 'assets/css/chatbot.css',
            [],
            WP_AI_CHATBOT_VERSION
        );

        // Enqueue JS
        wp_enqueue_script(
            'wp-ai-chatbot-js',
            WP_AI_CHATBOT_URL . 'assets/js/chatbot.js',
            [],
            WP_AI_CHATBOT_VERSION,
            true // in footer
        );

        // Parse quick suggestions into array
        $clean_suggestions = $this->get_contextual_suggestions($settings);

        // Localize script with backend configuration
        wp_localize_script('wp-ai-chatbot-js', 'wpAiChatbotConfig', [
            'apiUrl'         => esc_url_raw(rest_url('wp-ai-chatbot/v1/chat')),
            'addToCartUrl'   => esc_url_raw(rest_url('wp-ai-chatbot/v1/add-to-cart')),
            'subscribeUrl'   => esc_url_raw(rest_url('wp-ai-chatbot/v1/subscribe')),
            'applyCouponUrl' => esc_url_raw(rest_url('wp-ai-chatbot/v1/apply-coupon')),
            'cartUrl'        => function_exists('wc_get_cart_url') ? esc_url(wc_get_cart_url()) : '',
            'checkoutUrl'    => function_exists('wc_get_checkout_url') ? esc_url(wc_get_checkout_url()) : '',
            'hasWooCommerce' => class_exists('WooCommerce'),
            'nonce'          => wp_create_nonce('wp_rest'),
            'botTitle'           => esc_html($settings['bot_title']),
            'botLogoUrl'         => esc_url($settings['bot_logo_url'] ?? ''),
            'showLogoOnLauncher' => !empty($settings['show_logo_on_launcher']),
            'welcomeMessage'     => esc_html($settings['welcome_message']),
            'placeholder'    => esc_html($settings['placeholder']),
            'themeColor'     => esc_attr($settings['theme_color']),
            'glassTheme'     => esc_attr($settings['glass_theme'] ?? 'auto'),
            'position'            => esc_attr($settings['position']),
            'maxMessageChars'     => max(100, min(3000, intval($settings['max_message_chars'] ?? 600))),
            'sendCooldownSeconds' => max(0, min(30, intval($settings['send_cooldown_seconds'] ?? 2))),
            'suggestions'         => $clean_suggestions,
        ]);
    }

    /**
     * Shortcode [wp_ai_chat] for inline placement
     */
    public function render_shortcode($atts) {
        $settings = wp_parse_args(get_option('wp_ai_chatbot_settings', []), WP_AI_Chatbot_Admin_Settings::get_defaults());

        // Make sure assets are enqueued even if floating widget is disabled
        wp_enqueue_style('wp-ai-chatbot-css', WP_AI_CHATBOT_URL . 'assets/css/chatbot.css', [], WP_AI_CHATBOT_VERSION);
        wp_enqueue_script('wp-ai-chatbot-js', WP_AI_CHATBOT_URL . 'assets/js/chatbot.js', [], WP_AI_CHATBOT_VERSION, true);

        $clean_suggestions = $this->get_contextual_suggestions($settings);

        wp_localize_script('wp-ai-chatbot-js', 'wpAiChatbotConfig', [
            'apiUrl'         => esc_url_raw(rest_url('wp-ai-chatbot/v1/chat')),
            'addToCartUrl'   => esc_url_raw(rest_url('wp-ai-chatbot/v1/add-to-cart')),
            'subscribeUrl'   => esc_url_raw(rest_url('wp-ai-chatbot/v1/subscribe')),
            'applyCouponUrl' => esc_url_raw(rest_url('wp-ai-chatbot/v1/apply-coupon')),
            'cartUrl'        => function_exists('wc_get_cart_url') ? esc_url(wc_get_cart_url()) : '',
            'checkoutUrl'    => function_exists('wc_get_checkout_url') ? esc_url(wc_get_checkout_url()) : '',
            'hasWooCommerce' => class_exists('WooCommerce'),
            'nonce'          => wp_create_nonce('wp_rest'),
            'botTitle'           => esc_html($settings['bot_title']),
            'botLogoUrl'         => esc_url($settings['bot_logo_url'] ?? ''),
            'showLogoOnLauncher' => !empty($settings['show_logo_on_launcher']),
            'welcomeMessage'     => esc_html($settings['welcome_message']),
            'placeholder'    => esc_html($settings['placeholder']),
            'themeColor'     => esc_attr($settings['theme_color']),
            'glassTheme'     => esc_attr($settings['glass_theme'] ?? 'auto'),
            'position'            => esc_attr($settings['position']),
            'maxMessageChars'     => max(100, min(3000, intval($settings['max_message_chars'] ?? 600))),
            'sendCooldownSeconds' => max(0, min(30, intval($settings['send_cooldown_seconds'] ?? 2))),
            'suggestions'         => $clean_suggestions,
        ]);

        return '<div class="wp-ai-chat-inline-placeholder" data-wp-ai-chat="true"></div>';
    }

    /**
     * Return starter suggestion chips adapted to the current page (or default settings)
     *
     * @param array $settings
     * @return array
     */
    private function get_contextual_suggestions($settings) {
        if (!empty($settings['page_aware_suggestions']) && !empty($settings['enable_ecommerce_module'])) {
            if (function_exists('is_product') && is_product()) {
                return [
                    __('What sizes or options are in stock?', 'wp-ai-chatbot'),
                    __('Shipping & return policy?', 'wp-ai-chatbot'),
                    __('What pairs well with this?', 'wp-ai-chatbot'),
                ];
            }
            if ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout())) {
                return [
                    __('How long does shipping take?', 'wp-ai-chatbot'),
                    __('What is your return policy?', 'wp-ai-chatbot'),
                    __('Need help with my order', 'wp-ai-chatbot'),
                ];
            }
        }

        $suggestions_raw = !empty($settings['quick_suggestions']) ? explode("\n", $settings['quick_suggestions']) : [];
        return array_values(array_filter(array_map('trim', $suggestions_raw)));
    }
}

// Boot plugin
add_action('plugins_loaded', ['WP_AI_Chatbot', 'instance']);
