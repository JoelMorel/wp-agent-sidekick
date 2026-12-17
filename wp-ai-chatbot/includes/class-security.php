<?php
/**
 * Security & Privacy Helper
 * Handles AES-256-GCM encryption at rest for API keys, masked display,
 * and WooCommerce order ownership verification to prevent IDOR exposure.
 *
 * @package WP_AI_Chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Chatbot_Security {

    const ENC_PREFIX = 'enc:v1:';
    const CIPHER     = 'aes-256-gcm';

    /**
     * Derive a 32-byte encryption key from WordPress instance salts
     *
     * @return string
     */
    private static function get_encryption_key() {
        $material = '';
        if (function_exists('wp_salt')) {
            $material = wp_salt('auth') . '|' . wp_salt('secure_auth');
        } else {
            $material = (defined('AUTH_KEY') ? AUTH_KEY : 'wp-ai-fallback-auth') . '|' . (defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : 'wp-ai-fallback-sec');
        }
        return hash('sha256', $material, true);
    }

    /**
     * Encrypt a secret string (e.g. API key) for storage in wp_options
     *
     * @param string $plaintext
     * @return string
     */
    public static function encrypt_secret($plaintext) {
        $plaintext = trim((string) $plaintext);
        if (empty($plaintext)) {
            return '';
        }

        // Already encrypted
        if (strpos($plaintext, self::ENC_PREFIX) === 0) {
            return $plaintext;
        }

        if (!function_exists('openssl_encrypt') || !in_array(self::CIPHER, openssl_get_cipher_methods(), true)) {
            return $plaintext;
        }

        $key = self::get_encryption_key();
        $iv_len = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($iv_len);
        $tag = '';

        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            return $plaintext;
        }

        return self::ENC_PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decrypt a stored secret (transparently supports legacy plaintext values)
     *
     * @param string $stored
     * @return string
     */
    public static function decrypt_secret($stored) {
        $stored = trim((string) $stored);
        if (empty($stored)) {
            return '';
        }

        // Legacy plaintext compatibility
        if (strpos($stored, self::ENC_PREFIX) !== 0) {
            return $stored;
        }

        if (!function_exists('openssl_decrypt')) {
            return '';
        }

        $raw = base64_decode(substr($stored, strlen(self::ENC_PREFIX)), true);
        if ($raw === false) {
            return '';
        }

        $iv_len = openssl_cipher_iv_length(self::CIPHER);
        if (strlen($raw) <= $iv_len + 16) {
            return '';
        }

        $iv = substr($raw, 0, $iv_len);
        $tag = substr($raw, $iv_len, 16);
        $ciphertext = substr($raw, $iv_len + 16);

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, self::get_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag);
        return ($plaintext !== false) ? $plaintext : '';
    }

    /**
     * Return a masked representation of a stored secret (never exposes full key in HTML)
     *
     * @param string $stored
     * @return string
     */
    public static function mask_secret($stored) {
        $plain = self::decrypt_secret($stored);
        if (empty($plain)) {
            return '';
        }
        $len = strlen($plain);
        if ($len <= 4) {
            return '••••••••';
        }
        return '••••••••••••' . substr($plain, -4);
    }

    /**
     * Verify whether the current visitor is authorized to view a WooCommerce order.
     * Prevents IDOR enumeration of other customers' order totals, items, and tracking links.
     *
     * @param WC_Order $order
     * @param string   $message
     * @param array    $history
     * @return bool
     */
    public static function verify_order_ownership($order, $message = '', $history = []) {
        if (!$order) {
            return false;
        }

        // 1. Store administrators can look up any order for testing/support
        if (current_user_can('manage_options')) {
            return true;
        }

        // 2. Logged-in customer who owns this order
        $current_user_id = get_current_user_id();
        $order_customer_id = (int) $order->get_customer_id();
        if ($current_user_id > 0 && $order_customer_id > 0 && $current_user_id === $order_customer_id) {
            return true;
        }

        // 3. Guest / unauthenticated verification: require matching billing email OR billing ZIP/postal code
        $combined_text = (string) $message;
        if (!empty($history) && is_array($history)) {
            foreach (array_slice($history, -6) as $turn) {
                if (($turn['role'] ?? '') === 'user' && !empty($turn['content'])) {
                    $combined_text .= ' ' . $turn['content'];
                }
            }
        }

        $billing_email = strtolower(trim((string) $order->get_billing_email()));
        if (!empty($billing_email) && preg_match_all('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $combined_text, $email_matches)) {
            foreach ($email_matches[0] as $candidate_email) {
                if (hash_equals($billing_email, strtolower(trim($candidate_email)))) {
                    return true;
                }
            }
        }

        $billing_zip = strtolower(preg_replace('/[\s\-]+/', '', (string) $order->get_billing_postcode()));
        if (strlen($billing_zip) >= 4) {
            $normalized_text = strtolower(preg_replace('/[\s\-]+/', ' ', $combined_text));
            if (preg_match('/\b' . preg_quote($billing_zip, '/') . '\b/i', str_replace('-', '', $normalized_text))) {
                return true;
            }
        }

        return false;
    }
}
