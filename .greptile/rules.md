# Greptile Review Rules — Agent Sidekick (`wp-ai-chatbot`)

This repository is a standalone WordPress & WooCommerce AI chatbot plugin (PHP backend + vanilla JS/CSS frontend). Prioritize **security, privacy, and WordPress/WooCommerce correctness** in every review.

## 1. WordPress Authentication, Authorization & CSRF
- Every admin action, settings save, AJAX handler, and privileged REST endpoint (such as `/scan-site`, connection tests, lead/subscriber views, or settings updates) must verify both **capabilities** (e.g., `current_user_can('manage_options')`) and a valid **nonce** (`wp_verify_nonce` / `check_ajax_referer` / REST `X-WP-Nonce`).
- Public REST endpoints (`/chat`, `/add-to-cart`, `/subscribe`, `/apply-coupon`) must enforce Same-Origin / referer validation, strict input schema validation (`sanitize_*`, length caps, type checks), and server-side rate limiting.
- Rate limiting must not trust spoofable headers like `X-Forwarded-For` or `Client-IP` over `REMOTE_ADDR` unless explicitly behind a trusted proxy check.

## 2. WooCommerce Order & Customer Privacy (IDOR)
- Never expose WooCommerce order details, shipping status, customer names, emails, addresses, or receipt URLs without strict ownership verification:
  - Store admin (`manage_woocommerce` / `manage_options`), OR
  - Logged-in user whose ID matches the order's customer ID, OR
  - Guest who proves ownership via constant-time (`hash_equals`) comparison of matching billing email or postal/ZIP code.
- Ensure error responses do not leak whether an order ID exists (avoid enumeration side channels).
- Never leak private/draft/password-protected posts, pages, or hidden WooCommerce products into the site context, Auto-Scan, or catalog index.

## 3. Secrets & API Key Handling
- API keys (Gemini, OpenAI, Groq, webhooks) must be encrypted at rest (AES-256-GCM with proper IV/tag handling and authenticated decryption).
- Raw API keys must **never** be echoed into WP Admin HTML, localized JS (`wp_localize_script`), REST responses, error messages, or debug logs.
- Verify that saving admin settings with a masked placeholder does not overwrite or corrupt the stored encrypted key.

## 4. SSRF & Outbound HTTP Security
- All outbound HTTP requests (LLM providers, n8n/custom webhooks, newsletter sync webhooks, Slack/Discord alerts) must use `wp_safe_remote_post` / `wp_safe_remote_get` (never raw `curl`, `file_get_contents`, or unsafe `wp_remote_*` on user-configured URLs).
- Enforce `https://` on custom webhook URLs and reject private/loopback/link-local IP ranges and non-HTTP(S) schemes.
- Always set sensible timeouts and handle `is_wp_error()`, non-2xx HTTP statuses, and malformed JSON responses gracefully.

## 5. Injection, XSS & Output Escaping
- **PHP / WordPress:** Escape all dynamic output using the context-appropriate WordPress helper (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`). Never interpolate unescaped variables into HTML or SQL.
- **Database:** Any direct `$wpdb` query must use `$wpdb->prepare()`. Prefer WordPress options/transients/APIs where appropriate.
- **Frontend JS (`chatbot.js` & `admin.js`):** Treat all LLM responses, product titles, order data, and webhook/API payloads as untrusted. Flag any unsafe `innerHTML` / `insertAdjacentHTML` usage, unescaped template literals, or unvalidated `href`/`src` attributes (must reject `javascript:` / `data:` URLs).

## 6. AI / LLM Prompt Injection & Abuse Guardrails
- Check for prompt-injection vectors where page content, product reviews, or user messages can hijack system instructions, exfiltrate hidden system prompts/coupons, or trigger unintended tool/card actions.
- Ensure promo/coupon codes are **not** leaked to the client or LLM prompt before the visitor completes the newsletter signup flow.
- Verify server-side enforcement of message length caps, conversation history truncation/sanitization, and per-IP quota limits (do not rely solely on client-side checks).

## 7. WordPress Lifecycle, Privacy & Performance
- Guard all plugin PHP files with `if ( ! defined( 'ABSPATH' ) ) { exit; }` (and `WP_UNINSTALL_PLUGIN` in `uninstall.php`).
- Verify `uninstall.php` cleanly removes all plugin options, transients, and stored lead/subscriber data, and that GDPR export/erasure hooks stay in sync with all stored PII.
- Watch for unbounded autoloaded `wp_options` entries, missing cache invalidation on WooCommerce product updates, or N+1 queries when building the catalog index.
