# Agent Sidekick 🦸‍♂️🤖

A modern, privacy-first, standalone **AI Agent & E-Commerce Assistant for WordPress** featuring an adaptive **Liquid / Spatial Glass UI**. **100% BYOK (Bring Your Own Key) — no external server, no monthly SaaS markup, and no coding required.**

Works out of the box with **Google Gemini (free tier via Google AI Studio)**, **OpenAI (ChatGPT)**, **Groq**, or your own **n8n Webhook workflow**.

---

## 🚀 Quick Install (Under 2 Minutes)

1. Download [`wp-ai-chatbot.zip`](file:///Users/joelmorel/Web%20Projects/WP-Plugin_Chat/wp-ai-chatbot.zip) (`v1.13.0`).
2. Go to your WordPress Admin dashboard: **Plugins → Add New Plugin → Upload Plugin**.
3. Select `wp-ai-chatbot.zip`, click **Install Now**, then **Activate**.
4. Open **Agent Sidekick** in your WordPress Admin sidebar (or click **Configure Sidekick** on your main Dashboard glance widget).
5. Paste your API Key (e.g., a free Google AI Studio Gemini key), click **Save Settings**, then **Test Connection**.
6. Click **✨ Auto-Scan My Site** in Section 2 to automatically generate a structured Business Brief & FAQ from your live pages, review, and save!

Your Agent Sidekick is now live on your site.

---

## ⚡ Supported AI Providers (BYOK)

### 1. Google Gemini (Recommended — Free Tier & 1M Context Window)
- **Auto-Detect Newest Stable Flash**: Automatically queries your Google AI Studio account and selects the newest stable Flash-Lite / Flash model (e.g., `gemini-3.5-flash-lite`, `gemini-3.8-flash`), with automatic `429` rate-limit fallback.
- **Setup**: Get a free API key at [aistudio.google.com/app/apikey](https://aistudio.google.com/app/apikey), paste it in Settings, and save.

### 2. OpenAI
- **Models**: `gpt-4o-mini` (cost-efficient) or `gpt-4o`.
- **Setup**: Get your API key from [platform.openai.com](https://platform.openai.com).

### 3. Groq
- **Models**: Ultra-low latency open models (`llama-3.3-70b-versatile`).
- **Setup**: Get your API key from [console.groq.com](https://console.groq.com).

### 4. n8n / Custom HTTPS Webhook
- **Why**: Route chat turns to custom automation workflows, CRMs, or multi-agent pipelines.
- **Payload**: Sends `POST` JSON `{ "message": "...", "history": [...], "site_name": "...", "site_url": "..." }` and accepts `{ "output": "..." }`, `{ "reply": "..." }`, or plain text.

---

## ✨ Key Capabilities (v1.13.0)

### 🎨 Adaptive Liquid / Spatial Glass UI
- **Automatic Light & Dark Mode**: Uses `@media (prefers-color-scheme: dark)` to seamlessly switch between **Light Liquid Glass** and **Dark Smoked Glass** matching each visitor's OS/browser appearance (or lock Light/Dark in Settings).
- **Custom Brand Logo / Avatar**: Upload or select your logo via WordPress's native Media Library to replace the default AI sparkle icon in the chat header, message avatars, and optionally the floating launcher orb.
- **Mobile-First & Theme-Proof**: Hardened CSS resets prevent host WordPress themes from breaking inputs or pills; includes `100dvh` / `visualViewport` mobile keyboard sizing, `16px` anti-zoom inputs, and a capture-phase focus-trap shield so background promo popups can't hijack typing.

### 🧠 Zero-Server Context Intelligence (100% BYOK)
- **1-Click "✨ Auto-Scan My Site"**: Crawls your top 10 high-value published pages (Home, About, Services, Pricing, Shipping/Returns, FAQ, Contact) and store categories, then uses your own BYOK key to generate an editable Business Brief & FAQ.
- **Compact WooCommerce Full-Catalog Index**: Caches a lightweight 1-line-per-product index (up to 150 published products, auto-refreshed whenever products change) so the AI accurately compares items and answers budget questions (*"What's under \$30?"*) without any external vector database.
- **Deep Current Page & Product Context**: Reads the actual body text of the page the visitor is viewing—and on WooCommerce product pages, automatically extracts **in-stock variation options (sizes, colors)**, average star rating, and top approved customer review highlights.
- **Privacy-First Live Store Awareness**: Injects current store local date/time and active WooCommerce cart subtotal/items (only when an existing cart session cookie is present—zero cross-page behavioral tracking).
- **Brand Voice Presets & Anti-Robot Pacing**: Choose *Friendly & Conversational*, *Casual & Modern (DTC)*, *Warm Luxury Concierge*, or *Direct & Professional* to eliminate canned robotic filler.
- **Page-Aware Starter Suggestion Chips**: Automatically adapts quick-reply chips on WooCommerce Product, Cart, and Checkout pages.

### 🛍️ E-Commerce Conversion Suite (WooCommerce)
- **Interactive Glass Product Cards**: Displays product thumbnail, title, clean formatted price, stock badge, star rating, and **1-Click AJAX "Add to Cart"** directly inside the chat bubble with automatic theme mini-cart synchronization (`wc_fragment_refresh`).
- **In-Chat Promo & Newsletter Capture Card**: When shoppers ask for promo codes or discounts, renders an inline email signup card that unlocks your coupon code **only after signup**—complete with **1-Click Copy**, **1-Click "Apply Code to Cart"** (`WC()->cart->apply_coupon()`), WP Admin subscriber logging, and optional HTTPS webhook sync to Klaviyo, Mailchimp, Brevo, Zapier, or n8n.
- **Visual WISMO Order Tracking Stepper**: Renders a 4-stage shipping timeline (`Placed ➔ Processing ➔ Shipped ➔ Delivered`) with order total, item count, receipt link, and direct carrier tracking links—protected by strict ownership verification.

### 🤝 Agency Leads & Human Handoff
- **Master Collapsible Module Toggles**: Cleanly toggle **Section 3 (Agency & Lead Generation)** off on e-commerce stores, or toggle **Section 4 (WooCommerce & E-Commerce)** off on agency/portfolio sites in one click.
- **Agency Lead Capture Mode**: Collects visitor Name, Email, Phone, and project notes when they ask for a quote or consultation, emails the site owner immediately, and logs inquiries under **Agent Sidekick → Captured Leads**.
- **7-Channel Human Support Handoff**: Renders an interactive glass escalation card supporting **Calendly / Cal.com**, **Telegram**, **WhatsApp**, **SMS**, **Phone**, **Custom Helpdesk**, or **Email**, plus optional real-time **Slack & Discord** webhook alerts.
- **Main WordPress Dashboard Widget**: Live status glance widget on `wp-admin/index.php` showing active status, AI provider/model, lead counts, and quick links.

### 🔒 Security, Privacy & Abuse Guardrails
- **WooCommerce Order IDOR Protection**: Order details and WISMO cards are only revealed to store admins, the logged-in customer who owns the order, or guests who verify their matching billing email or ZIP/postal code.
- **AES-256-GCM Encrypted API Keys**: Stored keys are encrypted at rest using WordPress instance salts and displayed as masked placeholders in WP Admin so raw credentials are never echoed in HTML.
- **SSRF & Origin Hardening**: All outbound API and webhook calls use `wp_safe_remote_*` with `https://` enforcement on webhooks; public REST routes enforce Same-Origin checks and `REMOTE_ADDR` IP rate limiting (resistant to `X-Forwarded-For` spoofing).
- **Configurable Quota & Anti-Proxy Guardrails (Section 7)**: Customize **Max Messages / Time Window** (default `12` per `10 min`), **Max Message Length** (default `600` chars), **Send Cooldown** (default `2s`), and the **Stay-On-Topic Guardrail** (blocks off-topic coding/homework/essay proxy abuse).
- **WordPress GDPR Tools & Clean Uninstall**: Registers Captured Leads and Newsletter Subscribers with WordPress’s built-in **Tools → Export / Erase Personal Data**, and removes all options, leads, subscribers, and transients cleanly in `uninstall.php`.

---

## 📦 Project Structure

```
WP-Plugin_Chat/
├── CHANGELOG.md                          # Full SemVer release history (v1.0.0 – v1.13.0)
├── README.md                             # Project overview & setup guide
├── wp-ai-chatbot.zip                     # Ready-to-upload WordPress plugin file (v1.13.0)
└── wp-ai-chatbot/                        # Plugin source files
    ├── readme.txt                        # WordPress.org Plugin Directory documentation
    ├── uninstall.php                     # Clean database & transient removal on uninstall
    ├── wp-ai-chatbot.php                 # Main plugin entry, shortcode, assets & GDPR hooks
    ├── includes/
    │   ├── class-security.php            # AES-256-GCM encryption, key masking & order IDOR check
    │   ├── class-llm-service.php         # Gemini 3.x / OpenAI / Groq / n8n, Auto-Scan & Catalog Index
    │   ├── class-api-handler.php         # REST API (/chat, /add-to-cart, /subscribe, /apply-coupon, /scan-site)
    │   └── class-admin-settings.php      # Admin menu, module toggles, logo picker, dashboard widget & logs
    └── assets/
        ├── css/
        │   ├── chatbot.css               # Adaptive Liquid / Spatial Glass UI & responsive styles
        │   └── admin.css                 # WP Admin toggle switch styles
        └── js/
            ├── chatbot.js                # Chat widget, rich cards, promo unlock & mobile focus shield
            └── admin.js                  # Admin Media Library picker, Auto-Scan & AJAX controls
```
