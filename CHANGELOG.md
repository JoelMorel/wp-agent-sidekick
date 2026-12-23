# Changelog

All notable changes to the **WP AI Chatbot** plugin will be documented in this file using [Semantic Versioning](https://semver.org/):
- **MAJOR** (`X.0.0`): Incompatible API changes, major architectural overhauls.
- **MINOR** (`0.X.0`): New functionality, features, or integrations added in a backwards-compatible manner.
- **PATCH** (`0.0.X`): Backwards-compatible bug fixes, model updates, or performance improvements.

## [1.13.0] - 2026-12-22

### Added
- **In-Chat Promo & Newsletter Capture Card (Conversion Booster)**:
  - Automatically renders an inline adaptive Liquid Glass email signup card when shoppers ask about promo codes, coupons, discounts, or newsletters (`[PROMO_SIGNUP]`).
  - **Instant Reward Unlock**: Submitting an email via `POST /wp-json/wp-ai-chatbot/v1/subscribe` logs the subscriber in WP Admin (**Agent Sidekick ➔ Captured Leads ➔ Newsletter & Promo Subscribers**), optionally syncs via HTTPS webhook to Klaviyo/Mailchimp/Brevo/Zapier/n8n, and reveals the configured coupon code only after signup.
  - **1-Click Copy & 1-Click Apply to WooCommerce Cart**: Unlocked cards include a 1-click **Copy** button and a 1-click **Apply Code to Cart** button (`POST /wp-json/wp-ai-chatbot/v1/apply-coupon`) that applies the coupon directly to the shopper's WooCommerce session and refreshes cart fragments.
  - **GDPR Compliant**: Included newsletter subscribers in WordPress's built-in Personal Data Exporter/Eraser hooks and `uninstall.php` cleanup.

---

## [1.12.0] - 2026-12-22

### Added
- **Configurable API Quota & Abuse Guardrails (Section 7)**:
  - **Max Message Length**: Customizable character cap per message (default `600`, range `100–3000`), enforced on both the frontend `<input maxlength>` and REST API backend to stop token-stuffing.
  - **Send Cooldown**: Customizable per-IP cooldown between messages (default `2` seconds, range `0–30`), enforced on both the frontend and backend to prevent rapid-fire RPM spikes.
  - **Stay-On-Topic / Anti-Proxy Guardrail**: Toggleable prompt guardrail (enabled by default) that politely declines unrelated general-purpose AI requests (coding, homework, essays, trivia) to protect the site owner's API key from free-proxy abuse.
  - Updated default per-IP rate limit for new installs to `12` messages per `10` minutes (customizable).

---

## [1.11.2] - 2026-12-17

### Fixed
- **Mobile Keyboard & Background Modal Focus-Trap Fix**:
  - Added a capture-phase focus-trap shield and event isolation on `.wp-ai-chat-window` so third-party popup modals (e.g. promo/newsletter overlays) can no longer steal keyboard focus away from the chat input on mobile or desktop.
  - Raised widget `z-index` to max (`2147483647`), added `100dvh` + `window.visualViewport` dynamic height syncing above the mobile virtual keyboard, locked background scroll while full-screen chat is open, and set mobile input font size to `16px` to prevent iOS Safari auto-zoom.
- **WordPress.org Plugin Check (PCP) Compliance**:
  - Extracted all inline `<script>` and `<style>` blocks out of `class-admin-settings.php` into properly enqueued `assets/js/admin.js` and `assets/css/admin.css` files using `wp_enqueue_script`, `wp_enqueue_style`, and `wp_localize_script`.

---

## [1.11.1] - 2026-12-17

### Improved
- **Future-Proof Gemini `3.x` Flash Auto-Detect & `429` Fallback**:
  - Reversed Gemini Auto-Detect priority to sort `ListModels` by newest version first—automatically preferring `gemini-3.5-flash-lite` / `gemini-3.8-flash` (1M context window) over legacy `2.5` models as Google rolls out newer generations.
  - Added automatic `429` / `RESOURCE_EXHAUSTED` fallback to seamlessly retry with the next eligible Flash model during traffic spikes.
  - Updated the Admin Settings Gemini model selector with `gemini-3.5-flash-lite` and `gemini-3.8-flash`, plus a live indicator showing which model Auto-Detect currently selected for the saved key.

---

## [1.11.0] - 2026-12-16

### Added
- **Custom Agent Logo / Avatar (WordPress Media Library)**:
  - Added an **Agent Logo / Avatar** uploader with live circular preview and reset button under **Section 6 (Appearance & Widget Settings)**.
  - Replaces the default AI sparkle icon in the chat header and assistant message bubbles, with an optional toggle to also show the custom logo inside the floating launcher button.
- **Master Module Toggles on Settings Sections**:
  - Added collapsible pill toggle switches directly in the section headers for **Section 3 (Agency & Lead Generation)**, **Section 4 (WooCommerce & E-Commerce Store)**, and **Section 5 (Human Support Handoff & Channels)**.
  - Turning off **Section 3** cleanly disables agency lead capture on e-commerce stores; turning off **Section 4** cleanly disables all WooCommerce features on agency/portfolio sites in one click.

---

## [1.10.0] - 2026-12-16

### Security
- **Fixed WooCommerce Order Lookup IDOR**: Added `WP_AI_Chatbot_Security::verify_order_ownership()` so order details and WISMO tracking cards are only revealed to store admins, the logged-in customer who owns the order, or guests who confirm the matching billing email address or ZIP/postal code.
- **Prevented Rate-Limit Bypass & Cross-Site Quota Abuse**: Switched `get_client_ip()` to `REMOTE_ADDR` (ignoring spoofable `X-Forwarded-For` / `HTTP_CLIENT_IP` headers unless explicitly filtered via `wp_ai_chatbot_client_ip`) and added Same-Origin (`Origin` / `Referer`) enforcement on `/chat` and `/add-to-cart`.
- **SSRF Protection on Outbound Requests**: Replaced all `wp_remote_post()` / `wp_remote_get()` calls with `wp_safe_remote_post()` / `wp_safe_remote_get()` and enforced `https://` for n8n and Slack/Discord webhook URLs.
- **API Key Encryption at Rest & Masked Admin Inputs**: Added `AES-256-GCM` encryption (`WP_AI_Chatbot_Security`) derived from WordPress instance salts for Gemini, OpenAI, and Groq keys (transparently backwards-compatible with existing keys), and masked keys in the Admin Settings HTML so raw credentials are never echoed in page source.
- **Defense-in-Depth Frontend Escaping**: Wrapped all dynamic product price, cart URL, and order tracking values in `escapeHtml()` and added `rel="noopener noreferrer"` on all external links.
- **GDPR Privacy Tools & Clean Uninstall**: Added `uninstall.php` to remove all options, leads, and transients on deletion, and registered `wp_privacy_personal_data_exporters` and `wp_privacy_personal_data_erasers` for Captured Leads.

---

## [1.9.0] - 2026-12-16

### Added
- **Privacy-First Human-Like Context Upgrades** (zero cross-page tracking):
  - **Store Local Date & Time Awareness**: Injects the site's current local day/time into the AI prompt so responses naturally account for evenings, weekends, and business hours.
  - **Live WooCommerce Cart Awareness**: When a shopper has an active WooCommerce cart session, injects a compact non-PII summary of cart items and subtotal so the AI can recommend pairings or answer shipping questions.
  - **Deep Current Product Context**: Automatically extracts in-stock variation options (sizes, colors, attributes), average star rating, and up to 2 approved review highlights when a visitor chats from a WooCommerce product page.
  - **Brand Voice Presets & Anti-Robot Prompting**: Added a **Brand Voice** selector (*Friendly & Conversational*, *Casual & Modern*, *Warm Luxury Concierge*, *Direct & Professional*) plus natural pacing rules that eliminate repetitive robotic filler.
  - **Page-Aware Starter Suggestion Chips**: Automatically adapts starter pills on WooCommerce Product, Cart, and Checkout pages (toggleable under **Appearance & Widget Settings**).

---

## [1.8.1] - 2026-12-16

### Fixed
- **False-Positive Product Cards on Support/Conversational Messages**: Added conversational, negation, and support stopwords (`not`, `thats`, `asked`, `hours`, `shipping`, etc.) and required product title/SKU/category/tag relevance so words inside care/washing descriptions no longer trigger unrelated product cards.
- **Duplicate Price Text on Variable Product Cards**: Stripped WooCommerce's hidden `<span class="screen-reader-text">` accessibility spans before rendering prices so variable products display cleanly (e.g. `$33.00 – $35.00` instead of `$33.00 – $35.00Price range: $33.00 through $35.00`).
- **Direct, Honest Conversational Grounding**: Added explicit prompt guardrails so the assistant directly answers the visitor's exact question (including honestly stating when details like business hours aren't listed) and stays grounded on conversation history during follow-ups.

---

## [1.8.0] - 2026-12-16

### Added
- **1-Click "Auto-Scan My Site" Knowledge Generator (BYOK)**:
  - Added an **✨ Auto-Scan My Site** button under **Agent Sidekick ➔ Settings ➔ Section 2 (Business Info & FAQs)**.
  - Crawls your top 10 high-value published WordPress pages (Home, About, Services, Pricing, Shipping/Returns, FAQ, Contact) and store categories, then uses your saved BYOK API key to generate a clean, editable Business Brief & FAQ in one click via `POST /wp-json/wp-ai-chatbot/v1/scan-site`.
- **Compact WooCommerce Full-Catalog Index**:
  - Automatically builds and caches a lightweight 1-line-per-product index (`Name | Price | Category | Stock | Short Spec`) for up to 150 published WooCommerce products (cached for 12 hours and auto-invalidated on product save/update/delete).
  - Enables accurate cross-catalog comparisons, budget filtering (*"under \$30"*), and recommendations with zero external vector databases.
  - Added a **Compact Catalog Index** toggle under **Section 4 (WooCommerce & E-Commerce Store)**.

---

## [1.7.2] - 2026-12-16

### Improved
- **Smarter Site Context & WooCommerce Product Matching**:
  - Added punctuation stripping, expanded stopword filtering, and per-keyword + singularized fallback matching (`hoodies` ➔ `hoodie`) plus WooCommerce category slug/name lookups.
  - Added automatic **General Shopping Intent** detection (*"what do you sell"*, *"show me products"*, *"bestsellers"*, *"catalog"*) to surface featured or popular in-stock WooCommerce products as Interactive Glass Product Cards.
  - Synced matched product cards directly into the AI system prompt so responses reference the exact cards displayed below.
  - Added automatic **Current Page / Product Body Extraction** (`url_to_postid()`) and a lightweight **Site Overview** (store categories + main published pages) so responses are grounded in real site content out of the box.

---

## [1.7.1] - 2026-12-16

### Fixed
- **Google AI Studio Free-Tier Gemini Model Discovery**: Restricted Gemini Auto-Detect and the Admin Settings selector to stable free-tier Flash models (`gemini-2.5-flash`, `gemini-2.5-flash-lite`, `gemini-2.0-flash`, `gemini-2.0-flash-lite`), excluding broken `-latest` aliases, experimental/preview builds, media variants (`-image`, `-audio`, `-tts`), and non-free-tier models.
- **Self-Healing Fallback & Error Reporting**: Excluded failed models during fallback retry, cleared cached model transients on settings save, and preserved primary `v1beta` error messages instead of masking them with `v1` 404 responses.

---

## [1.7.0] - 2026-12-16

### Added
- **Adaptive Liquid / Spatial Glass UI**:
  - Redesigned the chat widget and floating launcher with modern frosted translucent surfaces (`backdrop-filter: blur(28px) saturate(180%)`), `1px` specular rim highlights, and layered spatial elevation.
  - **Automatic OS / Browser Theme Detection**: Uses `@media (prefers-color-scheme: dark)` to seamlessly switch between **Light Liquid Glass** and **Dark Smoked Glass** to match each visitor's system preference.
  - **Glass Theme Mode Setting**: Added a **Glass Theme Mode** selector under **Agent Sidekick ➔ Settings ➔ Appearance** (`Auto — Match Visitor OS / Browser`, `Light Liquid Glass`, or `Dark Smoked Glass`).
  - **Dual-Ringed Floating Launcher**: Upgraded the launcher to a frosted liquid-glass halo orb that smoothly transforms into a circular glass close button when opened.
  - **Adaptive Glass Rich Cards**: Applied matching frosted glass styling to WooCommerce Product Cards, Visual WISMO Order Tracking Steppers, and Human Handoff cards.

### Changed
- **Refined Iconography & Branding**: Updated assistant avatar, reset, close, and send icons to crisp modern vector icons and aligned footer branding to **Agent Sidekick**.
- **WordPress Theme CSS Hardening**: Added defensive resets on inputs, buttons, headings, and status labels so host WordPress theme styles cannot override the transparent pill input bar or sentence-case suggestion chips.

---

## [1.6.0] - 2026-10-23

### Added
- **DigitalGenius-Inspired E-Commerce Rich Cards**:
  - **Interactive Product Cards**: Displays visual product cards inside the chat with thumbnail images, live pricing, stock availability badges, and star ratings.
  - **1-Click Native AJAX "Add to Cart"**: Shoppers can add items to their WooCommerce cart directly from the chat conversation with instant confirmation and automatic site-wide mini-cart updates.
  - **Visual WISMO Order Tracking Stepper**: Replaces plain text status with a visual 4-stage delivery pipeline (`Placed ➔ Processing ➔ Shipped ➔ Delivered`), total cost, and direct carrier tracking links (FedEx, USPS, UPS, DHL).
  - **Self-Service Returns & Exchanges Intent Engine**: Integrated DigitalGenius-style conversational flows for returns, size exchanges, and damaged items.
  - **New WooCommerce Settings**: Added toggles for Interactive Product Cards and Visual Order Steppers under **Agent Sidekick ➔ Settings ➔ Section 4**.
  - **Dedicated Add-to-Cart REST Route**: Added `/wp-json/wp-ai-chatbot/v1/add-to-cart` ensuring fast and reliable cart session handling across all themes.

---

## [1.5.0] - 2026-10-01

### Changed
- **Rebranded to WP Agent Sidekick**: Updated plugin title, description, headers, and default bot title to **WP Agent Sidekick**.

### Added
- **Top-Level WordPress Admin Menu**: Promoted settings from under `Settings` to a primary top-level sidebar menu item (`Agent Sidekick`) with dedicated submenus for **Settings** and **Captured Leads**.
- **Main WordPress Admin Dashboard Widget**: Added an interactive glance widget on the main WordPress Dashboard (`wp-admin/index.php`) displaying live Agent status (Active/Inactive), connected AI engine and model, total captured leads count, and quick setup action buttons.
- **Modern UI Redesign**:
  - **Floating Launcher**: Enhanced launcher button with a smooth animated pulse halo, modern gradient elevation, and AI Sidekick icon.
  - **Glassmorphic Header**: Modern header styling with sidekick avatar, glowing active status indicator, title, and instant **Reset Conversation** button.
  - **Message Rows & Avatars**: Bot messages now feature an assistant avatar beside clean, modern cards with subtle shadows and responsive formatting.
  - **Micro-Interactions**: Suggestion pills now feature lift animations (`transform: translateY(-1px)`), and the input area uses a modern pill enclosure with gradient send button.
  - **Subtle Branding**: Added clean "Powered by WP Agent Sidekick" footer note.

---

## [1.4.0] - 2026-10-01

### Added
- **Multi-Channel Human Support Handoff**:
  - Automatically triggers when the AI detects it cannot answer or when a visitor explicitly asks to speak with a human/team member.
  - Interactive clickable action button rendered directly inside the chat window (`Talk to Our Team`).
  - Supports 7 instant handoff channels configured via WordPress Admin:
    1. **Meeting Scheduler** (Calendly, Cal.com, Acuity Scheduling)
    2. **Telegram** (`https://t.me/username`)
    3. **WhatsApp** (`https://wa.me/number?text=...`)
    4. **SMS / Text Message** (`sms:+1...`)
    5. **Phone Call** (`tel:+1...`)
    6. **Custom Helpdesk** (Gorgias, Help Scout, Zendesk, LiveChat direct URLs)
    7. **Email Support Ticket** (`mailto:support@...`)
- **Instant Team Webhook Alerts (Slack & Discord)**:
  - Dispatches immediate incoming webhook alerts to your company's Slack or Discord channel whenever a human handoff is requested.
  - Formatted notifications include Visitor Name/Email (if captured), Current Page URL, and full conversation transcript so the team has full context immediately.

### Changed
- Standardized terminology across the entire plugin from "Print on Demand" to **E-Commerce**.

---

## [1.3.0] - 2026-10-01

### Added
- **Current Page Context (Universal)**: Automatically sends the visitor's current page title and URL with every chat message, allowing the bot to provide context-aware answers (e.g. "How much is this service?" or "What are the specs on this product?").
- **Agency Lead Capture Mode**:
  - Automatically identifies when a visitor requests a price quote, consultation, or custom project.
  - Politely collects visitor Name, Email, Phone number, and project notes.
  - Sends immediate email notification to the site administrator with lead details and chat transcript.
  - Stored in a new **Captured Leads Log** in the WordPress Admin with instant review and clear options.
- **WooCommerce Store & E-Commerce Integration**:
  - **Live Product Search**: Queries WooCommerce products to provide real-time pricing, stock status, SKU, and direct purchase links.
  - **Automated Order Tracking**: Allows shoppers to ask "Where is my order #1234?" and retrieves live fulfillment status, tracking notes, items, and delivery guidelines.

---

## [1.2.1] - 2026-10-01

### Fixed
- **Resolved "Developer instruction is not enabled for api version v1"**: Prioritized the `v1beta` endpoint which natively supports `system_instruction` (developer instructions) alongside modern flash models (`gemini-2.5-flash`).
- **Graceful v1 Fallback Adaptation**: Added automatic payload restructuring for `v1` calls (embedding instructions into user content) if `v1` is ever used as a fallback.

---

## [1.2.0] - 2026-10-01

### Added
- **Future-Proof "Auto-Detect Best Model"**: Dynamically queries Google's `ListModels` API for the user's specific key, automatically ranking and selecting the latest compatible flash model (cached in WordPress for 7 days).
- **Self-Healing Fallback Engine**: If any model is deprecated or disabled by Google in the future, the plugin automatically busts cache, discovers the newest active model on the account, and retries the request seamlessly with zero user intervention.
- Added model selection options for `gemini-2.5-flash`, `gemini-2.5-flash-lite`, and `gemini-2.5-pro`.

---

## [1.1.0] - 2026-10-01

### Added
- **Site Learning (Native Mini-RAG)**: Automatically searches published WordPress Pages, Blog Posts, and WooCommerce Products matching visitor keywords and passes relevant excerpts into the AI prompt.
- **Business Knowledge & FAQs Field**: Dedicated admin text area to train the bot on store hours, refund policies, contact info, and business rules.
- **Google Gemini 2.5 Series Support**: Added `gemini-2.5-flash` (recommended default), `gemini-2.5-flash-lite`, and `gemini-2.5-pro`.
- **Automatic Model Resolution & Discovery**: When an AI model is deprecated or unavailable, the plugin automatically queries the Google account's active models and falls back seamlessly without failing.
- **Version Tracking**: Added version indicator badge on the WordPress Admin settings screen.

### Changed
- Promoted Gemini API calls to use the stable `v1` endpoint.
- Removed obsolete external Vercel proxy backend (`backend/` folder) in favor of the 100% self-contained WordPress architecture.

### Fixed
- Resolved `404 Not Found` and `is no longer available` errors when connecting to the Gemini API.

---

## [1.0.0] - 2026-10-01

### Added
- Initial release of the standalone WordPress AI Chatbot plugin.
- Direct multi-provider support: Google Gemini, OpenAI, Groq, and n8n Webhook.
- Responsive floating chat UI with custom theme colors, welcome greeting, and quick suggestions.
- Built-in visitor rate limiting to protect API quotas.
- Interactive "Test AI Connection Now" button in WordPress Admin.
- Shortcode `[wp_ai_chat]` for inline embeds.
