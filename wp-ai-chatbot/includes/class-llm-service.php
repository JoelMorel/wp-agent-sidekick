<?php
/**
 * LLM Service Handler
 * Handles communication with AI providers (Gemini, OpenAI, Groq, n8n webhook),
 * dynamic site context/knowledge, lead capture, and WooCommerce store integration.
 *
 * @package WP_AI_Chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Chatbot_LLM_Service {

    /**
     * Settings array
     *
     * @var array
     */
    private $settings;

    public function __construct($settings = []) {
        $this->settings = wp_parse_args($settings, [
            'provider'                => 'gemini',
            'gemini_api_key'          => '',
            'gemini_model'            => 'auto',
            'openai_api_key'          => '',
            'openai_model'            => 'gpt-4o-mini',
            'groq_api_key'            => '',
            'groq_model'              => 'llama-3.3-70b-versatile',
            'n8n_webhook_url'         => '',
            'system_prompt'           => 'You are a helpful and polite website customer support assistant.',
            'brand_voice'             => 'friendly',
            'knowledge_base'          => '',
            'auto_learn_content'      => 1,
            'enable_lead_capture'     => 1,
            'lead_notification_email' => get_option('admin_email'),
            'enable_ecommerce_module' => class_exists('WooCommerce') ? 1 : 0,
            'enable_wc_order_lookup'  => 1,
            'enable_wc_order_stepper' => 1,
            'enable_wc_product_search'=> 1,
            'enable_wc_rich_cards'    => 1,
            'enable_wc_catalog_index' => 1,
            'enable_promo_capture'    => 1,
            'promo_headline'          => 'Unlock 10% Off Your First Order',
            'promo_code'              => '',
            'enable_human_handoff'    => 1,
            'handoff_channel'         => 'calendly',
            'handoff_target'          => '',
            'handoff_button_label'    => 'Connect with a Team Member',
            'slack_discord_webhook'   => '',
            'restrict_to_site_topic'  => 1,
        ]);

        // Decrypt API keys at rest transparently
        if (class_exists('WP_AI_Chatbot_Security')) {
            $this->settings['gemini_api_key'] = WP_AI_Chatbot_Security::decrypt_secret($this->settings['gemini_api_key']);
            $this->settings['openai_api_key'] = WP_AI_Chatbot_Security::decrypt_secret($this->settings['openai_api_key']);
            $this->settings['groq_api_key']   = WP_AI_Chatbot_Security::decrypt_secret($this->settings['groq_api_key']);
        }

        // If the master E-Commerce module is toggled off (e.g. agency site), disable all WooCommerce features
        if (empty($this->settings['enable_ecommerce_module'])) {
            $this->settings['enable_wc_product_search'] = 0;
            $this->settings['enable_wc_rich_cards']     = 0;
            $this->settings['enable_wc_catalog_index']  = 0;
            $this->settings['enable_wc_order_lookup']   = 0;
            $this->settings['enable_wc_order_stepper']  = 0;
            $this->settings['enable_promo_capture']     = 0;
        }
    }

    /**
     * Build the enhanced system instructions combining persona, page context, business knowledge, and store details
     *
     * @param string $message Current user message
     * @param array $page_context Page title and URL
     * @param array $history Prior conversation turns (used for secure order ownership verification)
     * @return string
     */
    public function build_full_system_prompt($message = '', $page_context = [], $history = []) {
        $prompt = trim($this->settings['system_prompt']);
        $site_name = get_bloginfo('name');
        $site_desc = get_bloginfo('description');
        $store_time = function_exists('wp_date') ? wp_date('l, F j, Y g:i A T') : date('l, F j, Y g:i A');
        $prompt .= "\n\nYou are representing the website: " . $site_name . " (" . home_url() . ").";
        if (!empty($site_desc)) {
            $prompt .= "\nSite Tagline: " . $site_desc;
        }
        $prompt .= "\nCurrent Store Local Date & Time: " . $store_time;

        // Brand Voice & Anti-Robot Conversational Rules
        $voice_map = [
            'friendly'     => 'Warm, natural, and conversational — like a helpful team member chatting with a customer.',
            'concierge'    => 'Polished, attentive, and refined — like a high-end boutique concierge.',
            'casual'       => 'Relaxed, upbeat, and modern — like a friendly streetwear or DTC brand associate.',
            'professional' => 'Clear, direct, and consultative — like a knowledgeable agency specialist.',
        ];
        $voice_key = $this->settings['brand_voice'] ?? 'friendly';
        $voice_desc = $voice_map[$voice_key] ?? $voice_map['friendly'];

        $topic_rule = !empty($this->settings['restrict_to_site_topic'])
            ? "5. Scope Guardrail: ONLY answer questions related to {$site_name}, its products, services, policies, or orders. If a visitor asks unrelated general-purpose AI requests (such as writing code, homework, essays, trivia, or creative writing), politely decline in one sentence and redirect them to how you can help with {$site_name}.\n"
            : '';

        $prompt .= "\n\n--- CONVERSATION & VOICE RULES ---\n"
            . "Brand Voice: {$voice_desc}\n"
            . "1. Always answer the visitor's exact question directly and honestly first.\n"
            . "2. If a specific detail (such as business hours, physical address, or a policy) is NOT present in the website info provided, state that clearly and briefly first (e.g., \"We don't have specific business hours listed, though our online store is open 24/7\") before offering the best alternative like email or phone.\n"
            . "3. Always read the prior conversation history carefully so follow-ups (like \"that's not what I asked\", \"tell me more\", or \"how much?\") stay on topic.\n"
            . "4. Sound genuinely human: do NOT start every reply with \"Hello!\", \"Great question!\", or \"I sincerely apologize!\" mid-conversation. Match the visitor's length and energy (short question -> 1-2 crisp sentences). Ask at most ONE natural follow-up question when helpful.\n"
            . $topic_rule
            . "----------------------------------";

        // Active WooCommerce Cart Context (privacy-first: current session cart only, no PII)
        $cart_context = $this->get_live_wc_cart_context();
        if (!empty($cart_context)) {
            $prompt .= "\n\n--- VISITOR'S ACTIVE SHOPPING CART ---\n";
            $prompt .= $cart_context;
            $prompt .= "\nUse this context naturally if the shopper asks about their cart, pairing items, or shipping.\n";
            $prompt .= "--------------------------------------";
        }

        // 0. Automatic Site Overview (Categories / Key Pages — zero-config orientation)
        $site_overview = $this->get_site_overview_context();
        if (!empty($site_overview)) {
            $prompt .= "\n\n--- SITE OVERVIEW ---\n";
            $prompt .= $site_overview;
            $prompt .= "\n---------------------";
        }

        // 1. Current Page Context (Title, URL + Actual Page/Product Body)
        if (!empty($page_context['page_title']) || !empty($page_context['page_url'])) {
            $prompt .= "\n\n--- CURRENT PAGE THE VISITOR IS VIEWING ---\n";
            if (!empty($page_context['page_title'])) {
                $prompt .= "Page Title: " . sanitize_text_field($page_context['page_title']) . "\n";
            }
            if (!empty($page_context['page_url'])) {
                $prompt .= "Page URL: " . esc_url($page_context['page_url']) . "\n";
                $current_page_body = $this->get_current_page_content($page_context['page_url']);
                if (!empty($current_page_body)) {
                    $prompt .= "Page Content Excerpt:\n" . $current_page_body . "\n";
                }
            }
            $prompt .= "Use this context if the visitor asks about 'this service', 'this product', 'pricing on this page', or mentions where they are currently looking.\n";
            $prompt .= "-------------------------------------------";
        }

        // 2. Static Business Knowledge Base & FAQs
        if (!empty($this->settings['knowledge_base'])) {
            $prompt .= "\n\n--- OFFICIAL WEBSITE KNOWLEDGE & FAQs ---\n";
            $prompt .= trim($this->settings['knowledge_base']);
            $prompt .= "\n----------------------------------------";
        }

        // 3. Dynamic Site Content / Product Search (Native Mini-RAG)
        if (!empty($this->settings['auto_learn_content']) && !empty($message)) {
            $site_context = $this->retrieve_site_context($message);
            if (!empty($site_context)) {
                $prompt .= "\n\n--- RELEVANT CONTENT FOUND ON THIS WEBSITE ---\n";
                $prompt .= $site_context;
                $prompt .= "\nUse this information when answering user questions. If relevant, provide the link so the visitor can view or purchase.";
                $prompt .= "\n---------------------------------------------";
            }
        }

        // 3b. Compact WooCommerce Full-Catalog Index (cached up to 150 products for accurate comparisons & price filtering)
        if (!empty($this->settings['enable_wc_catalog_index']) && function_exists('wc_get_products')) {
            $catalog_index = $this->get_compact_wc_catalog_index();
            if (!empty($catalog_index)) {
                $prompt .= "\n\n--- STORE PRODUCT CATALOG INDEX ---\n";
                $prompt .= $catalog_index;
                $prompt .= "\nUse this catalog to accurately answer questions about prices, comparisons, budget recommendations, categories, and availability.\n";
                $prompt .= "-----------------------------------";
            }
        }

        // 3c. Matching WooCommerce Products (synced with interactive rich cards rendered below reply)
        if (!empty($this->settings['enable_wc_product_search']) && !empty($message)) {
            $matched_products = $this->get_matching_products($message, 3);
            if (!empty($matched_products)) {
                $prompt .= "\n\n--- MATCHING STORE PRODUCTS (SHOWN AS INTERACTIVE CARDS BELOW YOUR REPLY) ---\n";
                foreach ($matched_products as $mp) {
                    $prompt .= sprintf(
                        "• %s — %s (%s) | URL: %s\n",
                        $mp['name'],
                        $mp['price'],
                        $mp['stock_badge'],
                        $mp['permalink']
                    );
                }
                $prompt .= "Reference these exact products naturally in your answer and let the shopper know they can view or add them to their cart directly from the interactive cards below.\n";
                $prompt .= "-----------------------------------------------------------------------------";
            }
        }

        // 4. WooCommerce Order Status Lookup & Tracking (E-Commerce — ownership verified)
        if (!empty($this->settings['enable_wc_order_lookup']) && function_exists('wc_get_order') && !empty($message)) {
            $order_context = $this->check_wc_order($message, $history);
            if (!empty($order_context)) {
                $prompt .= "\n\n--- WOOCOMMERCE ORDER LOOKUP RESULT ---\n";
                $prompt .= $order_context . "\n";
                $prompt .= "--------------------------------------";
            }
        }

        // 5. DigitalGenius-Style Returns & E-Commerce Care
        if (!empty($this->settings['enable_wc_order_lookup'])) {
            $prompt .= "\n\n--- RETURNS & EXCHANGES POLICY INSTRUCTIONS ---\n";
            $prompt .= "If the customer asks how to return an item, request a refund, exchange a size, or report a damaged shipment:\n";
            $prompt .= "1. Warmly empathize with their situation.\n";
            $prompt .= "2. Ask for their Order Number and specific item/issue if not provided.\n";
            $prompt .= "3. If they require immediate human escalation, end with [HUMAN_HANDOFF].\n";
            $prompt .= "-----------------------------------------------";
        }

        // 5b. In-Chat Promo & Newsletter Capture Guidelines
        if (!empty($this->settings['enable_promo_capture'])) {
            $offer_headline = !empty($this->settings['promo_headline']) ? trim($this->settings['promo_headline']) : 'Join our newsletter for exclusive offers';
            $has_code = !empty($this->settings['promo_code']);
            $prompt .= "\n\n--- IN-CHAT PROMO & NEWSLETTER SIGNUP INSTRUCTIONS ---\n";
            if ($has_code) {
                $prompt .= "If the visitor asks for a promo code, coupon, discount, deal, or newsletter signup:\n";
                $prompt .= "1. Warmly let them know they can claim the offer (\"{$offer_headline}\") by entering their email in the quick signup card right below.\n";
                $prompt .= "2. NEVER type out the actual coupon code yourself — the card below will unlock it instantly once they submit their email.\n";
            } else {
                $prompt .= "If the visitor asks for a promo code, discount, or newsletter signup:\n";
                $prompt .= "1. Warmly let them know they can join the email list right below in the signup card for upcoming offers and drops (\"{$offer_headline}\").\n";
            }
            $prompt .= "3. Append this exact tag at the very end of your response on its own line (it will be hidden and replaced by the interactive signup card):\n";
            $prompt .= "[PROMO_SIGNUP]\n";
            $prompt .= "------------------------------------------------------";
        }

        // 5. Agency Lead Capture Guidelines
        if (!empty($this->settings['enable_lead_capture'])) {
            $prompt .= "\n\n--- LEAD CAPTURE & INQUIRY INSTRUCTIONS ---\n";
            $prompt .= "If the user expresses interest in booking a consultation, hiring your agency/team, requesting a price quote, asking for custom project work, or asking someone to get in touch with them:\n";
            $prompt .= "1. Warmly offer to connect them with a team specialist or prepare a custom quote.\n";
            $prompt .= "2. Ask for their Name and Email address (and phone number or project details if relevant).\n";
            $prompt .= "3. When the visitor provides their contact details, confirm politely that your team will reach out.\n";
            $prompt .= "4. IMPORTANT: Once you have captured their contact details, append this exact tag at the very end of your response on its own line (it will be saved and hidden automatically from the visitor):\n";
            $prompt .= "[LEAD_CAPTURE: name=\"...\", email=\"...\", phone=\"...\", notes=\"...\"]\n";
            $prompt .= "-------------------------------------------";
        }

        // 6. Human Support Handoff Guidelines
        if (!empty($this->settings['enable_human_handoff'])) {
            $prompt .= "\n\n--- HUMAN SUPPORT HANDOFF INSTRUCTIONS ---\n";
            $prompt .= "If the user explicitly asks to speak to a human, real person, agent, representative, manager, or if they have an issue/question you cannot resolve with available website information:\n";
            $prompt .= "1. Warmly and politely assure them that you will connect them with a human team member.\n";
            $prompt .= "2. At the very end of your response, on a new line, include this exact tag:\n";
            $prompt .= "[HUMAN_HANDOFF]\n";
            $prompt .= "------------------------------------------";
        }

        return $prompt;
    }

    /**
     * Extract clean, punctuation-free search keywords from a visitor message
     *
     * @param string $text
     * @return array
     */
    private function extract_search_keywords($text) {
        $clean = strtolower((string) $text);
        $clean = preg_replace('/[^\p{L}\p{N}\s-]/u', ' ', $clean);
        $words = preg_split('/\s+/', trim($clean));

        $stopwords = [
            'hello', 'hi', 'hey', 'please', 'thanks', 'thank', 'can', 'could', 'would', 'should', 'will',
            'do', 'does', 'did', 'dont', 'didnt', 'doesnt', 'cant', 'wont', 'isnt', 'arent', 'wasnt', 'werent',
            'have', 'has', 'had', 'be', 'is', 'are', 'was', 'were', 'am', 'not', 'no', 'yes', 'ok', 'okay',
            'you', 'your', 'yours', 'me', 'my', 'mine', 'we', 'our', 'us', 'they', 'their', 'them', 'it', 'its',
            'the', 'a', 'an', 'and', 'or', 'but', 'if', 'of', 'in', 'on', 'at', 'to', 'for', 'from', 'with', 'by', 'into', 'about',
            'what', 'whats', 'which', 'who', 'where', 'when', 'why', 'how', 'this', 'that', 'thats', 'these', 'those', 'there', 'here',
            'any', 'some', 'all', 'more', 'most', 'very', 'really', 'just', 'like', 'good', 'best', 'nice', 'cool',
            'i', 'want', 'need', 'looking', 'find', 'search', 'know', 'tell', 'show', 'give', 'get', 'see', 'help',
            'ask', 'asked', 'asking', 'question', 'questions', 'answer', 'wrong', 'wait', 'sorry', 'nevermind',
            'hours', 'hour', 'business', 'open', 'close', 'closed', 'email', 'phone', 'call', 'contact', 'support',
            'shipping', 'return', 'returns', 'refund', 'exchange', 'policy', 'policies', 'order', 'orders', 'track', 'tracking', 'status',
            'human', 'agent', 'person', 'manager', 'representative', 'speak', 'talk', 'team',
            'recommend', 'suggest', 'buy', 'purchase', 'sell', 'selling', 'offer', 'offering', 'offers',
            'product', 'products', 'item', 'items', 'stuff', 'things', 'store', 'shop', 'site', 'website', 'page',
        ];

        $keywords = [];
        foreach ($words as $w) {
            $w = trim($w, '-');
            if (mb_strlen($w) >= 2 && !in_array($w, $stopwords, true)) {
                $keywords[] = $w;
            }
        }

        return array_values(array_unique($keywords));
    }

    /**
     * Build a lightweight automatic site overview (product categories + top pages)
     *
     * @return string
     */
    private function get_site_overview_context() {
        $lines = [];

        if (taxonomy_exists('product_cat')) {
            $cats = get_terms([
                'taxonomy'   => 'product_cat',
                'hide_empty' => true,
                'number'     => 12,
                'orderby'    => 'count',
                'order'      => 'DESC',
            ]);
            if (!is_wp_error($cats) && !empty($cats)) {
                $cat_names = [];
                foreach ($cats as $cat) {
                    if ($cat->slug !== 'uncategorized') {
                        $cat_names[] = $cat->name;
                    }
                }
                if (!empty($cat_names)) {
                    $lines[] = 'Store Product Categories: ' . implode(', ', $cat_names);
                }
            }
        }

        $pages = get_posts([
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);
        if (!empty($pages)) {
            $page_list = [];
            foreach ($pages as $pg) {
                $page_list[] = $pg->post_title . ' (' . get_permalink($pg->ID) . ')';
            }
            $lines[] = 'Main Site Pages: ' . implode(', ', $page_list);
        }

        return implode("\n", $lines);
    }

    /**
     * Format a WooCommerce product's price cleanly without duplicated screen-reader text
     *
     * @param WC_Product $product
     * @return string
     */
    private function format_product_price($product) {
        if (!$product) {
            return '';
        }
        $html = $product->get_price_html();
        if (empty($html)) {
            return '';
        }
        // Remove WooCommerce's hidden accessibility spans (e.g. "Price range: $33.00 through $35.00")
        $html = preg_replace('/<span[^>]*class=["\'][^"\']*screen-reader-text[^"\']*["\'][^>]*>.*?<\/span>/is', '', $html);
        $clean = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/\s+/', ' ', $clean));
    }

    /**
     * Build and cache a compact 1-line-per-product WooCommerce catalog index (up to 150 products)
     *
     * @param bool $force_refresh
     * @return string
     */
    public function get_compact_wc_catalog_index($force_refresh = false) {
        if (!function_exists('wc_get_products')) {
            return '';
        }

        $cache_key = 'wp_ai_wc_catalog_index';
        if (!$force_refresh) {
            $cached = get_transient($cache_key);
            if (is_string($cached) && !empty($cached)) {
                return $cached;
            }
        }

        $products = wc_get_products([
            'status'     => 'publish',
            'limit'      => 150,
            'orderby'    => 'menu_order title',
            'order'      => 'ASC',
            'visibility' => 'catalog',
        ]);

        if (empty($products)) {
            return '';
        }

        $lines = [];
        foreach ($products as $p) {
            $name = wp_strip_all_tags($p->get_name());
            $price = $this->format_product_price($p);
            $stock = $p->is_in_stock() ? 'In Stock' : 'Out of Stock';

            $cat_terms = get_the_terms($p->get_id(), 'product_cat');
            $cats = [];
            if (!empty($cat_terms) && !is_wp_error($cat_terms)) {
                foreach ($cat_terms as $t) {
                    if ($t->slug !== 'uncategorized') {
                        $cats[] = $t->name;
                    }
                }
            }
            $cat_str = !empty($cats) ? implode('/', array_slice($cats, 0, 2)) : 'General';

            $raw_desc = $p->get_short_description() ?: $p->get_description();
            $short_desc = wp_trim_words(preg_replace('/\s+/', ' ', wp_strip_all_tags($raw_desc)), 14, '...');

            $line = sprintf('• %s | %s | %s | %s', $name, $price ?: 'N/A', $cat_str, $stock);
            if (!empty($short_desc)) {
                $line .= ' | ' . $short_desc;
            }
            $lines[] = $line;
        }

        $index = implode("\n", $lines);
        set_transient($cache_key, $index, 12 * HOUR_IN_SECONDS);
        return $index;
    }

    /**
     * 1-Click Auto-Scan: Crawl key published WordPress pages & store categories and summarize
     * into a structured Business Info & FAQs brief using the user's configured BYOK AI provider.
     *
     * @return array ['brief' => string, 'pages_scanned' => int]
     * @throws Exception
     */
    public function generate_site_knowledge_brief() {
        $site_name = get_bloginfo('name');
        $site_desc = get_bloginfo('description');
        $home_url  = home_url();

        $all_pages = get_posts([
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 25,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        // Prioritize high-value pages (Home, About, Services, Pricing, FAQ, Shipping, Returns, Contact)
        $priority_pattern = '/\b(home|about|service|pricing|price|plan|faq|help|support|shipping|return|refund|exchange|policy|contact|shop|store)\b/i';
        $front_page_id = (int) get_option('page_on_front');

        usort($all_pages, function ($a, $b) use ($priority_pattern, $front_page_id) {
            $score_a = ($a->ID === $front_page_id ? 3 : 0) + (preg_match($priority_pattern, $a->post_title . ' ' . $a->post_name) ? 2 : 0);
            $score_b = ($b->ID === $front_page_id ? 3 : 0) + (preg_match($priority_pattern, $b->post_title . ' ' . $b->post_name) ? 2 : 0);
            return $score_b <=> $score_a;
        });

        $selected_pages = array_slice($all_pages, 0, 10);
        $corpus_parts = [];
        $corpus_parts[] = "Website Name: {$site_name}\nWebsite URL: {$home_url}" . ($site_desc ? "\nTagline: {$site_desc}" : '');

        $overview = $this->get_site_overview_context();
        if (!empty($overview)) {
            $corpus_parts[] = $overview;
        }

        $pages_scanned = 0;
        foreach ($selected_pages as $pg) {
            $text = wp_strip_all_tags(strip_shortcodes($pg->post_content));
            $text = preg_replace('/\s+/', ' ', trim($text));
            if (empty($text)) {
                continue;
            }
            $excerpt = wp_trim_words($text, 300, '...');
            $corpus_parts[] = "=== PAGE: {$pg->post_title} ({$pg->post_name}) ===\n{$excerpt}";
            $pages_scanned++;
        }

        // Include a small sample of top products if WooCommerce is active
        if (function_exists('wc_get_products')) {
            $sample_products = wc_get_products([
                'status'     => 'publish',
                'limit'      => 15,
                'orderby'    => 'popularity',
                'order'      => 'DESC',
                'visibility' => 'catalog',
            ]);
            if (!empty($sample_products)) {
                $prod_lines = [];
                foreach ($sample_products as $sp) {
                    $prod_lines[] = '- ' . $sp->get_name() . ' (' . html_entity_decode(wp_strip_all_tags($sp->get_price_html())) . ')';
                }
                $corpus_parts[] = "=== TOP STORE PRODUCTS ===\n" . implode("\n", $prod_lines);
            }
        }

        $corpus = implode("\n\n", $corpus_parts);

        $scan_prompt = "You are creating a concise, factual Business Knowledge Base & FAQ sheet for a WordPress AI customer support chatbot.\n"
            . "Read the scraped website content below and distill ONLY verified facts (never invent prices, hours, emails, or policies that aren't present).\n"
            . "Output plain text (no markdown code fences) organized with these clear headings (omit any section with no info):\n"
            . "Business Overview:\n"
            . "Services / Products Offered:\n"
            . "Pricing & Packages:\n"
            . "Shipping, Returns & Policies:\n"
            . "Contact & Business Hours:\n"
            . "Key FAQs:\n\n"
            . "Keep the entire brief concise (under 350 words) and easy for a site owner to review and edit.\n\n"
            . "--- WEBSITE CONTENT ---\n"
            . $corpus;

        // Temporarily override system prompt for a clean extraction call
        $original_settings = $this->settings;
        $this->settings['system_prompt'] = 'You are an expert technical writer extracting structured business knowledge from website pages.';
        $this->settings['auto_learn_content'] = 0;
        $this->settings['knowledge_base'] = '';
        $this->settings['enable_wc_catalog_index'] = 0;
        $this->settings['enable_wc_product_search'] = 0;
        $this->settings['enable_wc_order_lookup'] = 0;
        $this->settings['enable_lead_capture'] = 0;
        $this->settings['enable_human_handoff'] = 0;

        try {
            $provider = $this->settings['provider'];
            switch ($provider) {
                case 'openai':
                    $brief = $this->call_openai($scan_prompt, [], []);
                    break;
                case 'groq':
                    $brief = $this->call_groq($scan_prompt, [], []);
                    break;
                case 'n8n':
                    $brief = $this->call_n8n($scan_prompt, [], []);
                    break;
                case 'gemini':
                default:
                    $brief = $this->call_gemini($scan_prompt, [], []);
                    break;
            }
        } finally {
            $this->settings = $original_settings;
        }

        return [
            'brief'         => trim($brief),
            'pages_scanned' => $pages_scanned,
        ];
    }

    /**
     * Read current visitor's active WooCommerce cart (only if a WC session cookie already exists)
     *
     * @return string
     */
    private function get_live_wc_cart_context() {
        if (empty($this->settings['enable_ecommerce_module']) || !class_exists('WooCommerce') || !function_exists('WC')) {
            return '';
        }

        // Only load WC cart in REST context if the visitor already has a WooCommerce session cookie
        $has_wc_cookie = false;
        if (!empty($_COOKIE) && is_array($_COOKIE)) {
            foreach (array_keys($_COOKIE) as $cookie_name) {
                if (strpos($cookie_name, 'wp_woocommerce_session_') === 0 || $cookie_name === 'woocommerce_items_in_cart') {
                    $has_wc_cookie = true;
                    break;
                }
            }
        }

        if (!$has_wc_cookie) {
            return '';
        }

        try {
            if (null === WC()->session) {
                $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
                WC()->session = new $session_class();
                WC()->session->init();
            }
            if (null === WC()->customer) {
                WC()->customer = new WC_Customer(get_current_user_id(), true);
            }
            if (null === WC()->cart) {
                WC()->cart = new WC_Cart();
                WC()->cart->get_cart();
            }

            if (WC()->cart->is_empty()) {
                return '';
            }

            $items = [];
            foreach (WC()->cart->get_cart() as $cart_item) {
                $prod = $cart_item['data'] ?? null;
                if (!$prod) {
                    continue;
                }
                $qty = intval($cart_item['quantity'] ?? 1);
                $items[] = $qty . 'x ' . wp_strip_all_tags($prod->get_name());
            }

            if (empty($items)) {
                return '';
            }

            $subtotal = html_entity_decode(wp_strip_all_tags(WC()->cart->get_cart_subtotal()), ENT_QUOTES, 'UTF-8');
            return 'Items in cart: ' . implode(', ', array_slice($items, 0, 6)) . ' | Cart Subtotal: ' . trim($subtotal);
        } catch (Exception $e) {
            return '';
        }
    }

    /**
     * Fetch cleaned content of the exact page or product the visitor is currently viewing
     *
     * @param string $page_url
     * @return string
     */
    private function get_current_page_content($page_url) {
        if (empty($page_url) || !function_exists('url_to_postid')) {
            return '';
        }

        $post_id = url_to_postid($page_url);
        if (empty($post_id)) {
            return '';
        }

        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return '';
        }

        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post_id);
            if ($product) {
                $price = $this->format_product_price($product);
                $stock = $product->is_in_stock() ? 'In Stock' : 'Out of Stock';
                $desc  = wp_trim_words(wp_strip_all_tags($product->get_short_description() ?: $product->get_description()), 160, '...');

                $lines = [];
                $lines[] = "Currently Viewing Product: {$product->get_name()} | Price: {$price} | Status: {$stock}";

                // Include in-stock variation options (e.g. Sizes, Colors) for variable products
                if ($product->is_type('variable')) {
                    $available = $product->get_available_variations();
                    $in_stock_attrs = [];
                    foreach ($available as $var) {
                        if (empty($var['is_in_stock'])) {
                            continue;
                        }
                        if (!empty($var['attributes']) && is_array($var['attributes'])) {
                            foreach ($var['attributes'] as $attr_key => $attr_val) {
                                if ($attr_val === '') continue;
                                $label = wc_attribute_label(str_replace('attribute_', '', $attr_key), $product);
                                $in_stock_attrs[$label][$attr_val] = true;
                            }
                        }
                    }
                    if (!empty($in_stock_attrs)) {
                        $attr_parts = [];
                        foreach ($in_stock_attrs as $label => $vals) {
                            $attr_parts[] = $label . ': ' . implode(', ', array_keys($vals));
                        }
                        $lines[] = 'In-Stock Options: ' . implode(' | ', $attr_parts);
                    }
                }

                // Include star rating and up to 2 short approved customer reviews
                $rating_count = intval($product->get_rating_count());
                if ($rating_count > 0) {
                    $avg = number_format(floatval($product->get_average_rating()), 1);
                    $lines[] = "Customer Rating: {$avg}/5 ({$rating_count} reviews)";
                    $reviews = get_comments([
                        'post_id' => $post_id,
                        'status'  => 'approve',
                        'type'    => 'review',
                        'number'  => 2,
                    ]);
                    if (!empty($reviews)) {
                        foreach ($reviews as $rev) {
                            $snippet = wp_trim_words(wp_strip_all_tags($rev->comment_content), 24, '...');
                            if (!empty($snippet)) {
                                $lines[] = 'Review highlight: "' . $snippet . '"';
                            }
                        }
                    }
                }

                if (!empty($desc)) {
                    $lines[] = "Description: {$desc}";
                }

                return implode("\n", $lines);
            }
        }

        $body = wp_strip_all_tags(strip_shortcodes($post->post_content));
        $body = preg_replace('/\s+/', ' ', trim($body));
        return wp_trim_words($body, 220, '...');
    }

    /**
     * Search published WordPress posts/pages/products matching the user query
     *
     * @param string $query
     * @return string
     */
    private function retrieve_site_context($query) {
        $keywords = $this->extract_search_keywords($query);
        if (empty($keywords)) {
            return '';
        }

        $post_types = ['page', 'post'];
        if (post_type_exists('product')) {
            $post_types[] = 'product';
        }

        // Pass 1: Search combined keywords
        $search_term = implode(' ', array_slice($keywords, 0, 4));
        $search_query = new WP_Query([
            's'                   => $search_term,
            'post_type'           => $post_types,
            'post_status'         => 'publish',
            'posts_per_page'      => 4,
            'no_found_rows'       => true,
            'ignore_sticky_posts' => true,
        ]);

        // Pass 2: If combined phrase had no hits, try individual keywords (longest/most specific first)
        if (!$search_query->have_posts() && count($keywords) > 1) {
            $sorted_kw = $keywords;
            usort($sorted_kw, function ($a, $b) {
                return mb_strlen($b) - mb_strlen($a);
            });
            foreach (array_slice($sorted_kw, 0, 3) as $kw) {
                $search_query = new WP_Query([
                    's'                   => $kw,
                    'post_type'           => $post_types,
                    'post_status'         => 'publish',
                    'posts_per_page'      => 4,
                    'no_found_rows'       => true,
                    'ignore_sticky_posts' => true,
                ]);
                if ($search_query->have_posts()) {
                    break;
                }
            }
        }

        if (!$search_query->have_posts()) {
            return '';
        }

        $results = [];
        while ($search_query->have_posts()) {
            $search_query->the_post();
            $title = get_the_title();
            $permalink = get_permalink();
            $post_type = get_post_type();

            $raw_content = get_the_excerpt();
            if (empty($raw_content)) {
                $raw_content = wp_strip_all_tags(get_the_content());
            }
            $clean_excerpt = wp_trim_words($raw_content, 60, '...');

            // WooCommerce Product Enhancement
            if ($post_type === 'product' && function_exists('wc_get_product')) {
                $product = wc_get_product(get_the_ID());
                if ($product) {
                    $price = wp_strip_all_tags($product->get_price_html());
                    $stock = $product->is_in_stock() ? 'In Stock' : 'Out of Stock';
                    $sku = $product->get_sku();
                    $sku_str = $sku ? " (SKU: {$sku})" : '';

                    $results[] = sprintf(
                        "• Product: %s%s\n  Price: %s | Status: %s | URL: %s\n  %s",
                        $title,
                        $sku_str,
                        $price,
                        $stock,
                        $permalink,
                        $clean_excerpt
                    );
                    continue;
                }
            }

            $results[] = sprintf(
                "• %s (URL: %s):\n  %s",
                $title,
                $permalink,
                $clean_excerpt
            );
        }
        wp_reset_postdata();

        return implode("\n\n", $results);
    }

    /**
     * Check WooCommerce order details if an order number is mentioned (with ownership verification)
     *
     * @param string $message
     * @param array  $history
     * @return string
     */
    private function check_wc_order($message, $history = []) {
        if (!function_exists('wc_get_order')) {
            return '';
        }

        if (preg_match('/\b(?:order\s*#?|#)\s*([0-9]{2,8})\b/i', $message, $matches)) {
            $order_id = intval($matches[1]);
            $order = wc_get_order($order_id);

            if ($order) {
                if (class_exists('WP_AI_Chatbot_Security') && !WP_AI_Chatbot_Security::verify_order_ownership($order, $message, $history)) {
                    return "Security verification required for Order #{$order_id}: Do NOT reveal any order details yet. Politely ask the customer to confirm the billing email address or ZIP/postal code used on the order so you can securely verify ownership and share their live tracking status.";
                }

                $status = wc_get_order_status_name($order->get_status());
                $date = $order->get_date_created() ? $order->get_date_created()->date('F j, Y') : '';
                $total = html_entity_decode(wp_strip_all_tags($order->get_formatted_order_total()));

                $items = [];
                foreach ($order->get_items() as $item) {
                    $items[] = $item->get_quantity() . 'x ' . $item->get_name();
                }
                $items_str = !empty($items) ? implode(', ', $items) : 'Ordered items';
                $shipping_method = $order->get_shipping_method() ?: 'Standard Shipping';

                // Check customer order notes for tracking details
                $tracking_info = '';
                $notes = $order->get_customer_order_notes();
                if (!empty($notes)) {
                    foreach ($notes as $n) {
                        if (stripos($n->comment_content, 'tracking') !== false || stripos($n->comment_content, 'usps') !== false || stripos($n->comment_content, 'ups') !== false || stripos($n->comment_content, 'fedex') !== false) {
                            $tracking_info = wp_strip_all_tags($n->comment_content);
                            break;
                        }
                    }
                }

                $output = "Order #{$order_id} (Ownership Verified):\n";
                $output .= "- Current Status: {$status}\n";
                if ($date) $output .= "- Date Placed: {$date}\n";
                $output .= "- Total: {$total}\n";
                $output .= "- Items: {$items_str}\n";
                $output .= "- Shipping: {$shipping_method}\n";
                if ($tracking_info) {
                    $output .= "- Tracking Details: {$tracking_info}\n";
                }
                $output .= "Politely communicate this order status to the customer. Note: A live visual shipping timeline card is automatically rendered below your response, so reassure them and mention the progress card below.";
                return $output;
            }
        }

        return '';
    }

    /**
     * Retrieve structured product data for interactive e-commerce product cards (DigitalGenius style)
     *
     * @param string $message
     * @param int $limit
     * @return array
     */
    public function get_matching_products($message, $limit = 3) {
        if (!function_exists('wc_get_products') || empty($this->settings['enable_wc_product_search']) || empty($this->settings['enable_wc_rich_cards'])) {
            return [];
        }

        $keywords = $this->extract_search_keywords($message);
        $products = [];

        // Pass 1: Combined clean keyword search
        if (!empty($keywords)) {
            $search_term = implode(' ', array_slice($keywords, 0, 3));
            $products = wc_get_products([
                'status'     => 'publish',
                'limit'      => $limit,
                's'          => $search_term,
                'visibility' => 'catalog',
            ]);
            if (!empty($products)) {
                // Keep only products whose title or categories actually match at least one search keyword
                $products = $this->filter_relevant_products($products, $keywords);
            }
        }

        // Pass 2: Individual keyword + singularized + category matching
        if (empty($products) && !empty($keywords)) {
            $sorted_kw = $keywords;
            usort($sorted_kw, function ($a, $b) {
                return mb_strlen($b) - mb_strlen($a);
            });

            foreach (array_slice($sorted_kw, 0, 4) as $kw) {
                $candidates = [$kw];
                // Basic singularization (e.g. hoodies -> hoodie, shirts -> shirt)
                if (substr($kw, -3) === 'ies' && strlen($kw) > 4) {
                    $candidates[] = substr($kw, 0, -3) . 'y';
                } elseif (substr($kw, -1) === 's' && strlen($kw) > 3) {
                    $candidates[] = substr($kw, 0, -1);
                }

                foreach ($candidates as $term) {
                    $found = wc_get_products([
                        'status'     => 'publish',
                        'limit'      => $limit,
                        's'          => $term,
                        'visibility' => 'catalog',
                    ]);
                    $found = $this->filter_relevant_products($found, [$term]);
                    if (!empty($found)) {
                        $products = $found;
                        break 2;
                    }

                    // Try matching a WooCommerce product category slug
                    $cat = get_term_by('name', $term, 'product_cat');
                    if (!$cat) {
                        $cat = get_term_by('slug', sanitize_title($term), 'product_cat');
                    }
                    if ($cat && !is_wp_error($cat)) {
                        $products = wc_get_products([
                            'status'     => 'publish',
                            'limit'      => $limit,
                            'category'   => [$cat->slug],
                            'visibility' => 'catalog',
                        ]);
                        if (!empty($products)) {
                            break 2;
                        }
                    }
                }
            }
        }

        // Pass 3: General shopping / catalog browsing intent -> return featured or popular products
        if (empty($products) && preg_match('/\b(product|products|shop|store|catalog|catalogue|sell|selling|buy|recommend|bestseller|best\s*seller|popular|featured|merch|collection|items|inventory|what\s+do\s+you\s+(have|offer|carry))\b/i', $message)) {
            $products = wc_get_products([
                'status'     => 'publish',
                'limit'      => $limit,
                'featured'   => true,
                'stock_status' => 'instock',
                'visibility' => 'catalog',
            ]);

            if (empty($products)) {
                $products = wc_get_products([
                    'status'       => 'publish',
                    'limit'        => $limit,
                    'orderby'      => 'popularity',
                    'order'        => 'DESC',
                    'stock_status' => 'instock',
                    'visibility'   => 'catalog',
                ]);
            }
        }

        if (empty($products)) {
            return [];
        }

        $items = [];
        foreach ($products as $p) {
            $image_id = $p->get_image_id();
            $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'medium') : (function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src() : '');
            $price_clean = $this->format_product_price($p);

            $items[] = [
                'id'             => $p->get_id(),
                'name'           => $p->get_name(),
                'price'          => $price_clean,
                'permalink'      => $p->get_permalink(),
                'image'          => $image_url,
                'in_stock'       => $p->is_in_stock(),
                'stock_badge'    => $p->is_in_stock() ? __('In Stock', 'wp-ai-chatbot') : __('Out of Stock', 'wp-ai-chatbot'),
                'is_purchasable' => $p->is_purchasable() && $p->is_in_stock(),
                'type'           => $p->get_type(),
                'rating'         => floatval($p->get_average_rating()),
                'rating_count'   => intval($p->get_rating_count()),
            ];
        }

        return $items;
    }

    /**
     * Filter WC product results so at least one keyword matches the product title, SKU, category, or tag
     * (prevents false positives from generic words inside washing/care descriptions)
     *
     * @param array $products
     * @param array $terms
     * @return array
     */
    private function filter_relevant_products($products, $terms) {
        if (empty($products) || empty($terms)) {
            return [];
        }

        $matched = [];
        foreach ($products as $p) {
            $haystack = strtolower($p->get_name() . ' ' . $p->get_sku());

            $cat_terms = get_the_terms($p->get_id(), 'product_cat');
            if (!empty($cat_terms) && !is_wp_error($cat_terms)) {
                foreach ($cat_terms as $ct) {
                    $haystack .= ' ' . strtolower($ct->name . ' ' . $ct->slug);
                }
            }

            $tag_terms = get_the_terms($p->get_id(), 'product_tag');
            if (!empty($tag_terms) && !is_wp_error($tag_terms)) {
                foreach ($tag_terms as $tt) {
                    $haystack .= ' ' . strtolower($tt->name . ' ' . $tt->slug);
                }
            }

            foreach ($terms as $t) {
                if (mb_strlen($t) >= 2 && strpos($haystack, strtolower($t)) !== false) {
                    $matched[] = $p;
                    break;
                }
            }
        }

        return $matched;
    }

    /**
     * Check WooCommerce order details and generate visual WISMO tracking data
     *
     * @param string $message
     * @return array|null
     */
    public function get_order_tracking_data($message, $history = []) {
        if (!function_exists('wc_get_order') || empty($this->settings['enable_wc_order_lookup']) || empty($this->settings['enable_wc_order_stepper'])) {
            return null;
        }

        // Also check recent history if the visitor just replied with their email/ZIP after mentioning an order #
        $order_id = 0;
        if (preg_match('/\b(?:order\s*#?|#)\s*([0-9]{2,8})\b/i', $message, $matches)) {
            $order_id = intval($matches[1]);
        } elseif (!empty($history) && is_array($history)) {
            foreach (array_reverse(array_slice($history, -4)) as $turn) {
                if (($turn['role'] ?? '') === 'user' && preg_match('/\b(?:order\s*#?|#)\s*([0-9]{2,8})\b/i', $turn['content'] ?? '', $h_matches)) {
                    $order_id = intval($h_matches[1]);
                    break;
                }
            }
        }

        if ($order_id > 0) {
            $order = wc_get_order($order_id);

            if ($order) {
                // Strictly verify ownership before returning any order data or WISMO card
                if (class_exists('WP_AI_Chatbot_Security') && !WP_AI_Chatbot_Security::verify_order_ownership($order, $message, $history)) {
                    return null;
                }
                $status = $order->get_status();
                $status_label = wc_get_order_status_name($status);
                $total = html_entity_decode(wp_strip_all_tags($order->get_formatted_order_total()));
                $date_created = $order->get_date_created() ? $order->get_date_created()->date_i18n(get_option('date_format', 'M j, Y')) : '';
                $item_count = $order->get_item_count();

                $items = [];
                foreach ($order->get_items() as $item) {
                    $items[] = [
                        'name' => $item->get_name(),
                        'qty'  => $item->get_quantity(),
                    ];
                }

                $carrier = '';
                $tracking_number = '';
                $tracking_url = '';
                $notes = $order->get_customer_order_notes();
                if (!empty($notes)) {
                    foreach ($notes as $n) {
                        $content = $n->comment_content;
                        if (preg_match('/(https?:\/\/[^\s]+)/i', $content, $url_matches)) {
                            $tracking_url = esc_url_raw($url_matches[1]);
                        }
                        if (stripos($content, 'fedex') !== false) $carrier = 'FedEx';
                        elseif (stripos($content, 'usps') !== false) $carrier = 'USPS';
                        elseif (stripos($content, 'ups') !== false) $carrier = 'UPS';
                        elseif (stripos($content, 'dhl') !== false) $carrier = 'DHL';

                        if (preg_match('/\b([0-9A-Z]{9,30})\b/i', $content, $track_matches)) {
                            $tracking_number = $track_matches[1];
                        }
                    }
                }

                // Normal progression: placed -> processing -> shipped (completed) -> delivered
                $steps = [
                    [
                        'key'    => 'placed',
                        'label'  => __('Order Placed', 'wp-ai-chatbot'),
                        'state'  => 'completed',
                        'date'   => $date_created,
                    ],
                    [
                        'key'    => 'processing',
                        'label'  => __('Processing', 'wp-ai-chatbot'),
                        'state'  => in_array($status, ['processing', 'completed']) ? ($status === 'processing' ? 'active' : 'completed') : (in_array($status, ['cancelled', 'refunded', 'failed']) ? 'cancelled' : 'pending'),
                        'date'   => ($status === 'processing') ? __('In Progress', 'wp-ai-chatbot') : '',
                    ],
                    [
                        'key'    => 'shipped',
                        'label'  => __('Shipped', 'wp-ai-chatbot'),
                        'state'  => ($status === 'completed') ? 'completed' : (in_array($status, ['cancelled', 'refunded', 'failed']) ? 'cancelled' : 'pending'),
                        'date'   => '',
                    ],
                    [
                        'key'    => 'delivered',
                        'label'  => __('Delivered', 'wp-ai-chatbot'),
                        'state'  => ($status === 'completed') ? 'completed' : (in_array($status, ['cancelled', 'refunded', 'failed']) ? 'cancelled' : 'pending'),
                        'date'   => '',
                    ],
                ];

                return [
                    'order_id'        => $order_id,
                    'status'          => $status,
                    'status_label'    => $status_label,
                    'total'           => $total,
                    'date_created'    => $date_created,
                    'item_count'      => $item_count,
                    'items'           => $items,
                    'shipping_method' => $order->get_shipping_method() ?: __('Standard Delivery', 'wp-ai-chatbot'),
                    'carrier'         => $carrier,
                    'tracking_number' => $tracking_number,
                    'tracking_url'    => $tracking_url,
                    'view_url'        => $order->get_view_order_url(),
                    'steps'           => $steps,
                ];
            }
        }

        return null;
    }

    /**
     * Dispatch prompt to configured provider and handle lead capture
     */
    public function generate_response($message, $history = [], $page_context = []) {
        $provider = $this->settings['provider'];

        switch ($provider) {
            case 'gemini':
                $reply = $this->call_gemini($message, $history, $page_context);
                break;
            case 'openai':
                $reply = $this->call_openai($message, $history, $page_context);
                break;
            case 'groq':
                $reply = $this->call_groq($message, $history, $page_context);
                break;
            case 'n8n':
                $reply = $this->call_n8n_webhook($message, $history, $page_context);
                break;
            default:
                throw new Exception(__('Invalid AI provider configured in settings.', 'wp-ai-chatbot'));
        }

        // Process Lead Capture tag if returned by AI
        if (!empty($this->settings['enable_lead_capture']) && preg_match('/\[LEAD_CAPTURE:\s*(.*?)\]/is', $reply, $lead_matches)) {
            $raw_params = $lead_matches[1];
            $lead = [
                'date'       => current_time('mysql'),
                'page_title' => $page_context['page_title'] ?? '',
                'page_url'   => $page_context['page_url'] ?? '',
                'name'       => '',
                'email'      => '',
                'phone'      => '',
                'notes'      => '',
            ];

            if (preg_match('/name\s*=\s*"([^"]+)"/i', $raw_params, $m)) $lead['name'] = sanitize_text_field($m[1]);
            if (preg_match('/email\s*=\s*"([^"]+)"/i', $raw_params, $m)) $lead['email'] = sanitize_email($m[1]);
            if (preg_match('/phone\s*=\s*"([^"]+)"/i', $raw_params, $m)) $lead['phone'] = sanitize_text_field($m[1]);
            if (preg_match('/notes\s*=\s*"([^"]+)"/i', $raw_params, $m)) $lead['notes'] = sanitize_textarea_field($m[1]);

            // Strip the machine tag so user never sees it
            $reply = trim(str_replace($lead_matches[0], '', $reply));

            if (!empty($lead['email']) || !empty($lead['name']) || !empty($lead['phone'])) {
                do_action('wp_ai_chatbot_lead_captured', $lead, $message, $history);
            }
        }

        // Process Human Handoff tag
        $handoff_triggered = false;
        if (!empty($this->settings['enable_human_handoff'])) {
            if (strpos($reply, '[HUMAN_HANDOFF]') !== false) {
                $handoff_triggered = true;
                $reply = trim(str_replace('[HUMAN_HANDOFF]', '', $reply));
            } elseif (preg_match('/\b(speak to a human|talk to a human|real person|human agent|support agent|customer service rep|talk to someone|speak with someone)\b/i', $message)) {
                $handoff_triggered = true;
            }

            if ($handoff_triggered) {
                do_action('wp_ai_chatbot_human_handoff_triggered', $message, $history, $page_context);
            }
        }

        // Process In-Chat Promo / Newsletter Signup tag or explicit promo intent
        $promo_signup = null;
        if (!empty($this->settings['enable_promo_capture'])) {
            $promo_triggered = false;
            if (strpos($reply, '[PROMO_SIGNUP]') !== false) {
                $promo_triggered = true;
                $reply = trim(str_replace('[PROMO_SIGNUP]', '', $reply));
            } elseif (preg_match('/\b(promo\s*code|promo|coupon|discount\s*code|discount|voucher|percent\s*off|%\s*off|newsletter|mailing\s*list|email\s*list|any\s*deals)\b/i', $message)) {
                $promo_triggered = true;
            }

            if ($promo_triggered) {
                $promo_signup = [
                    'enabled'  => true,
                    'headline' => !empty($this->settings['promo_headline']) ? trim($this->settings['promo_headline']) : __('Unlock Exclusive Offers', 'wp-ai-chatbot'),
                    'has_code' => !empty($this->settings['promo_code']),
                ];
            }
        }

        // Retrieve matching rich products and order tracking data
        $products = $this->get_matching_products($message);
        $order_tracking = $this->get_order_tracking_data($message, $history);

        return [
            'reply'             => $reply,
            'handoff_triggered' => $handoff_triggered,
            'products'          => $products,
            'order_tracking'    => $order_tracking,
            'promo_signup'      => $promo_signup,
        ];
    }

    /**
     * Call Google Gemini API with smart auto-discovery and self-healing fallback
     */
    private function call_gemini($message, $history, $page_context = []) {
        $api_key = trim($this->settings['gemini_api_key']);
        if (empty($api_key)) {
            throw new Exception(__('Google Gemini API Key is missing. Please add it in WP Admin > Settings > AI Chatbot.', 'wp-ai-chatbot'));
        }

        $preferred_model = !empty($this->settings['gemini_model']) ? trim($this->settings['gemini_model']) : 'auto';
        $preferred_model = preg_replace('#^models/#', '', $preferred_model);

        $contents = [];

        if (!empty($history) && is_array($history)) {
            foreach ($history as $item) {
                if (empty($item['content'])) continue;
                $role = (isset($item['role']) && in_array($item['role'], ['assistant', 'bot', 'model'])) ? 'model' : 'user';
                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => (string)$item['content']]]
                ];
            }
        }

        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => (string)$message]]
        ];

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature'     => 0.7,
                'maxOutputTokens' => 1200,
            ]
        ];

        $full_system_prompt = $this->build_full_system_prompt($message, $page_context, $history);
        if (!empty($full_system_prompt)) {
            $payload['system_instruction'] = [
                'parts' => [
                    ['text' => $full_system_prompt]
                ]
            ];
        }

        $model = $this->resolve_active_gemini_model($api_key, $preferred_model);

        try {
            return $this->dispatch_gemini_request($api_key, $model, $payload);
        } catch (Exception $e) {
            $error_message = $e->getMessage();

            if (
                stripos($error_message, 'no longer available') !== false ||
                stripos($error_message, 'not found') !== false ||
                stripos($error_message, 'not supported') !== false ||
                stripos($error_message, '404') !== false ||
                stripos($error_message, '429') !== false ||
                stripos($error_message, 'quota') !== false ||
                stripos($error_message, 'resource_exhausted') !== false
            ) {
                $is_rate_limit = (stripos($error_message, '429') !== false || stripos($error_message, 'quota') !== false || stripos($error_message, 'resource_exhausted') !== false);
                if (!$is_rate_limit) {
                    delete_transient('wp_ai_gemini_active_model_' . md5($api_key));
                }

                $new_model = $this->discover_best_gemini_model($api_key, !$is_rate_limit, [$model]);

                if (!empty($new_model) && $new_model !== $model) {
                    return $this->dispatch_gemini_request($api_key, $new_model, $payload);
                }
            }

            throw $e;
        }
    }

    /**
     * Dispatch HTTP POST to Gemini endpoints (v1beta supports system_instruction)
     */
    private function dispatch_gemini_request($api_key, $model, $payload) {
        $endpoints = [
            'v1beta' => "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . rawurlencode($api_key),
            'v1'     => "https://generativelanguage.googleapis.com/v1/models/{$model}:generateContent?key=" . rawurlencode($api_key),
        ];

        $first_error = '';

        foreach ($endpoints as $version => $url) {
            $payload_to_send = $payload;

            if ($version === 'v1' && isset($payload_to_send['system_instruction'])) {
                $sys_text = $payload_to_send['system_instruction']['parts'][0]['text'] ?? '';
                unset($payload_to_send['system_instruction']);

                if (!empty($sys_text) && !empty($payload_to_send['contents'])) {
                    $payload_to_send['contents'][0]['parts'][0]['text'] = "[Instructions: {$sys_text}]\n\n" . $payload_to_send['contents'][0]['parts'][0]['text'];
                }
            }

            $response = wp_safe_remote_post($url, [
                'timeout' => 30,
                'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
                'body'    => wp_json_encode($payload_to_send),
            ]);

            if (is_wp_error($response)) {
                if (empty($first_error)) {
                    $first_error = $response->get_error_message();
                }
                continue;
            }

            $status = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if ($status === 200 && !empty($data['candidates'][0]['content']['parts'][0]['text'])) {
                return trim($data['candidates'][0]['content']['parts'][0]['text']);
            }

            $msg = $data['error']['message'] ?? "HTTP status {$status}";
            if (empty($first_error)) {
                $first_error = $msg;
            }

            // Only fall back from v1beta to v1 on 404 or system_instruction incompatibility
            if ($version === 'v1beta' && ($status === 404 || stripos($msg, 'Developer instruction') !== false)) {
                continue;
            }

            throw new Exception(__('Gemini API Error: ', 'wp-ai-chatbot') . $msg);
        }

        throw new Exception(__('Gemini API Error: ', 'wp-ai-chatbot') . $first_error);
    }

    /**
     * Resolve active model with caching (expires every 7 days)
     */
    private function resolve_active_gemini_model($api_key, $preferred_model) {
        // Never allow broken alias names even if saved previously
        if ($preferred_model !== 'auto' && !empty($preferred_model) && $this->is_supported_free_tier_gemini_model($preferred_model)) {
            return $preferred_model;
        }

        $cache_key = 'wp_ai_gemini_active_model_' . md5($api_key);
        $cached = get_transient($cache_key);
        if (!empty($cached) && $this->is_supported_free_tier_gemini_model($cached)) {
            return $cached;
        }

        $discovered = $this->discover_best_gemini_model($api_key, true);
        return !empty($discovered) ? $discovered : 'gemini-2.5-flash';
    }

    /**
     * Validate that a Gemini model is a stable, free-tier text chat model from Google AI Studio
     */
    private function is_supported_free_tier_gemini_model($model_name) {
        $m = strtolower(trim($model_name));
        if (empty($m) || strpos($m, 'gemini-') !== 0 || strpos($m, 'flash') === false) {
            return false;
        }

        // Exclude non-chat, paid-only, alias, experimental, and media variants
        $blocked_tokens = [
            '-latest',
            '-exp',
            'preview',
            'image',
            'audio',
            'tts',
            'live',
            'thinking',
            'vision',
            'embedding',
            'robotics',
            'computer-use',
            '1.0',
            '1.5',
            '-pro',
        ];

        foreach ($blocked_tokens as $token) {
            if (strpos($m, $token) !== false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Extract numeric version string from a Gemini model ID (e.g. "gemini-3.5-flash-lite" -> "3.5")
     */
    private function extract_gemini_version($model_name) {
        if (preg_match('/gemini-([0-9]+(?:\.[0-9]+)?)/i', $model_name, $m)) {
            return $m[1];
        }
        return '0';
    }

    /**
     * Automatically inspect user's Google AI Studio account and pick the newest stable Flash-Lite / Flash model
     */
    public function discover_best_gemini_model($api_key, $force_refresh = false, $exclude_models = []) {
        $cache_key = 'wp_ai_gemini_active_model_' . md5($api_key);
        if (!$force_refresh && empty($exclude_models)) {
            $cached = get_transient($cache_key);
            if (!empty($cached) && $this->is_supported_free_tier_gemini_model($cached)) {
                return $cached;
            }
        }

        $models = $this->get_available_gemini_models($api_key);
        $best_model = null;

        if (!empty($models)) {
            $eligible = array_values(array_filter($models, function ($m) use ($exclude_models) {
                return !in_array($m, $exclude_models, true) && $this->is_supported_free_tier_gemini_model($m);
            }));

            if (!empty($eligible)) {
                // Sort by: (1) newest major.minor version first, (2) prefer flash-lite for faster/higher-quota chat
                usort($eligible, function ($a, $b) {
                    $ver_a = $this->extract_gemini_version($a);
                    $ver_b = $this->extract_gemini_version($b);
                    $cmp = version_compare($ver_b, $ver_a);
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                    $a_lite = (stripos($a, 'lite') !== false) ? 1 : 0;
                    $b_lite = (stripos($b, 'lite') !== false) ? 1 : 0;
                    return $b_lite <=> $a_lite;
                });

                // Prefer newest 3.x+ flash-lite if available (best speed & free-tier throughput for chat)
                foreach ($eligible as $cand) {
                    if (version_compare($this->extract_gemini_version($cand), '3.0', '>=') && stripos($cand, 'lite') !== false) {
                        $best_model = $cand;
                        break;
                    }
                }

                if (!$best_model) {
                    $best_model = $eligible[0];
                }
            }
        }

        // Hard fallback if ListModels returned nothing usable
        if (!$best_model) {
            $fallbacks = [
                'gemini-3.5-flash-lite',
                'gemini-3.8-flash',
                'gemini-2.5-flash-lite',
                'gemini-2.5-flash',
            ];
            foreach ($fallbacks as $candidate) {
                if (!in_array($candidate, $exclude_models, true)) {
                    $best_model = $candidate;
                    break;
                }
            }
        }

        $best_model = $best_model ?: 'gemini-3.5-flash-lite';
        if (empty($exclude_models)) {
            set_transient($cache_key, $best_model, 7 * DAY_IN_SECONDS);
        }
        return $best_model;
    }

    /**
     * Discover which models are active for this API key via Google's ListModels endpoint
     */
    public function get_available_gemini_models($api_key) {
        $endpoints = [
            'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode($api_key),
            'https://generativelanguage.googleapis.com/v1/models?key=' . rawurlencode($api_key),
        ];

        foreach ($endpoints as $url) {
            $res = wp_safe_remote_get($url, ['timeout' => 10]);
            if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
                $data = json_decode(wp_remote_retrieve_body($res), true);
                if (!empty($data['models']) && is_array($data['models'])) {
                    $models = [];
                    foreach ($data['models'] as $m) {
                        if (!empty($m['supportedGenerationMethods']) && in_array('generateContent', $m['supportedGenerationMethods'])) {
                            $models[] = str_replace('models/', '', $m['name']);
                        }
                    }
                    if (!empty($models)) {
                        return $models;
                    }
                }
            }
        }
        return [];
    }

    /**
     * Call OpenAI API
     */
    private function call_openai($message, $history, $page_context = []) {
        $api_key = trim($this->settings['openai_api_key']);
        if (empty($api_key)) {
            throw new Exception(__('OpenAI API Key is missing. Please add it in settings.', 'wp-ai-chatbot'));
        }

        $model = !empty($this->settings['openai_model']) ? trim($this->settings['openai_model']) : 'gpt-4o-mini';
        $url = 'https://api.openai.com/v1/chat/completions';

        $messages = [];
        $full_system_prompt = $this->build_full_system_prompt($message, $page_context, $history);
        if (!empty($full_system_prompt)) {
            $messages[] = [
                'role'    => 'system',
                'content' => $full_system_prompt
            ];
        }

        if (!empty($history) && is_array($history)) {
            foreach ($history as $item) {
                if (empty($item['content'])) continue;
                $role = (isset($item['role']) && in_array($item['role'], ['assistant', 'bot', 'model'])) ? 'assistant' : 'user';
                $messages[] = [
                    'role'    => $role,
                    'content' => (string)$item['content']
                ];
            }
        }

        $messages[] = [
            'role'    => 'user',
            'content' => (string)$message
        ];

        $payload = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => 0.7,
            'max_tokens'  => 1200,
        ];

        $response = wp_safe_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'Content-Type'  => 'application/json; charset=utf-8',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body'    => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            throw new Exception(__('Could not connect to OpenAI: ', 'wp-ai-chatbot') . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status !== 200) {
            $err_msg = isset($data['error']['message']) ? $data['error']['message'] : __('HTTP Error ' . $status, 'wp-ai-chatbot');
            throw new Exception(__('OpenAI API Error: ', 'wp-ai-chatbot') . $err_msg);
        }

        $reply = $data['choices'][0]['message']['content'] ?? null;
        if (empty($reply)) {
            throw new Exception(__('Received an empty response from OpenAI.', 'wp-ai-chatbot'));
        }

        return trim($reply);
    }

    /**
     * Call Groq API
     */
    private function call_groq($message, $history, $page_context = []) {
        $api_key = trim($this->settings['groq_api_key']);
        if (empty($api_key)) {
            throw new Exception(__('Groq API Key is missing. Please add it in settings.', 'wp-ai-chatbot'));
        }

        $model = !empty($this->settings['groq_model']) ? trim($this->settings['groq_model']) : 'llama-3.3-70b-versatile';
        $url = 'https://api.groq.com/openai/v1/chat/completions';

        $messages = [];
        $full_system_prompt = $this->build_full_system_prompt($message, $page_context, $history);
        if (!empty($full_system_prompt)) {
            $messages[] = [
                'role'    => 'system',
                'content' => $full_system_prompt
            ];
        }

        if (!empty($history) && is_array($history)) {
            foreach ($history as $item) {
                if (empty($item['content'])) continue;
                $role = (isset($item['role']) && in_array($item['role'], ['assistant', 'bot', 'model'])) ? 'assistant' : 'user';
                $messages[] = [
                    'role'    => $role,
                    'content' => (string)$item['content']
                ];
            }
        }

        $messages[] = [
            'role'    => 'user',
            'content' => (string)$message
        ];

        $payload = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => 0.7,
            'max_tokens'  => 1200,
        ];

        $response = wp_safe_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'Content-Type'  => 'application/json; charset=utf-8',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body'    => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            throw new Exception(__('Could not connect to Groq API: ', 'wp-ai-chatbot') . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status !== 200) {
            $err_msg = isset($data['error']['message']) ? $data['error']['message'] : __('HTTP Error ' . $status, 'wp-ai-chatbot');
            throw new Exception(__('Groq API Error: ', 'wp-ai-chatbot') . $err_msg);
        }

        $reply = $data['choices'][0]['message']['content'] ?? null;
        if (empty($reply)) {
            throw new Exception(__('Received an empty response from Groq.', 'wp-ai-chatbot'));
        }

        return trim($reply);
    }

    /**
     * Call n8n or custom webhook
     */
    private function call_n8n_webhook($message, $history, $page_context = []) {
        $webhook_url = trim($this->settings['n8n_webhook_url']);
        if (empty($webhook_url)) {
            throw new Exception(__('n8n Webhook URL is missing. Please add it in settings.', 'wp-ai-chatbot'));
        }

        if (!filter_var($webhook_url, FILTER_VALIDATE_URL)) {
            throw new Exception(__('Invalid n8n Webhook URL provided.', 'wp-ai-chatbot'));
        }

        $payload = [
            'message'       => $message,
            'history'       => $history,
            'page_title'    => $page_context['page_title'] ?? '',
            'page_url'      => $page_context['page_url'] ?? '',
            'system_prompt' => $this->build_full_system_prompt($message, $page_context),
            'site_name'     => get_bloginfo('name'),
            'site_url'      => home_url(),
        ];

        $response = wp_safe_remote_post($webhook_url, [
            'timeout' => 45,
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8',
                'Accept'       => 'application/json, text/plain',
            ],
            'body'    => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            throw new Exception(__('Could not connect to n8n webhook: ', 'wp-ai-chatbot') . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body = trim(wp_remote_retrieve_body($response));

        if ($status < 200 || $status >= 300) {
            throw new Exception(__('n8n webhook returned status code: ', 'wp-ai-chatbot') . $status);
        }

        $data = json_decode($body, true);
        if (is_array($data)) {
            foreach (['output', 'reply', 'response', 'text', 'message'] as $key) {
                if (isset($data[$key])) {
                    return is_string($data[$key]) ? trim($data[$key]) : json_encode($data[$key]);
                }
            }
            if (isset($data[0])) {
                if (is_string($data[0])) return trim($data[0]);
                if (is_array($data[0])) {
                    foreach (['output', 'reply', 'response', 'text', 'message'] as $key) {
                        if (isset($data[0][$key])) return trim($data[0][$key]);
                    }
                }
            }
        }

        if (!empty($body)) {
            return $body;
        }

        throw new Exception(__('n8n webhook responded successfully but returned an empty response.', 'wp-ai-chatbot'));
    }
}
