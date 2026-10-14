# Fexa AI Connector for PrestaShop — AI SEO & Voice Search (AEO)

**Official MCP Server for [Fexa AI](https://fexaai.com)** — the AI platform that optimizes your PrestaShop store for **search engines, voice assistants and AI answer engines.**

Connect your store in one click and let AI automatically improve your SEO, structured data and **voice search readiness (AEO — Answer Engine Optimization)**.

> Keywords: PrestaShop SEO module, AI SEO, voice search optimization, AEO, GEO, llms.txt, Agentic Browsing, GA4 AI Assistant channel, structured data, JSON-LD, FAQ schema, Product schema, rich snippets, Google Assistant, Alexa, Siri, ChatGPT, Perplexity, Gemini, Claude, Google SGE.

## ✨ Features

### 🎙️ Voice Search & Answer Engine Optimization (AEO)
- **Speakable schema** so assistants (Google Assistant, Alexa, Siri) can read your content aloud.
- **FAQ structured data** that powers spoken answers and Google's "People also ask".
- Content shaped for **AI answer engines** (ChatGPT, Google SGE / AI Overviews).

### 🤖 AI Readability — automatic `/llms.txt` (new in v3.6.0)
- Generates and serves a factual **`/llms.txt`** at your domain root — the machine-readable identity card that AI engines (**ChatGPT, Perplexity, Gemini, Claude**) read to represent and **quote your store correctly**.
- Built from your **real catalogue + brand identity** (no invented data): it maps your categories, key pages and sitemap, and refreshes after every scan.
- Directly answers Google's new **Lighthouse "Agentic Browsing"** score and the **GA4 "AI Assistant" traffic channel** — the new front line of AI visibility.

### 📊 Automatic Structured Data (JSON-LD)
- **Product**, **FAQPage** and **BreadcrumbList** schema injected automatically into your `<head>`.
- Enables **rich snippets** (price, availability, ratings, breadcrumbs) in Google results.
- Schema delivery is **verified** on the live page after each optimization.

### 🤖 AI-Powered SEO Automation
- Auto-rewritten **meta titles, meta descriptions, descriptions and ALT tags**.
- Works across **products, categories and CMS pages**.
- All AI content is **HTML-sanitized** before saving — your theme stays safe.

### 🔌 Plug & Play and Secure
- Upload the zip, click one button, confirm on Fexa AI: no key to copy, no code to retype.
- Uses **MCP (Model Context Protocol)** with API-key authentication, sent in request headers only (never in a URL).
- Keeps working while your shop is in **maintenance mode**: only requests carrying the module's valid API key get through, every visitor still sees the maintenance page.

## ✅ Compatibility

- **PrestaShop 8.1+ and 9.x**
- **PHP 8.1+**
- PrestaShop 1.7 → 8.0, or any shop still on PHP < 8.1: use the **PrestaShop 1.7 edition** instead, available on [fexaai.com/connect](https://fexaai.com/connect). If this edition is uploaded on such a shop, the installation stops with a clear message and a link to the right edition — nothing is installed.

## Installation and connection (about 3 minutes)

The module's back-office screens are in French; the button labels below are quoted as they appear.

1. Download `fexa_ai_connector.zip` from [fexaai.com/connect](https://fexaai.com/connect) (or the [Releases page](https://github.com/lefi0528/fexa_ai_connector/releases/latest)).
2. In your PrestaShop back office: **Modules → Module Manager → Upload a module**, select the zip, then open the module's **Configure** page.
3. Click **« Connecter à Fexa AI »**.
4. Click **« Ouvrir Fexa AI pour finaliser »**: Fexa AI opens in a new tab with the security code already in the link — there is nothing to retype. Sign in (or create your free account) and confirm. The link is valid for 15 minutes.
5. Done. Back on the module page, a green banner **« Boutique connectée à Fexa AI — dernier échange il y a … »** appears once Fexa AI has exchanged with your shop, with a button to open your dashboard.

If the connection cannot start, the module tells you why (DNS, firewall, SSL certificate, shop address not reachable from the Internet, too many attempts…) and what to do, with a **« Réessayer »** button. The failure is also written to *Advanced Parameters › Logs* (without any secret).

> **Fallback only:** the folded *« Connexion manuelle (avancé) »* block shows the module's 64-character API key, to paste in Fexa AI if the one-click connection is not possible on your server.

## Requirements

- PrestaShop >= 8.1
- PHP >= 8.1
- PHP cURL extension and outgoing HTTPS (port 443) to fexaai.com, for the one-click connection

## Links

- 🌐 Website: [fexaai.com](https://fexaai.com)
- 📥 Module page: [fexaai.com/module-prestashop-ia](https://fexaai.com/module-prestashop-ia)

## Development

Designed and built by [Lefi Abdelmonem](https://lefi-abdelmonem.com/), PrestaShop expert. The core module — MCP server, SEO tooling, structured data — was written solo from the [initial release](https://github.com/lefi0528/fexa_ai_connector/commit/2afb97ce3adeba4fc202426ce3cf08fc7f9d093c) in February 2026 through the [v3.5.1 milestone](https://github.com/lefi0528/fexa_ai_connector/commit/a1b73f6745e77b1415ff2da29d1123650fdc4f59) in June 2026 ([full history](https://github.com/lefi0528/fexa_ai_connector/commits/main?since=2026-02-01&until=2026-06-04)), before AI pair-programming joined the workflow for later iterations.

## Contributing

This is a proprietary module developed by Fexa AI.
