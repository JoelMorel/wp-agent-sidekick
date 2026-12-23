<?php
/**
 * Uninstall Handler for Agent Sidekick
 * Cleanly removes all plugin options, captured leads, and cached transients on uninstall.
 *
 * @package WP_AI_Chatbot
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('wp_ai_chatbot_settings');
delete_option('wp_ai_chatbot_leads');
delete_option('wp_ai_chatbot_subscribers');
delete_transient('wp_ai_wc_catalog_index');

// Remove any rate-limit or Gemini model discovery transients
global $wpdb;
if (isset($wpdb)) {
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            '_transient_wp_ai_chat_rl_%',
            '_transient_timeout_wp_ai_chat_rl_%',
            '_transient_wp_ai_chat_cd_%',
            '_transient_timeout_wp_ai_chat_cd_%',
            '_transient_wp_ai_gemini_active_model_%',
            '_transient_timeout_wp_ai_gemini_active_model_%'
        )
    );
}
