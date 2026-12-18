<?php
/**
 * Admin Settings Page Handler
 *
 * @package WP_AI_Chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Chatbot_Admin_Settings {

    const OPTION_NAME = 'wp_ai_chatbot_settings';

    public function __construct() {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_dashboard_setup', [$this, 'add_dashboard_widget']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }

    public function enqueue_admin_assets($hook) {
        if ($hook === 'toplevel_page_wp-agent-sidekick' || $hook === 'settings_page_wp-ai-chatbot') {
            wp_enqueue_media();
        }
    }

    public function add_settings_page() {
        // Main Top-Level Menu in WordPress Admin Sidebar
        add_menu_page(
            __('Agent Sidekick', 'wp-ai-chatbot'),
            __('Agent Sidekick', 'wp-ai-chatbot'),
            'manage_options',
            'wp-agent-sidekick',
            [$this, 'render_settings_page'],
            'dashicons-superhero-alt',
            30
        );

        // Submenu: Settings
        add_submenu_page(
            'wp-agent-sidekick',
            __('Agent Sidekick Settings', 'wp-ai-chatbot'),
            __('Settings', 'wp-ai-chatbot'),
            'manage_options',
            'wp-agent-sidekick',
            [$this, 'render_settings_page']
        );

        // Submenu: Captured Leads
        add_submenu_page(
            'wp-agent-sidekick',
            __('Captured Leads Log', 'wp-ai-chatbot'),
            __('Captured Leads', 'wp-ai-chatbot'),
            'manage_options',
            'wp-agent-sidekick-leads',
            [$this, 'render_leads_page']
        );

        // Backward compatibility under Settings
        add_options_page(
            __('Agent Sidekick Settings', 'wp-ai-chatbot'),
            __('Agent Sidekick', 'wp-ai-chatbot'),
            'manage_options',
            'wp-ai-chatbot',
            [$this, 'render_settings_page']
        );
    }

    public function add_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }
        wp_add_dashboard_widget(
            'wp_agent_sidekick_dashboard_widget',
            __('🤖 Agent Sidekick — Status & Overview', 'wp-ai-chatbot'),
            [$this, 'render_dashboard_widget']
        );
    }

    public function register_settings() {
        register_setting('wp_ai_chatbot_settings_group', self::OPTION_NAME, [
            'sanitize_callback' => [$this, 'sanitize_settings'],
            'default'           => self::get_defaults(),
        ]);
    }

    public static function get_defaults() {
        return [
            'enabled'                 => 1,
            'provider'                => 'gemini',
            'gemini_api_key'          => '',
            'gemini_model'            => 'auto',
            'openai_api_key'          => '',
            'openai_model'            => 'gpt-4o-mini',
            'groq_api_key'            => '',
            'groq_model'              => 'llama-3.3-70b-versatile',
            'n8n_webhook_url'         => '',
            'system_prompt'           => "You are a friendly, concise, and helpful customer support assistant for " . get_bloginfo('name') . ". Answer visitor questions accurately and politely using the website information provided.",
            'brand_voice'             => 'friendly',
            'auto_learn_content'      => 1,
            'knowledge_base'          => "Business Hours: Monday to Friday 9:00 AM - 5:00 PM\nEmail: contact@" . sanitize_title(get_bloginfo('name')) . ".com\nSupport: Response within 24 hours.",
            'enable_lead_capture'     => 1,
            'lead_notification_email' => get_option('admin_email'),
            'enable_ecommerce_module' => class_exists('WooCommerce') ? 1 : 0,
            'enable_wc_product_search'=> 1,
            'enable_wc_rich_cards'    => 1,
            'enable_wc_catalog_index' => 1,
            'enable_wc_order_lookup'  => 1,
            'enable_wc_order_stepper' => 1,
            'enable_human_handoff'    => 1,
            'handoff_channel'         => 'calendly',
            'handoff_target'          => '',
            'handoff_button_label'    => '📅 Schedule a Discovery Call',
            'slack_discord_webhook'   => '',
            'bot_title'               => 'Agent Sidekick',
            'bot_logo_url'            => '',
            'show_logo_on_launcher'   => 0,
            'welcome_message'         => 'Hello! How can I assist you today?',
            'placeholder'             => 'Type your question...',
            'theme_color'             => '#0073aa',
            'glass_theme'             => 'auto',
            'position'                => 'right',
            'quick_suggestions'       => "What services do you offer?\nHow do I get in touch?\nWhat are your business hours?",
            'page_aware_suggestions'  => 1,
            'enable_rate_limit'       => 1,
            'rate_limit_count'        => 20,
            'rate_limit_window'       => 600,
        ];
    }

    public function sanitize_settings($input) {
        $existing = get_option(self::OPTION_NAME, []);
        $clean = [];
        $clean['enabled']                  = !empty($input['enabled']) ? 1 : 0;
        $clean['provider']                 = in_array($input['provider'] ?? '', ['gemini', 'openai', 'groq', 'n8n']) ? $input['provider'] : 'gemini';

        // Encrypt API keys at rest; leave blank on save to preserve existing encrypted key
        foreach (['gemini_api_key', 'openai_api_key', 'groq_api_key'] as $key_field) {
            $submitted = sanitize_text_field($input[$key_field] ?? '');
            if (!empty($submitted)) {
                $clean[$key_field] = class_exists('WP_AI_Chatbot_Security')
                    ? WP_AI_Chatbot_Security::encrypt_secret($submitted)
                    : $submitted;
            } else {
                $prev = $existing[$key_field] ?? '';
                $clean[$key_field] = (class_exists('WP_AI_Chatbot_Security') && !empty($prev))
                    ? WP_AI_Chatbot_Security::encrypt_secret($prev)
                    : $prev;
            }
        }

        $raw_gemini_model                  = sanitize_text_field($input['gemini_model'] ?? 'auto');
        if ($raw_gemini_model === 'auto' || preg_match('/^gemini-[0-9a-z.\-]+flash[0-9a-z.\-]*$/i', $raw_gemini_model)) {
            $clean['gemini_model'] = $raw_gemini_model;
        } else {
            $clean['gemini_model'] = 'auto';
        }
        $plain_gemini_key                  = class_exists('WP_AI_Chatbot_Security') ? WP_AI_Chatbot_Security::decrypt_secret($clean['gemini_api_key']) : $clean['gemini_api_key'];
        if (!empty($plain_gemini_key)) {
            delete_transient('wp_ai_gemini_active_model_' . md5($plain_gemini_key));
        }
        $clean['openai_model']             = sanitize_text_field($input['openai_model'] ?? 'gpt-4o-mini');
        $clean['groq_model']               = sanitize_text_field($input['groq_model'] ?? 'llama-3.3-70b-versatile');

        $raw_n8n                           = esc_url_raw($input['n8n_webhook_url'] ?? '', ['https']);
        $clean['n8n_webhook_url']          = (stripos($raw_n8n, 'https://') === 0) ? $raw_n8n : '';
        $clean['system_prompt']            = sanitize_textarea_field($input['system_prompt'] ?? '');
        $clean['brand_voice']              = in_array($input['brand_voice'] ?? '', ['friendly', 'concierge', 'casual', 'professional'], true) ? $input['brand_voice'] : 'friendly';
        $clean['auto_learn_content']       = !empty($input['auto_learn_content']) ? 1 : 0;
        $clean['knowledge_base']           = sanitize_textarea_field($input['knowledge_base'] ?? '');
        $clean['enable_lead_capture']      = !empty($input['enable_lead_capture']) ? 1 : 0;
        $clean['lead_notification_email']  = sanitize_email($input['lead_notification_email'] ?? get_option('admin_email'));
        $clean['enable_ecommerce_module']  = !empty($input['enable_ecommerce_module']) ? 1 : 0;
        $clean['enable_wc_product_search'] = !empty($input['enable_wc_product_search']) ? 1 : 0;
        $clean['enable_wc_rich_cards']     = !empty($input['enable_wc_rich_cards']) ? 1 : 0;
        $clean['enable_wc_catalog_index']  = !empty($input['enable_wc_catalog_index']) ? 1 : 0;
        $clean['enable_wc_order_lookup']   = !empty($input['enable_wc_order_lookup']) ? 1 : 0;
        delete_transient('wp_ai_wc_catalog_index');
        $clean['enable_wc_order_stepper']  = !empty($input['enable_wc_order_stepper']) ? 1 : 0;
        $clean['enable_human_handoff']     = !empty($input['enable_human_handoff']) ? 1 : 0;
        $clean['handoff_channel']          = in_array($input['handoff_channel'] ?? '', ['calendly', 'telegram', 'whatsapp', 'sms', 'phone', 'custom', 'email']) ? $input['handoff_channel'] : 'calendly';
        $clean['handoff_target']           = sanitize_text_field($input['handoff_target'] ?? '');
        $clean['handoff_button_label']     = sanitize_text_field($input['handoff_button_label'] ?? '');
        $raw_slack_webhook                 = esc_url_raw($input['slack_discord_webhook'] ?? '', ['https']);
        $clean['slack_discord_webhook']    = (stripos($raw_slack_webhook, 'https://') === 0) ? $raw_slack_webhook : '';
        $clean['bot_title']                = sanitize_text_field($input['bot_title'] ?? 'Agent Sidekick');
        $clean['bot_logo_url']             = esc_url_raw($input['bot_logo_url'] ?? '');
        $clean['show_logo_on_launcher']    = !empty($input['show_logo_on_launcher']) ? 1 : 0;
        $clean['welcome_message']          = sanitize_text_field($input['welcome_message'] ?? 'Hello! How can I assist you today?');
        $clean['placeholder']              = sanitize_text_field($input['placeholder'] ?? 'Type your question...');
        $clean['theme_color']              = sanitize_hex_color($input['theme_color'] ?? '#0073aa') ?: '#0073aa';
        $clean['glass_theme']              = in_array($input['glass_theme'] ?? '', ['auto', 'light', 'dark']) ? $input['glass_theme'] : 'auto';
        $clean['position']                 = in_array($input['position'] ?? '', ['left', 'right']) ? $input['position'] : 'right';
        $clean['quick_suggestions']        = sanitize_textarea_field($input['quick_suggestions'] ?? '');
        $clean['page_aware_suggestions']   = !empty($input['page_aware_suggestions']) ? 1 : 0;
        $clean['enable_rate_limit']        = !empty($input['enable_rate_limit']) ? 1 : 0;
        $clean['rate_limit_count']         = max(1, intval($input['rate_limit_count'] ?? 20));
        $clean['rate_limit_window']        = max(60, intval($input['rate_limit_window'] ?? 600));

        return $clean;
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = wp_parse_args(get_option(self::OPTION_NAME, []), self::get_defaults());
        $provider = $settings['provider'];
        $has_woocommerce = class_exists('WooCommerce');
        $leads = get_option('wp_ai_chatbot_leads', []);
        ?>
        <div class="wrap wp-ai-chat-settings-wrap">
            <h1 style="display: flex; align-items: center; gap: 8px;">
                <span class="dashicons dashicons-superhero-alt" style="font-size: 30px; width: 30px; height: 30px;"></span>
                <?php esc_html_e('Agent Sidekick Settings', 'wp-ai-chatbot'); ?>
                <span style="font-size: 13px; background: #e2e8f0; color: #475569; padding: 3px 8px; border-radius: 12px; vertical-align: middle; font-weight: normal; margin-left: 6px;">v<?php echo esc_html(WP_AI_CHATBOT_VERSION); ?></span>
            </h1>
            <p class="description"><?php esc_html_e('Configure your AI Agent Sidekick. Connects directly to Google Gemini (free API), OpenAI, Groq, or your own n8n workflow.', 'wp-ai-chatbot'); ?></p>

            <?php settings_errors(); ?>

            <form method="post" action="options.php" id="wp-ai-chat-form">
                <?php
                settings_fields('wp_ai_chatbot_settings_group');
                ?>

                <!-- Section 1: Provider & Credentials -->
                <div class="card" style="max-width: 900px; margin-top: 20px; padding: 20px;">
                    <h2>1. <?php esc_html_e('AI Provider Setup', 'wp-ai-chatbot'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="wp_ai_provider"><?php esc_html_e('Provider', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[provider]" id="wp_ai_provider" style="min-width: 250px;">
                                    <option value="gemini" <?php selected($provider, 'gemini'); ?>><?php esc_html_e('Google Gemini (Recommended / Fast & Free Tier)', 'wp-ai-chatbot'); ?></option>
                                    <option value="openai" <?php selected($provider, 'openai'); ?>><?php esc_html_e('OpenAI (ChatGPT / GPT-4o-mini)', 'wp-ai-chatbot'); ?></option>
                                    <option value="groq" <?php selected($provider, 'groq'); ?>><?php esc_html_e('Groq (Ultra-low latency Llama 3)', 'wp-ai-chatbot'); ?></option>
                                    <option value="n8n" <?php selected($provider, 'n8n'); ?>><?php esc_html_e('n8n / Custom Webhook', 'wp-ai-chatbot'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Choose how responses are generated. Google Gemini has a generous free tier directly from Google AI Studio.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>

                        <!-- Gemini Fields -->
                        <tr class="provider-fields provider-gemini" style="<?php echo ($provider !== 'gemini') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="gemini_api_key"><?php esc_html_e('Gemini API Key', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <?php $masked_gemini = class_exists('WP_AI_Chatbot_Security') ? WP_AI_Chatbot_Security::mask_secret($settings['gemini_api_key']) : ''; ?>
                                <input type="password" name="<?php echo self::OPTION_NAME; ?>[gemini_api_key]" id="gemini_api_key" value="" placeholder="<?php echo esc_attr($masked_gemini ? $masked_gemini . ' (Encrypted & saved — leave blank to keep)' : 'Paste your Gemini API key'); ?>" class="regular-text" autocomplete="new-password" />
                                <button type="button" class="button toggle-visibility" data-target="gemini_api_key"><?php esc_html_e('Show/Hide', 'wp-ai-chatbot'); ?></button>
                                <p class="description">
                                    <?php printf(
                                        __('Get a free API key at %s. Stored encrypted with AES-256-GCM and never exposed in page source.', 'wp-ai-chatbot'),
                                        '<a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">Google AI Studio</a>'
                                    ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr class="provider-fields provider-gemini" style="<?php echo ($provider !== 'gemini') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="gemini_model"><?php esc_html_e('Gemini Model', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[gemini_model]" id="gemini_model">
                                    <option value="auto" <?php selected($settings['gemini_model'], 'auto'); ?>>✨ Auto-Detect Newest Stable Flash (Recommended — Future-Proof)</option>
                                    <option value="gemini-3.5-flash-lite" <?php selected($settings['gemini_model'], 'gemini-3.5-flash-lite'); ?>>gemini-3.5-flash-lite (Fastest / Best Chat Value — 1M Context)</option>
                                    <option value="gemini-3.8-flash" <?php selected($settings['gemini_model'], 'gemini-3.8-flash'); ?>>gemini-3.8-flash (High-Intelligence — 1M Context)</option>
                                    <option value="gemini-2.5-flash-lite" <?php selected($settings['gemini_model'], 'gemini-2.5-flash-lite'); ?>>gemini-2.5-flash-lite (Legacy Fallback)</option>
                                    <option value="gemini-2.5-flash" <?php selected($settings['gemini_model'], 'gemini-2.5-flash'); ?>>gemini-2.5-flash (Legacy Fallback)</option>
                                </select>
                                <?php
                                $plain_gkey = class_exists('WP_AI_Chatbot_Security') ? WP_AI_Chatbot_Security::decrypt_secret($settings['gemini_api_key'] ?? '') : ($settings['gemini_api_key'] ?? '');
                                $active_detected = !empty($plain_gkey) ? get_transient('wp_ai_gemini_active_model_' . md5($plain_gkey)) : '';
                                if ($settings['gemini_model'] === 'auto' && !empty($active_detected)):
                                ?>
                                    <p style="margin: 6px 0 0 0; font-size: 12px; color: #059669; font-weight: 600;">
                                        ✓ <?php printf(esc_html__('Active auto-detected model: %s', 'wp-ai-chatbot'), esc_html($active_detected)); ?>
                                    </p>
                                <?php endif; ?>
                                <p class="description"><?php esc_html_e('"Auto-Detect" queries your Google AI Studio account and automatically picks the newest stable Flash-Lite / Flash model (and falls back seamlessly on 429 rate limits).', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>

                        <!-- OpenAI Fields -->
                        <tr class="provider-fields provider-openai" style="<?php echo ($provider !== 'openai') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="openai_api_key"><?php esc_html_e('OpenAI API Key', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <?php $masked_openai = class_exists('WP_AI_Chatbot_Security') ? WP_AI_Chatbot_Security::mask_secret($settings['openai_api_key']) : ''; ?>
                                <input type="password" name="<?php echo self::OPTION_NAME; ?>[openai_api_key]" id="openai_api_key" value="" placeholder="<?php echo esc_attr($masked_openai ? $masked_openai . ' (Encrypted & saved — leave blank to keep)' : 'Paste your OpenAI API key'); ?>" class="regular-text" autocomplete="new-password" />
                                <button type="button" class="button toggle-visibility" data-target="openai_api_key"><?php esc_html_e('Show/Hide', 'wp-ai-chatbot'); ?></button>
                                <p class="description"><?php esc_html_e('Get your API key at platform.openai.com. Stored encrypted with AES-256-GCM.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr class="provider-fields provider-openai" style="<?php echo ($provider !== 'openai') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="openai_model"><?php esc_html_e('OpenAI Model', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[openai_model]" id="openai_model">
                                    <option value="gpt-4o-mini" <?php selected($settings['openai_model'], 'gpt-4o-mini'); ?>>gpt-4o-mini (Cost-efficient)</option>
                                    <option value="gpt-4o" <?php selected($settings['openai_model'], 'gpt-4o'); ?>>gpt-4o (Flagship)</option>
                                </select>
                            </td>
                        </tr>

                        <!-- Groq Fields -->
                        <tr class="provider-fields provider-groq" style="<?php echo ($provider !== 'groq') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="groq_api_key"><?php esc_html_e('Groq API Key', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <?php $masked_groq = class_exists('WP_AI_Chatbot_Security') ? WP_AI_Chatbot_Security::mask_secret($settings['groq_api_key']) : ''; ?>
                                <input type="password" name="<?php echo self::OPTION_NAME; ?>[groq_api_key]" id="groq_api_key" value="" placeholder="<?php echo esc_attr($masked_groq ? $masked_groq . ' (Encrypted & saved — leave blank to keep)' : 'Paste your Groq API key'); ?>" class="regular-text" autocomplete="new-password" />
                                <button type="button" class="button toggle-visibility" data-target="groq_api_key"><?php esc_html_e('Show/Hide', 'wp-ai-chatbot'); ?></button>
                                <p class="description"><?php esc_html_e('Get your API key at console.groq.com', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr class="provider-fields provider-groq" style="<?php echo ($provider !== 'groq') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="groq_model"><?php esc_html_e('Groq Model', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo self::OPTION_NAME; ?>[groq_model]" id="groq_model" value="<?php echo esc_attr($settings['groq_model']); ?>" class="regular-text" />
                                <p class="description"><?php esc_html_e('E.g., llama-3.3-70b-versatile or llama3-8b-8192', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>

                        <!-- n8n Fields -->
                        <tr class="provider-fields provider-n8n" style="<?php echo ($provider !== 'n8n') ? 'display:none;' : ''; ?>">
                            <th scope="row"><label for="n8n_webhook_url"><?php esc_html_e('n8n Webhook URL', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="url" name="<?php echo self::OPTION_NAME; ?>[n8n_webhook_url]" id="n8n_webhook_url" value="<?php echo esc_attr($settings['n8n_webhook_url']); ?>" class="large-text" placeholder="https://your-n8n-instance.com/webhook/chat" />
                                <p class="description"><?php esc_html_e('WordPress sends { "message": "...", "history": [...], "page_title": "...", "page_url": "..." } and expects { "output": "..." } or text in response.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>

                        <!-- Test Connection Button -->
                        <tr>
                            <th scope="row"><?php esc_html_e('Test Connection', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <button type="button" id="btn-test-connection" class="button button-secondary"><?php esc_html_e('Test AI Connection Now', 'wp-ai-chatbot'); ?></button>
                                <span id="test-connection-status" style="margin-left: 10px; font-weight: 500;"></span>
                                <p class="description"><?php esc_html_e('Tip: Save your settings first, then click here to verify that WordPress can connect successfully.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Section 2: Site Knowledge & Training -->
                <div class="card" style="max-width: 900px; margin-top: 20px; padding: 20px;">
                    <h2>2. <?php esc_html_e('Site Knowledge & Training', 'wp-ai-chatbot'); ?></h2>
                    <p class="description"><?php esc_html_e('Give the chatbot knowledge about this specific website so it can accurately answer visitor questions.', 'wp-ai-chatbot'); ?></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Auto-Learn Site Content', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[auto_learn_content]" value="1" <?php checked($settings['auto_learn_content'], 1); ?> />
                                    <strong><?php esc_html_e('Enable Automatic Content Search (Native Mini-RAG)', 'wp-ai-chatbot'); ?></strong>
                                </label>
                                <p class="description"><?php esc_html_e('When a visitor asks a question, WordPress automatically searches your published Pages, Blog Posts, and WooCommerce Products for matching keywords and feeds relevant excerpts to the AI. Whenever you edit or add a page, the bot automatically learns the update!', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="knowledge_base"><?php esc_html_e('Business Info & FAQs', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px; flex-wrap: wrap;">
                                    <button type="button" id="btn-scan-site" class="button button-secondary">
                                        ✨ <?php esc_html_e('Auto-Scan My Site', 'wp-ai-chatbot'); ?>
                                    </button>
                                    <span id="scan-site-status" style="font-size: 12.5px; font-weight: 500;"></span>
                                </div>
                                <textarea name="<?php echo self::OPTION_NAME; ?>[knowledge_base]" id="knowledge_base" rows="8" class="large-text"><?php echo esc_textarea($settings['knowledge_base']); ?></textarea>
                                <p class="description"><?php esc_html_e('Click "Auto-Scan My Site" to automatically read your key pages and build a structured Business Brief & FAQ using your saved API key—or type/edit your hours, policies, and pricing manually.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="brand_voice"><?php esc_html_e('Brand Voice', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[brand_voice]" id="brand_voice">
                                    <option value="friendly" <?php selected($settings['brand_voice'] ?? 'friendly', 'friendly'); ?>><?php esc_html_e('Friendly & Conversational (Default)', 'wp-ai-chatbot'); ?></option>
                                    <option value="casual" <?php selected($settings['brand_voice'] ?? 'friendly', 'casual'); ?>><?php esc_html_e('Casual & Modern (DTC / Streetwear)', 'wp-ai-chatbot'); ?></option>
                                    <option value="concierge" <?php selected($settings['brand_voice'] ?? 'friendly', 'concierge'); ?>><?php esc_html_e('Warm Luxury Concierge (Boutique)', 'wp-ai-chatbot'); ?></option>
                                    <option value="professional" <?php selected($settings['brand_voice'] ?? 'friendly', 'professional'); ?>><?php esc_html_e('Direct & Professional (Agency / B2B)', 'wp-ai-chatbot'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Shapes how natural and human the assistant sounds—preventing robotic filler and matching your brand personality.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="system_prompt"><?php esc_html_e('System Prompt (Persona)', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <textarea name="<?php echo self::OPTION_NAME; ?>[system_prompt]" id="system_prompt" rows="3" class="large-text"><?php echo esc_textarea($settings['system_prompt']); ?></textarea>
                                <p class="description"><?php esc_html_e('Defines the bot tone and demeanor (e.g. friendly, concise, formal).', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Section 3: Agency & Lead Generation -->
                <?php $leads_enabled = !empty($settings['enable_lead_capture']); ?>
                <div class="card wp-ai-module-card" style="max-width: 900px; margin-top: 20px; padding: 20px; border-left: 4px solid #3b82f6;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <h2 style="margin: 0;">3. <?php esc_html_e('Agency & Lead Generation', 'wp-ai-chatbot'); ?></h2>
                        <label class="wp-ai-section-toggle" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; font-size: 13px;">
                            <input type="checkbox" class="wp-ai-module-switch" data-target="section-leads-body" name="<?php echo self::OPTION_NAME; ?>[enable_lead_capture]" value="1" <?php checked($leads_enabled, true); ?> />
                            <span class="wp-ai-toggle-pill"></span>
                            <span class="wp-ai-toggle-label"><?php echo $leads_enabled ? esc_html__('Enabled', 'wp-ai-chatbot') : esc_html__('Disabled', 'wp-ai-chatbot'); ?></span>
                        </label>
                    </div>
                    <p class="description" style="margin-top: 6px;"><?php esc_html_e('Ideal for agencies, consultancies, and service businesses to turn casual visitors into paying clients. Toggle off on e-commerce stores if not needed.', 'wp-ai-chatbot'); ?></p>
                    <div id="section-leads-body" style="<?php echo $leads_enabled ? '' : 'display:none;'; ?>">
                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="lead_notification_email"><?php esc_html_e('Lead Notification Email', 'wp-ai-chatbot'); ?></label></th>
                                <td>
                                    <input type="email" name="<?php echo self::OPTION_NAME; ?>[lead_notification_email]" id="lead_notification_email" value="<?php echo esc_attr($settings['lead_notification_email']); ?>" class="regular-text" />
                                    <p class="description"><?php esc_html_e('When a visitor asks for a quote, pricing, or consultation, the bot collects their contact info and emails this address. Defaults to your WordPress admin email.', 'wp-ai-chatbot'); ?></p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- Section 4: WooCommerce & E-Commerce Store -->
                <?php $ecom_enabled = isset($settings['enable_ecommerce_module']) ? !empty($settings['enable_ecommerce_module']) : $has_woocommerce; ?>
                <div class="card wp-ai-module-card" style="max-width: 900px; margin-top: 20px; padding: 20px; border-left: 4px solid #7c3aed;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <h2 style="margin: 0; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <span>4. <?php esc_html_e('WooCommerce & E-Commerce Store', 'wp-ai-chatbot'); ?></span>
                            <?php if ($has_woocommerce): ?>
                                <span style="font-size: 11px; background: #dcfce7; color: #166534; padding: 2px 8px; border-radius: 10px; font-weight: 600;">✓ WooCommerce Active</span>
                            <?php else: ?>
                                <span style="font-size: 11px; background: #f1f5f9; color: #64748b; padding: 2px 8px; border-radius: 10px; font-weight: 600;">WooCommerce Not Detected</span>
                            <?php endif; ?>
                        </h2>
                        <label class="wp-ai-section-toggle" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; font-size: 13px;">
                            <input type="checkbox" class="wp-ai-module-switch" data-target="section-ecommerce-body" name="<?php echo self::OPTION_NAME; ?>[enable_ecommerce_module]" value="1" <?php checked($ecom_enabled, true); ?> />
                            <span class="wp-ai-toggle-pill"></span>
                            <span class="wp-ai-toggle-label"><?php echo $ecom_enabled ? esc_html__('Enabled', 'wp-ai-chatbot') : esc_html__('Disabled', 'wp-ai-chatbot'); ?></span>
                        </label>
                    </div>
                    <p class="description" style="margin-top: 6px;"><?php esc_html_e('Features designed for online stores and e-commerce websites. Toggle off on agency or portfolio sites.', 'wp-ai-chatbot'); ?></p>
                    <div id="section-ecommerce-body" style="<?php echo $ecom_enabled ? '' : 'display:none;'; ?>">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Product & Price Search', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enable_wc_product_search]" value="1" <?php checked($settings['enable_wc_product_search'], 1); ?> />
                                    <strong><?php esc_html_e('Include live product prices, stock status, and direct store links', 'wp-ai-chatbot'); ?></strong>
                                </label>
                                <p class="description"><?php esc_html_e('When customers ask about products (e.g., "Do you have oversized hoodies?"), the bot returns exact live prices, inventory status, and links.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Interactive Product Cards', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enable_wc_rich_cards]" value="1" <?php checked($settings['enable_wc_rich_cards'] ?? 1, 1); ?> />
                                    <strong><?php esc_html_e('Display rich product cards with 1-click "Add to Cart" (DigitalGenius style)', 'wp-ai-chatbot'); ?></strong>
                                </label>
                                <p class="description"><?php esc_html_e('Renders visual product cards directly inside the chat with thumbnail, live price, stock badge, and instant AJAX "Add to Cart" button.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Compact Catalog Index', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enable_wc_catalog_index]" value="1" <?php checked($settings['enable_wc_catalog_index'] ?? 1, 1); ?> />
                                    <strong><?php esc_html_e('Include compact full-catalog index in AI context (up to 150 products)', 'wp-ai-chatbot'); ?></strong>
                                </label>
                                <p class="description"><?php esc_html_e('Caches a lightweight 1-line-per-product index (auto-refreshed when you edit products) so the AI can accurately compare items, filter by budget (e.g. "under $30"), and recommend across your entire store.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Order Status Lookup', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enable_wc_order_lookup]" value="1" <?php checked($settings['enable_wc_order_lookup'], 1); ?> />
                                    <strong><?php esc_html_e('Enable automated order lookup ("Where is my order #1234?")', 'wp-ai-chatbot'); ?></strong>
                                </label>
                                <p class="description"><?php esc_html_e('When a customer provides their order number, the bot checks WooCommerce in real time to report shipping and fulfillment status.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Visual WISMO Stepper', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enable_wc_order_stepper]" value="1" <?php checked($settings['enable_wc_order_stepper'] ?? 1, 1); ?> />
                                    <strong><?php esc_html_e('Display visual shipping timeline stepper (Placed ➔ Processing ➔ Shipped ➔ Delivered)', 'wp-ai-chatbot'); ?></strong>
                                </label>
                                <p class="description"><?php esc_html_e('Displays a high-end visual progress bar with order total, item count, and 1-click carrier tracking link.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                    </table>
                    </div>
                </div>

                <!-- Section 5: Human Support Handoff & Channels -->
                <?php $handoff_enabled = !empty($settings['enable_human_handoff']); ?>
                <div class="card wp-ai-module-card" style="max-width: 900px; margin-top: 20px; padding: 20px; border-left: 4px solid #10b981;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <h2 style="margin: 0;">5. <?php esc_html_e('Human Support Handoff & Channels', 'wp-ai-chatbot'); ?></h2>
                        <label class="wp-ai-section-toggle" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; font-size: 13px;">
                            <input type="checkbox" class="wp-ai-module-switch" data-target="section-handoff-body" name="<?php echo self::OPTION_NAME; ?>[enable_human_handoff]" value="1" <?php checked($handoff_enabled, true); ?> />
                            <span class="wp-ai-toggle-pill"></span>
                            <span class="wp-ai-toggle-label"><?php echo $handoff_enabled ? esc_html__('Enabled', 'wp-ai-chatbot') : esc_html__('Disabled', 'wp-ai-chatbot'); ?></span>
                        </label>
                    </div>
                    <p class="description" style="margin-top: 6px;"><?php esc_html_e('When a visitor wants to talk to a real person or the bot encounters an unresolved issue, seamlessly connect them to your human team.', 'wp-ai-chatbot'); ?></p>
                    <div id="section-handoff-body" style="<?php echo $handoff_enabled ? '' : 'display:none;'; ?>">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="handoff_channel"><?php esc_html_e('Handoff Channel', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[handoff_channel]" id="handoff_channel" style="min-width: 300px;">
                                    <option value="calendly" <?php selected($settings['handoff_channel'], 'calendly'); ?>><?php esc_html_e('📅 Calendar Booking (Calendly, Cal.com, TidyCal) — Best for Agencies', 'wp-ai-chatbot'); ?></option>
                                    <option value="telegram" <?php selected($settings['handoff_channel'], 'telegram'); ?>><?php esc_html_e('💬 Telegram Direct Message', 'wp-ai-chatbot'); ?></option>
                                    <option value="whatsapp" <?php selected($settings['handoff_channel'], 'whatsapp'); ?>><?php esc_html_e('💬 WhatsApp Support', 'wp-ai-chatbot'); ?></option>
                                    <option value="sms" <?php selected($settings['handoff_channel'], 'sms'); ?>><?php esc_html_e('📱 Direct SMS / Text Message', 'wp-ai-chatbot'); ?></option>
                                    <option value="phone" <?php selected($settings['handoff_channel'], 'phone'); ?>><?php esc_html_e('📞 Direct Phone Call', 'wp-ai-chatbot'); ?></option>
                                    <option value="custom" <?php selected($settings['handoff_channel'], 'custom'); ?>><?php esc_html_e('🔗 Custom Helpdesk / Contact Link (Help Scout, Gorgias, etc.)', 'wp-ai-chatbot'); ?></option>
                                    <option value="email" <?php selected($settings['handoff_channel'], 'email'); ?>><?php esc_html_e('📩 Email Support Team Directly', 'wp-ai-chatbot'); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr id="row-handoff-target">
                            <th scope="row"><label for="handoff_target" id="label-handoff-target"><?php esc_html_e('Channel Link / Target', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo self::OPTION_NAME; ?>[handoff_target]" id="handoff_target" value="<?php echo esc_attr($settings['handoff_target']); ?>" class="large-text" placeholder="https://calendly.com/your-agency/15min" />
                                <p class="description" id="desc-handoff-target"><?php esc_html_e('Paste your Calendly, Cal.com, or booking URL.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="handoff_button_label"><?php esc_html_e('Action Button Text', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo self::OPTION_NAME; ?>[handoff_button_label]" id="handoff_button_label" value="<?php echo esc_attr($settings['handoff_button_label']); ?>" class="regular-text" placeholder="Connect with a Team Member" />
                                <p class="description"><?php esc_html_e('The text displayed on the interactive button presented to the visitor in chat.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="slack_discord_webhook"><?php esc_html_e('Team Alert Webhook (Slack / Discord)', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="url" name="<?php echo self::OPTION_NAME; ?>[slack_discord_webhook]" id="slack_discord_webhook" value="<?php echo esc_attr($settings['slack_discord_webhook']); ?>" class="large-text" placeholder="https://hooks.slack.com/services/... or https://discord.com/api/webhooks/..." />
                                <p class="description"><?php esc_html_e('Optional: Paste an incoming Slack or Discord Webhook URL. Whenever a visitor requests human help, an instant alert is sent to your team channel with their question and current page!', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                    </table>
                    </div>
                </div>

                <!-- Section 6: Appearance & Widget Customization -->
                <div class="card" style="max-width: 900px; margin-top: 20px; padding: 20px;">
                    <h2>6. <?php esc_html_e('Appearance & Widget Settings', 'wp-ai-chatbot'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Floating Widget', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enabled]" value="1" <?php checked($settings['enabled'], 1); ?> />
                                    <?php esc_html_e('Enable floating chat widget on all site pages', 'wp-ai-chatbot'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('You can also embed the chatbot anywhere using shortcode: [wp_ai_chat]', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="bot_title"><?php esc_html_e('Chatbot Title', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo self::OPTION_NAME; ?>[bot_title]" id="bot_title" value="<?php echo esc_attr($settings['bot_title']); ?>" class="regular-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="bot_logo_url"><?php esc_html_e('Agent Logo / Avatar', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <?php $logo_url = $settings['bot_logo_url'] ?? ''; ?>
                                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                                    <div id="wp-ai-logo-preview" style="width: 44px; height: 44px; border-radius: 50%; overflow: hidden; background: linear-gradient(135deg, #0ea5e9 0%, #0073aa 100%); display: flex; align-items: center; justify-content: center; border: 2px solid #e2e8f0; flex-shrink: 0;">
                                        <?php if (!empty($logo_url)): ?>
                                            <img src="<?php echo esc_url($logo_url); ?>" alt="" style="width: 100%; height: 100%; object-fit: cover;" />
                                        <?php else: ?>
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/></svg>
                                        <?php endif; ?>
                                    </div>
                                    <input type="hidden" name="<?php echo self::OPTION_NAME; ?>[bot_logo_url]" id="bot_logo_url" value="<?php echo esc_attr($logo_url); ?>" />
                                    <button type="button" id="btn-upload-logo" class="button button-secondary"><?php esc_html_e('Upload / Choose Logo', 'wp-ai-chatbot'); ?></button>
                                    <button type="button" id="btn-remove-logo" class="button button-link-delete" style="<?php echo empty($logo_url) ? 'display:none;' : ''; ?>"><?php esc_html_e('Reset to Default Star', 'wp-ai-chatbot'); ?></button>
                                </div>
                                <p class="description"><?php esc_html_e('Upload a square PNG, SVG, or WebP logo (recommended 128×128px) to replace the default AI sparkle icon in the chat header and message avatars.', 'wp-ai-chatbot'); ?></p>
                                <label style="display: inline-block; margin-top: 8px;">
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[show_logo_on_launcher]" value="1" <?php checked($settings['show_logo_on_launcher'] ?? 0, 1); ?> />
                                    <span><?php esc_html_e('Also display custom logo inside the floating launcher button', 'wp-ai-chatbot'); ?></span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="welcome_message"><?php esc_html_e('Welcome Greeting', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo self::OPTION_NAME; ?>[welcome_message]" id="welcome_message" value="<?php echo esc_attr($settings['welcome_message']); ?>" class="large-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="quick_suggestions"><?php esc_html_e('Starter Suggestions', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <textarea name="<?php echo self::OPTION_NAME; ?>[quick_suggestions]" id="quick_suggestions" rows="3" class="large-text"><?php echo esc_textarea($settings['quick_suggestions']); ?></textarea>
                                <p class="description"><?php esc_html_e('One clickable suggestion per line. Shown to visitors when they first open the chat widget.', 'wp-ai-chatbot'); ?></p>
                                <label style="display: inline-block; margin-top: 8px;">
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[page_aware_suggestions]" value="1" <?php checked($settings['page_aware_suggestions'] ?? 1, 1); ?> />
                                    <strong><?php esc_html_e('Auto-adapt starter suggestions on WooCommerce Product, Cart & Checkout pages', 'wp-ai-chatbot'); ?></strong>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="placeholder"><?php esc_html_e('Input Placeholder', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo self::OPTION_NAME; ?>[placeholder]" id="placeholder" value="<?php echo esc_attr($settings['placeholder']); ?>" class="regular-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="theme_color"><?php esc_html_e('Brand Accent Color', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="color" name="<?php echo self::OPTION_NAME; ?>[theme_color]" id="theme_color" value="<?php echo esc_attr($settings['theme_color']); ?>" />
                                <span style="margin-left: 8px;"><?php echo esc_html($settings['theme_color']); ?></span>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="glass_theme"><?php esc_html_e('Glass Theme Mode', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[glass_theme]" id="glass_theme">
                                    <option value="auto" <?php selected($settings['glass_theme'] ?? 'auto', 'auto'); ?>><?php esc_html_e('Auto — Match Visitor OS / Browser (Recommended)', 'wp-ai-chatbot'); ?></option>
                                    <option value="light" <?php selected($settings['glass_theme'] ?? 'auto', 'light'); ?>><?php esc_html_e('Light Liquid Glass', 'wp-ai-chatbot'); ?></option>
                                    <option value="dark" <?php selected($settings['glass_theme'] ?? 'auto', 'dark'); ?>><?php esc_html_e('Dark Smoked Glass', 'wp-ai-chatbot'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Automatically switches between Light Liquid Glass and Dark Smoked Glass to match each visitor\'s system preference.', 'wp-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="position"><?php esc_html_e('Widget Position', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <select name="<?php echo self::OPTION_NAME; ?>[position]" id="position">
                                    <option value="right" <?php selected($settings['position'], 'right'); ?>><?php esc_html_e('Bottom Right', 'wp-ai-chatbot'); ?></option>
                                    <option value="left" <?php selected($settings['position'], 'left'); ?>><?php esc_html_e('Bottom Left', 'wp-ai-chatbot'); ?></option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Section 7: Security & Abuse Protection -->
                <div class="card" style="max-width: 900px; margin-top: 20px; padding: 20px;">
                    <h2>7. <?php esc_html_e('Rate Limiting & Protection', 'wp-ai-chatbot'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Rate Limiter', 'wp-ai-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo self::OPTION_NAME; ?>[enable_rate_limit]" value="1" <?php checked($settings['enable_rate_limit'], 1); ?> />
                                    <?php esc_html_e('Protect API budget by limiting messages per visitor IP', 'wp-ai-chatbot'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="rate_limit_count"><?php esc_html_e('Max Messages', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="number" name="<?php echo self::OPTION_NAME; ?>[rate_limit_count]" id="rate_limit_count" value="<?php echo esc_attr($settings['rate_limit_count']); ?>" class="small-text" min="1" max="100" />
                                <?php esc_html_e('messages per visitor within window', 'wp-ai-chatbot'); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="rate_limit_window"><?php esc_html_e('Time Window', 'wp-ai-chatbot'); ?></label></th>
                            <td>
                                <input type="number" name="<?php echo self::OPTION_NAME; ?>[rate_limit_window]" id="rate_limit_window" value="<?php echo esc_attr($settings['rate_limit_window']); ?>" class="small-text" min="60" max="86400" />
                                <?php esc_html_e('seconds (e.g. 600 = 10 minutes)', 'wp-ai-chatbot'); ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button(__('Save Chatbot Settings', 'wp-ai-chatbot')); ?>
            </form>

            <!-- Section 8: Captured Leads Log (For Agencies & Store Owners) -->
            <div class="card" style="max-width: 900px; margin-top: 30px; padding: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <div>
                        <h2 style="margin: 0;"><?php esc_html_e('8. Captured Leads Log', 'wp-ai-chatbot'); ?></h2>
                        <p class="description" style="margin: 4px 0 0 0;"><?php esc_html_e('Prospective client inquiries captured directly from chat conversations.', 'wp-ai-chatbot'); ?></p>
                    </div>
                    <?php if (!empty($leads)): ?>
                        <button type="button" id="btn-clear-leads" class="button button-link-delete" style="color: #b32d2e;"><?php esc_html_e('Clear Leads Log', 'wp-ai-chatbot'); ?></button>
                    <?php endif; ?>
                </div>

                <?php if (empty($leads)): ?>
                    <p style="color: #64748b; font-style: italic; padding: 15px 0;">
                        <?php esc_html_e('No leads captured yet. As visitors chat and provide their contact info, inquiries will appear here automatically.', 'wp-ai-chatbot'); ?>
                    </p>
                <?php else: ?>
                    <table class="widefat striped" style="border: 1px solid #e2e8f0; border-radius: 4px;">
                        <thead>
                            <tr>
                                <th style="width: 140px;"><?php esc_html_e('Date', 'wp-ai-chatbot'); ?></th>
                                <th style="width: 130px;"><?php esc_html_e('Name', 'wp-ai-chatbot'); ?></th>
                                <th style="width: 160px;"><?php esc_html_e('Email / Phone', 'wp-ai-chatbot'); ?></th>
                                <th><?php esc_html_e('Inquiry / Notes', 'wp-ai-chatbot'); ?></th>
                                <th style="width: 150px;"><?php esc_html_e('Page Source', 'wp-ai-chatbot'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leads as $lead): ?>
                                <tr>
                                    <td><?php echo esc_html(mysql2date('M j, Y g:i a', $lead['date'] ?? '')); ?></td>
                                    <td><strong><?php echo esc_html($lead['name'] ?: 'Anonymous'); ?></strong></td>
                                    <td>
                                        <?php if (!empty($lead['email'])): ?>
                                            <a href="mailto:<?php echo esc_attr($lead['email']); ?>"><?php echo esc_html($lead['email']); ?></a><br/>
                                        <?php endif; ?>
                                        <?php if (!empty($lead['phone'])): ?>
                                            <span style="color: #64748b; font-size: 12px;"><?php echo esc_html($lead['phone']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo esc_html($lead['notes'] ?: 'No notes provided'); ?></td>
                                    <td>
                                        <?php if (!empty($lead['page_title'])): ?>
                                            <a href="<?php echo esc_url($lead['page_url']); ?>" target="_blank" rel="noopener">
                                                <?php echo esc_html($lead['page_title']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="color: #94a3b8;">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <style>
        .wp-ai-section-toggle input[type="checkbox"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .wp-ai-toggle-pill {
            position: relative;
            display: inline-block;
            width: 40px;
            height: 22px;
            background: #cbd5e1;
            border-radius: 9999px;
            transition: background 0.2s ease;
        }
        .wp-ai-toggle-pill::after {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.2);
            transition: transform 0.2s ease;
        }
        .wp-ai-section-toggle input:checked + .wp-ai-toggle-pill {
            background: #22c55e;
        }
        .wp-ai-section-toggle input:checked + .wp-ai-toggle-pill::after {
            transform: translateX(18px);
        }
        </style>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Section master toggles (show/hide module settings)
            document.querySelectorAll('.wp-ai-module-switch').forEach(function(toggle) {
                toggle.addEventListener('change', function() {
                    const targetEl = document.getElementById(this.getAttribute('data-target'));
                    const labelEl = this.closest('.wp-ai-section-toggle').querySelector('.wp-ai-toggle-label');
                    if (targetEl) {
                        targetEl.style.display = this.checked ? '' : 'none';
                    }
                    if (labelEl) {
                        labelEl.textContent = this.checked ? 'Enabled' : 'Disabled';
                    }
                });
            });

            // WordPress Media Library picker for Custom Agent Logo
            const uploadLogoBtn = document.getElementById('btn-upload-logo');
            const removeLogoBtn = document.getElementById('btn-remove-logo');
            const logoUrlInput = document.getElementById('bot_logo_url');
            const logoPreview = document.getElementById('wp-ai-logo-preview');
            const defaultStarSvg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/></svg>';
            let mediaFrame;

            if (uploadLogoBtn && typeof wp !== 'undefined' && wp.media) {
                uploadLogoBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (mediaFrame) {
                        mediaFrame.open();
                        return;
                    }
                    mediaFrame = wp.media({
                        title: 'Select or Upload Agent Logo',
                        button: { text: 'Use as Agent Logo' },
                        library: { type: 'image' },
                        multiple: false
                    });
                    mediaFrame.on('select', function() {
                        const attachment = mediaFrame.state().get('selection').first().toJSON();
                        if (attachment && attachment.url) {
                            logoUrlInput.value = attachment.url;
                            logoPreview.innerHTML = '<img src="' + attachment.url + '" alt="" style="width:100%;height:100%;object-fit:cover;" />';
                            if (removeLogoBtn) removeLogoBtn.style.display = '';
                        }
                    });
                    mediaFrame.open();
                });
            }

            if (removeLogoBtn) {
                removeLogoBtn.addEventListener('click', function() {
                    logoUrlInput.value = '';
                    logoPreview.innerHTML = defaultStarSvg;
                    removeLogoBtn.style.display = 'none';
                });
            }

            // Provider switcher
            const providerSelect = document.getElementById('wp_ai_provider');
            providerSelect.addEventListener('change', function() {
                document.querySelectorAll('.provider-fields').forEach(function(row) {
                    row.style.display = 'none';
                });
                const selected = providerSelect.value;
                document.querySelectorAll('.provider-' + selected).forEach(function(row) {
                    row.style.display = '';
                });
            });

            // Handoff channel switcher
            const handoffChannelSelect = document.getElementById('handoff_channel');
            const handoffTargetRow = document.getElementById('row-handoff-target');
            const handoffTargetInput = document.getElementById('handoff_target');
            const handoffTargetDesc = document.getElementById('desc-handoff-target');

            function updateHandoffFields() {
                const channel = handoffChannelSelect.value;
                if (channel === 'email') {
                    handoffTargetRow.style.display = 'none';
                } else {
                    handoffTargetRow.style.display = '';
                    if (channel === 'calendly') {
                        handoffTargetInput.placeholder = 'https://calendly.com/your-agency/15min';
                        handoffTargetDesc.textContent = 'Paste your Calendly, Cal.com, or TidyCal booking URL.';
                    } else if (channel === 'telegram') {
                        handoffTargetInput.placeholder = 'yourusername (or https://t.me/yourusername)';
                        handoffTargetDesc.textContent = 'Enter your Telegram username or link.';
                    } else if (channel === 'whatsapp') {
                        handoffTargetInput.placeholder = '+1234567890';
                        handoffTargetDesc.textContent = 'Enter your WhatsApp phone number with country code.';
                    } else if (channel === 'sms') {
                        handoffTargetInput.placeholder = '+1234567890';
                        handoffTargetDesc.textContent = 'Enter your mobile phone number for direct SMS.';
                    } else if (channel === 'phone') {
                        handoffTargetInput.placeholder = '+1234567890';
                        handoffTargetDesc.textContent = 'Enter your phone number for click-to-call.';
                    } else if (channel === 'custom') {
                        handoffTargetInput.placeholder = 'https://support.yourcompany.com or Gorgias/Help Scout URL';
                        handoffTargetDesc.textContent = 'Paste your external helpdesk or support page link.';
                    }
                }
            }

            if (handoffChannelSelect) {
                handoffChannelSelect.addEventListener('change', updateHandoffFields);
                updateHandoffFields();
            }

            // Toggle visibility for password fields
            document.querySelectorAll('.toggle-visibility').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    const input = document.getElementById(targetId);
                    if (input) {
                        input.type = (input.type === 'password') ? 'text' : 'password';
                    }
                });
            });

            // Test connection AJAX
            const testBtn = document.getElementById('btn-test-connection');
            const statusEl = document.getElementById('test-connection-status');
            testBtn.addEventListener('click', function() {
                statusEl.textContent = 'Testing connection...';
                statusEl.style.color = '#555';
                testBtn.disabled = true;

                fetch('<?php echo esc_url(rest_url('wp-ai-chatbot/v1/test-connection')); ?>', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>'
                    }
                })
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    testBtn.disabled = false;
                    if (data.success) {
                        statusEl.textContent = '✓ ' + (data.reply || 'Success! Connection established.');
                        statusEl.style.color = '#46b450';
                    } else {
                        statusEl.textContent = '✗ ' + (data.message || 'Connection failed.');
                        statusEl.style.color = '#dc3232';
                    }
                })
                .catch(function(err) {
                    testBtn.disabled = false;
                    statusEl.textContent = '✗ Network error: ' + err.message;
                    statusEl.style.color = '#dc3232';
                });
            });

            // Auto-Scan My Site AJAX
            const scanBtn = document.getElementById('btn-scan-site');
            const scanStatusEl = document.getElementById('scan-site-status');
            const kbTextarea = document.getElementById('knowledge_base');
            if (scanBtn && kbTextarea) {
                scanBtn.addEventListener('click', function() {
                    if (kbTextarea.value.trim().length > 0 && !confirm('Replace the current Business Info & FAQs with an AI-generated summary of your website? (You can still review and edit before saving.)')) {
                        return;
                    }
                    scanBtn.disabled = true;
                    scanStatusEl.textContent = 'Scanning your pages and generating brief...';
                    scanStatusEl.style.color = '#555';

                    fetch('<?php echo esc_url(rest_url('wp-ai-chatbot/v1/scan-site')); ?>', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>'
                        }
                    })
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        scanBtn.disabled = false;
                        if (data.success && data.brief) {
                            kbTextarea.value = data.brief;
                            scanStatusEl.textContent = '✓ Scanned ' + (data.pages_scanned || 0) + ' pages! Review below and click Save Settings.';
                            scanStatusEl.style.color = '#46b450';
                        } else {
                            scanStatusEl.textContent = '✗ ' + (data.message || 'Scan failed. Make sure your API key is saved first.');
                            scanStatusEl.style.color = '#dc3232';
                        }
                    })
                    .catch(function(err) {
                        scanBtn.disabled = false;
                        scanStatusEl.textContent = '✗ Network error: ' + err.message;
                        scanStatusEl.style.color = '#dc3232';
                    });
                });
            }

            // Clear Leads AJAX
            const clearLeadsBtn = document.getElementById('btn-clear-leads');
            if (clearLeadsBtn) {
                clearLeadsBtn.addEventListener('click', function() {
                    if (confirm('Are you sure you want to clear all captured leads?')) {
                        fetch('<?php echo esc_url(rest_url('wp-ai-chatbot/v1/clear-leads')); ?>', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>'
                            }
                        })
                        .then(function() {
                            window.location.reload();
                        });
                    }
                });
            }
        });
        </script>
        <?php
    }

    /**
     * Render main WordPress Dashboard Glance Widget
     */
    public function render_dashboard_widget() {
        $settings = wp_parse_args(get_option(self::OPTION_NAME, []), self::get_defaults());
        $leads = get_option('wp_ai_chatbot_leads', []);
        $is_enabled = !empty($settings['enabled']);
        $provider_labels = [
            'gemini' => 'Google Gemini',
            'openai' => 'OpenAI ChatGPT',
            'groq'   => 'Groq (Llama 3)',
            'n8n'    => 'n8n Webhook',
        ];
        $provider_name = $provider_labels[$settings['provider']] ?? ucfirst($settings['provider']);
        $model_name = ($settings['provider'] === 'gemini') ? $settings['gemini_model'] : (($settings['provider'] === 'openai') ? $settings['openai_model'] : $settings['groq_model']);
        if ($model_name === 'auto') {
            $model_name = '✨ Auto-Detect Best Flash';
        }
        ?>
        <div style="font-family: inherit;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid #e2e8f0;">
                <div>
                    <strong style="font-size: 13px; color: #1e293b;"><?php esc_html_e('Agent Status:', 'wp-ai-chatbot'); ?></strong>
                    <?php if ($is_enabled): ?>
                        <span style="display: inline-flex; align-items: center; gap: 5px; background: #dcfce7; color: #166534; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 12px; margin-left: 6px;">
                            <span style="width: 7px; height: 7px; border-radius: 50%; background: #22c55e;"></span> <?php esc_html_e('Active & Live', 'wp-ai-chatbot'); ?>
                        </span>
                    <?php else: ?>
                        <span style="display: inline-flex; align-items: center; gap: 5px; background: #fee2e2; color: #991b1b; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 12px; margin-left: 6px;">
                            <span style="width: 7px; height: 7px; border-radius: 50%; background: #ef4444;"></span> <?php esc_html_e('Inactive', 'wp-ai-chatbot'); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <span style="font-size: 12px; color: #64748b;">v<?php echo esc_html(WP_AI_CHATBOT_VERSION); ?></span>
            </div>

            <p style="margin: 6px 0; font-size: 13px;">
                <strong><?php esc_html_e('AI Engine:', 'wp-ai-chatbot'); ?></strong> <?php echo esc_html($provider_name); ?> <span style="color: #64748b;">(<?php echo esc_html($model_name); ?>)</span>
            </p>
            <p style="margin: 6px 0; font-size: 13px;">
                <strong><?php esc_html_e('Support Handoff:', 'wp-ai-chatbot'); ?></strong>
                <?php if (!empty($settings['enable_human_handoff'])): ?>
                    <span style="color: #059669; font-weight: 500;">✓ <?php esc_html_e('Enabled', 'wp-ai-chatbot'); ?> (<?php echo esc_html(ucfirst($settings['handoff_channel'])); ?>)</span>
                <?php else: ?>
                    <span style="color: #94a3b8;"><?php esc_html_e('Disabled', 'wp-ai-chatbot'); ?></span>
                <?php endif; ?>
            </p>
            <p style="margin: 6px 0; font-size: 13px;">
                <strong><?php esc_html_e('Total Leads Logged:', 'wp-ai-chatbot'); ?></strong>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wp-agent-sidekick-leads')); ?>" style="font-weight: 600;">
                    <?php printf(esc_html__('%d leads captured', 'wp-ai-chatbot'), count($leads)); ?>
                </a>
            </p>

            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #f1f5f9; display: flex; flex-wrap: wrap; gap: 8px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=wp-agent-sidekick')); ?>" class="button button-primary" style="font-size: 12px;">
                    ⚙️ <?php esc_html_e('Configure Sidekick', 'wp-ai-chatbot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wp-agent-sidekick-leads')); ?>" class="button" style="font-size: 12px;">
                    📋 <?php esc_html_e('View Leads', 'wp-ai-chatbot'); ?>
                </a>
                <a href="<?php echo esc_url(home_url('/')); ?>" target="_blank" class="button" style="font-size: 12px;">
                    💬 <?php esc_html_e('Test on Site', 'wp-ai-chatbot'); ?>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Render standalone Leads Log page under Agent Sidekick menu
     */
    public function render_leads_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $leads = get_option('wp_ai_chatbot_leads', []);
        ?>
        <div class="wrap wp-ai-chat-settings-wrap">
            <h1 style="display: flex; align-items: center; gap: 8px;">
                <span class="dashicons dashicons-superhero-alt" style="font-size: 30px; width: 30px; height: 30px;"></span>
                <?php esc_html_e('Agent Sidekick — Captured Leads', 'wp-ai-chatbot'); ?>
                <span style="font-size: 13px; background: #e2e8f0; color: #475569; padding: 3px 8px; border-radius: 12px; vertical-align: middle; font-weight: normal; margin-left: 6px;">v<?php echo esc_html(WP_AI_CHATBOT_VERSION); ?></span>
            </h1>
            <p class="description"><?php esc_html_e('All visitor leads captured automatically by your Agent Sidekick.', 'wp-ai-chatbot'); ?></p>

            <div class="card" style="max-width: 1000px; margin-top: 20px; padding: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h2 style="margin: 0;"><?php esc_html_e('Captured Visitor Leads', 'wp-ai-chatbot'); ?> (<?php echo count($leads); ?>)</h2>
                    <?php if (!empty($leads)): ?>
                        <button type="button" id="btn-clear-leads-standalone" class="button button-link-delete"><?php esc_html_e('Clear All Leads', 'wp-ai-chatbot'); ?></button>
                    <?php endif; ?>
                </div>

                <?php if (empty($leads)): ?>
                    <p style="color: #64748b; font-style: italic;"><?php esc_html_e('No leads captured yet. When visitors ask for pricing, quotes, or consultations, your Agent Sidekick will automatically collect their details and log them here.', 'wp-ai-chatbot'); ?></p>
                <?php else: ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Date / Time', 'wp-ai-chatbot'); ?></th>
                                <th><?php esc_html_e('Name', 'wp-ai-chatbot'); ?></th>
                                <th><?php esc_html_e('Contact', 'wp-ai-chatbot'); ?></th>
                                <th><?php esc_html_e('Project Notes / Requirements', 'wp-ai-chatbot'); ?></th>
                                <th><?php esc_html_e('Captured From Page', 'wp-ai-chatbot'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_reverse($leads) as $lead): ?>
                                <tr>
                                    <td><?php echo esc_html(mysql2date('M j, Y g:i a', $lead['date'] ?? '')); ?></td>
                                    <td><strong><?php echo esc_html($lead['name'] ?: 'Anonymous'); ?></strong></td>
                                    <td>
                                        <?php if (!empty($lead['email'])): ?>
                                            <a href="mailto:<?php echo esc_attr($lead['email']); ?>"><?php echo esc_html($lead['email']); ?></a><br/>
                                        <?php endif; ?>
                                        <?php if (!empty($lead['phone'])): ?>
                                            <span style="color: #64748b; font-size: 12px;"><?php echo esc_html($lead['phone']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo esc_html($lead['notes'] ?: 'No notes provided'); ?></td>
                                    <td>
                                        <?php if (!empty($lead['page_title'])): ?>
                                            <a href="<?php echo esc_url($lead['page_url']); ?>" target="_blank" rel="noopener">
                                                <?php echo esc_html($lead['page_title']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="color: #94a3b8;">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var clearLeadsBtn = document.getElementById('btn-clear-leads-standalone');
            if (clearLeadsBtn) {
                clearLeadsBtn.addEventListener('click', function() {
                    if (confirm('Are you sure you want to clear all captured leads?')) {
                        fetch('<?php echo esc_url(rest_url('wp-ai-chatbot/v1/clear-leads')); ?>', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>'
                            }
                        })
                        .then(function() {
                            window.location.reload();
                        });
                    }
                });
            }
        });
        </script>
        <?php
    }
}
