# Fexa AI Connector — User Documentation

Connect your PrestaShop store to Fexa AI to automate SEO and AEO (answer-engine
optimization): AI-written titles, meta descriptions, product descriptions, ALT tags,
JSON-LD structured data, and an auto-served `/llms.txt` map of your catalog.

Compatibility: PrestaShop 8.1.x and 9.x — PHP 8.1+. For PrestaShop 1.7 → 8.0, or a shop
still on PHP < 8.1, download the PrestaShop 1.7 edition from https://fexaai.com/connect
(this edition refuses to install there, with a message pointing to the right one).

The module's back-office screens are in French; button labels are quoted as they appear.

## Installation

1. Download `fexa_ai_connector.zip` from https://fexaai.com/connect.
2. In your Back Office, go to **Modules → Module Manager**.
3. Click **Upload a module** and drop the zip.
4. Once installed, open the module's **Configure** page.

## Connection (one click, nothing to copy)

1. On the **Configure** page, click **« Connecter à Fexa AI »**.
2. Click **« Ouvrir Fexa AI pour finaliser »**. Fexa AI opens in a new tab; the security code
   travels inside the link, so there is nothing to retype. Sign in or create your account, then
   confirm. The link is valid for 15 minutes — click « Connecter à Fexa AI » again for a new one.
3. Back on the module page, a green banner « Boutique connectée à Fexa AI — dernier échange
   il y a … » confirms the link as soon as Fexa AI has exchanged with your shop.

If the connection cannot start, the module explains the cause (DNS, firewall, SSL certificate,
shop address not reachable from the Internet, too many attempts, temporary Fexa AI error) and
what to do, with a **« Réessayer »** button. Each failure is also recorded in
**Advanced Parameters › Logs**, without any secret.

**Fallback only — manual connection:** unfold « Connexion manuelle (avancé) », copy the
64-character API key and paste it into the « Clé API » field of your Fexa AI dashboard. Use it
only if the one-click connection is not possible on your server (for example when outgoing
connections are blocked).

## Configuration

(Optional) Under **Données structurées (JSON-LD)**, choose which schemas Fexa injects
(FAQ is recommended; Product and Breadcrumb are off by default to avoid duplicating
what most themes already emit).

## What it does

- **AI SEO**: rewrites titles, meta descriptions, descriptions and image ALT tags.
- **Structured data**: injects JSON-LD (FAQ / Product / Breadcrumb) into the page head.
- **AEO / `/llms.txt`**: publishes a machine-readable map of your catalog at the domain root.
- **Translation**: optimizes content per active language.

The module exposes a secure, API-key-protected endpoint that Fexa AI reads from and writes
to. It never modifies PrestaShop core files or core database tables.

## FAQ

**Do I need a Fexa AI account?** Yes — the connector links your store to the Fexa AI service.
You can create it for free during the connection.

**Is my data safe?** The endpoint is protected by a unique API key (regenerated per install),
accepted in request headers only, and CORS is restricted. The module only reads/writes your
own catalog content.

**My shop is in maintenance mode — can I connect it?** Yes. Requests carrying the module's
valid API key are let through; visitors still see the maintenance page.

**My shop lives in a sub-folder (e.g. `https://example.com/shop`).** Supported: the module
sends the full shop address, sub-folder included.

**Which PrestaShop versions?** 8.1.x and 9.x on PHP 8.1+. A separate edition exists for
PrestaShop 1.7 → 8.0 (https://fexaai.com/connect).

## Support

Use the help button on https://fexaai.com or write to support@fexaai.com.
