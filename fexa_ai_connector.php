<?php
/**
 * Copyright (c) 2025 Fexa AI
 *
 * All Rights Reserved.
 *
 * This module is proprietary software owned by Fexa AI.
 *
 * @author    Fexa AI <support@fexaai.com>
 * @copyright 2025 Fexa AI
 * @license   Proprietary
 */
// The bundled dependencies (php-mcp/server, Symfony 6 components...) need PHP 8.1+. On an older PHP,
// merely loading them can be a fatal parse error that PrestaShop cannot catch (it only catches
// \Exception), which would break the whole module manager. So the vendor is loaded on PHP 8.1+ only,
// and install() refuses cleanly below that, pointing to the edition that fits the shop.
// Keep this file parseable by PHP 7.1: PrestaShop loads it before any version check.
if (PHP_VERSION_ID >= 80100 && file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

use PrestaShop\ModuleLibServiceContainer\DependencyInjection\ServiceContainer;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Fexa_ai_connector extends Module
{
    private $serviceContainer;

    public $adminControllers;
    public $version;
    public $multistoreCompatibility;
    public $emailSupport;
    public $termsOfServiceUrl;

    public function __construct()
    {
        $this->name = 'fexa_ai_connector';
        $this->author = 'Fexa AI';
        $this->tab = 'seo';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->version = '3.8.1';
        // PrestaShop Addons product key. Paste the key generated on your Addons product
        // page here before uploading the zip to the Marketplace; it drives back-office
        // update notifications for merchants who install from Addons.
        $this->module_key = '';

        parent::__construct();

        $this->displayName = $this->l('Fexa AI Connector');
        $this->description = $this->l('Connect your store with Fexa AI services.');
        $this->confirmUninstall = $this->l('Do you really want to uninstall Fexa AI Connector?');
        // Requires PHP 8.1+ (php-mcp/server) — which in practice means PrestaShop
        // 8.1+ / 9.x. Older shops (1.7.x, PS 8.0 on PHP 7.x) cannot meet the PHP
        // floor, so we don't advertise compatibility we can't honour.
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => '9.99.99'];
        $this->adminControllers = [];

        // Defensive: the module constructor must NEVER throw. On PrestaShop 9
        // (Symfony 6) building the service container can fail (e.g. a module-lib
        // version mismatch). If it throws here, Module::getInstance() returns null
        // and PS9 core then fatals on `method_exists(null, 'getContent')`
        // (ModuleController::configureModuleAction) — bricking the whole
        // back-office. We degrade gracefully instead: the container is only used
        // lazily via getService(), which already handles a null container.
        // Without the vendor (PHP < 8.1, see the top of this file, or a build without vendor/) the
        // class does not exist: skip silently instead of logging an error on every module listing.
        if (null === $this->serviceContainer && PHP_VERSION_ID >= 80100 && class_exists(ServiceContainer::class)) {
            try {
                $this->serviceContainer = new ServiceContainer(
                    (string) $this->name,
                    $this->getLocalPath()
                );
            } catch (Throwable $e) {
                $this->serviceContainer = null;
                error_log('[fexa_ai_connector] ServiceContainer init failed (PS9?): ' . $e->getMessage());
            }
        }
    }

    public function install(): bool
    {
        // Refuse cleanly, BEFORE creating any table, hook or setting, when this edition cannot run
        // here (wrong zip, or PrestaShop 8.1/8.2 still on PHP 7.x). PrestaShop shows the last entry
        // of $this->_errors to the merchant.
        if (PHP_VERSION_ID < 80100 || version_compare(_PS_VERSION_, '8.1.0', '<')) {
            $this->_errors[] = $this->l('Cette édition demande PrestaShop 8.1+ et PHP 8.1+. Téléchargez l\'édition compatible : https://fexaai.com/connect')
                . ' ' . sprintf($this->l('(Votre boutique : PrestaShop %s, PHP %s.)'), _PS_VERSION_, PHP_VERSION);

            return false;
        }

        return $this->installDatabaseTables()
            && parent::install()
            && $this->registerHook($this->getHooksList())
            && Configuration::updateValue('FEXA_AI_SERVER_STARTED', true)
            && Configuration::updateValue('FEXA_AI_SERVER_FIRST_DISCOVERY_DONE', false)
            && Configuration::updateValue('FEXA_AI_SERVER_TOOLS_NEED_DISCOVER', true)
            && Configuration::updateValue('FEXA_AI_SERVER_LOGS_ENABLED', false)
            // Per-schema injection toggles. Safe defaults: FAQPage ON (themes never emit it),
            // Product & BreadcrumbList OFF (PrestaShop themes already emit these natively —
            // emitting them again would create duplicate JSON-LD nodes that can hurt SEO).
            && Configuration::updateValue('FEXA_AI_EMIT_FAQPAGE', '1')
            && Configuration::updateValue('FEXA_AI_EMIT_PRODUCT', '0')
            && Configuration::updateValue('FEXA_AI_EMIT_BREADCRUMB', '0')
            && $this->ensureApiKey();
    }

    public function uninstall(): bool
    {
        return $this->uninstallDatabaseTables()
            && parent::uninstall()
            && Configuration::deleteByName('FEXA_AI_SERVER_STARTED')
            && Configuration::deleteByName('FEXA_AI_SERVER_FIRST_DISCOVERY_DONE')
            && Configuration::deleteByName('FEXA_AI_SERVER_TOOLS_NEED_DISCOVER')
            && Configuration::deleteByName('FEXA_AI_SERVER_LOGS_ENABLED')
            && Configuration::deleteByName('FEXA_AI_EMIT_FAQPAGE')
            && Configuration::deleteByName('FEXA_AI_EMIT_PRODUCT')
            && Configuration::deleteByName('FEXA_AI_EMIT_BREADCRUMB')
            // A reinstall generates a new API key: the old "connected" status must not survive it.
            && Configuration::deleteByName('FEXA_AI_LAST_SEEN')
            && Configuration::deleteByName('FEXA_AI_API_KEY');
    }

    public function upgrade($version): bool
    {
        Configuration::updateValue('FEXA_AI_SERVER_FIRST_DISCOVERY_DONE', false);

        return true;
    }

    public function isMcpCompliant(): bool
    {
        return true;
    }

    public function getMultistoreCompatibility(): int
    {
        return (int) true;
    }

    const FEXA_APP_BASE_URL = 'https://fexaai.com';

    public function getContent()
    {
        // Rendered as legacy module content (no Symfony admin controller): works
        // identically on PrestaShop 8 / 9. PS 9 removed the controller base
        // class infrastructure used previously, which threw "has no container set".
        // Handle the structured-data toggle form (saved before rendering the page).
        $schemaSaved = false;
        if (Tools::isSubmit('submitFexaSchemas')) {
            Configuration::updateValue('FEXA_AI_EMIT_FAQPAGE', Tools::getValue('emit_faqpage') ? '1' : '0');
            Configuration::updateValue('FEXA_AI_EMIT_PRODUCT', Tools::getValue('emit_product') ? '1' : '0');
            Configuration::updateValue('FEXA_AI_EMIT_BREADCRUMB', Tools::getValue('emit_breadcrumb') ? '1' : '0');
            $schemaSaved = true;
        }

        // One-click assisted connection: send this shop's URL + API key to Fexa AI, which returns a
        // claim link (carrying the security code) the merchant follows to finish binding the shop.
        $fexaConnect = null;
        if (Tools::isSubmit('submitFexaConnect')) {
            $fexaConnect = $this->pairWithFexa();
        }

        // Closed loop: McpServer stamps FEXA_AI_LAST_SEEN whenever Fexa AI authenticates.
        $fexaConnectedLabel = $this->getConnectedLabel();

        $this->context->smarty->assign([
            'fexa_intro' => $this->l('Optimisez automatiquement votre boutique pour le SEO ET la recherche vocale (Google Assistant, Alexa, Siri) grâce à l\'IA : descriptions, méta, balises ALT, données structurées et fichier /llms.txt prêts pour les moteurs de réponse.'),
            'fexa_access' => $this->l('Accéder à Fexa AI'),
            'fexa_dashboard_url' => self::FEXA_APP_BASE_URL . '/dashboard',
            'fexa_connected' => ('' !== $fexaConnectedLabel),
            'fexa_connected_label' => $fexaConnectedLabel,
            'fexa_dashboard_btn' => $this->l('Ouvrir mon tableau de bord'),
            'fexa_feat_title' => $this->l('Ce que Fexa AI optimise pour vous'),
            'fexa_f1t' => $this->l('Recherche vocale (AEO)'),
            'fexa_f1d' => $this->l('Balisage Speakable + FAQ pour être lu à voix haute par les assistants vocaux.'),
            'fexa_f2t' => $this->l('Données structurées'),
            'fexa_f2d' => $this->l('JSON-LD Produit, FAQ et fil d\'Ariane injectés automatiquement (rich snippets Google).'),
            'fexa_f3t' => $this->l('SEO automatisé par IA'),
            'fexa_f3d' => $this->l('Titres, méta-descriptions, descriptions et balises ALT réécrits et optimisés.'),
            'fexa_f4t' => $this->l('Moteurs de réponse IA'),
            'fexa_f4d' => $this->l('Contenu prêt pour ChatGPT, Google SGE et les réponses générées par IA.'),
            'fexa_f5t' => $this->l('Fichier /llms.txt (nouveau)'),
            'fexa_f5d' => $this->l('Une carte de votre boutique lisible par les IA, générée depuis votre catalogue et servie automatiquement à la racine (/llms.txt).'),
            'fexa_connect_title' => $this->l('Connectez votre boutique en 1 clic'),
            'fexa_connect_intro' => $this->l('Connectez votre boutique en 1 clic : cliquez sur le bouton, puis confirmez sur Fexa AI. Aucune clé à copier.'),
            'fexa_connect_btn' => ('' !== $fexaConnectedLabel) ? $this->l('Connecter à un compte Fexa AI') : $this->l('Connecter à Fexa AI'),
            'fexa_connect_code_help' => $this->l('Cliquez sur « Ouvrir Fexa AI pour finaliser » : le code de sécurité est transmis automatiquement, vous n\'avez rien à recopier. Lien valable 15 minutes.'),
            'fexa_connect_finish' => $this->l('Ouvrir Fexa AI pour finaliser'),
            'fexa_connect_code_label' => $this->l('Code de sécurité (pour vérification) :'),
            'fexa_connect_code_warn' => $this->l('Ne collez ce code nulle part : il est déjà dans le lien.'),
            'fexa_connect_err' => (isset($fexaConnect['message']) ? (string) $fexaConnect['message'] : ''),
            'fexa_connect_retry' => $this->l('Réessayer'),
            'fexa_connect_code' => (isset($fexaConnect['code']) ? (string) $fexaConnect['code'] : ''),
            'fexa_connect_url' => (isset($fexaConnect['claimUrl']) ? (string) $fexaConnect['claimUrl'] : ''),
            'fexa_connect_error' => (isset($fexaConnect['error']) && $fexaConnect['error']),
            'fexa_key_advanced_label' => $this->l('Connexion manuelle (avancé) — clé API à 64 caractères'),
            'fexa_key_advanced_note' => $this->l('À utiliser seulement si la connexion en 1 clic ne fonctionne pas. La clé ci-dessous fait 64 caractères — ce n\'est PAS le code à 6 caractères.'),
            'fexa_key_help' => $this->l('Copiez cette clé (64 caractères) et collez-la dans le champ « Clé API » de votre tableau de bord Fexa AI.'),
            'fexa_copy' => $this->l('Copier la clé'),
            'fexa_api_key' => (string) Configuration::get('FEXA_AI_API_KEY'),
            'fexa_schema_title' => $this->l('Données structurées (JSON-LD)'),
            'fexa_schema_intro' => $this->l('Choisissez les schémas que Fexa injecte. Astuce : la plupart des thèmes PrestaShop émettent déjà Product et Fil d\'Ariane — les laisser désactivés évite les doublons qui peuvent nuire au SEO. FAQ est unique à Fexa, gardez-le activé.'),
            'fexa_lbl_faq' => $this->l('FAQ (FAQPage) — recommandé, unique à Fexa'),
            'fexa_lbl_product' => $this->l('Produit (Product) — à activer seulement si votre thème ne le fournit pas'),
            'fexa_lbl_breadcrumb' => $this->l('Fil d\'Ariane (BreadcrumbList) — à activer seulement si votre thème ne le fournit pas'),
            'fexa_save_lbl' => $this->l('Enregistrer'),
            'fexa_saved_lbl' => $this->l('Réglages enregistrés.'),
            'fexa_schema_saved' => $schemaSaved,
            'fexa_emit_faq' => $this->isSchemaEnabled('FAQPage'),
            'fexa_emit_product' => $this->isSchemaEnabled('Product'),
            'fexa_emit_breadcrumb' => $this->isSchemaEnabled('BreadcrumbList'),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /**
     * Start a one-click pairing with Fexa AI. Sends this shop's base URL + API key over a verified TLS
     * connection to the public pairing endpoint and returns ['code' => ..., 'claimUrl' => ...] on
     * success, or ['error' => <cause>, 'message' => <what to do>] on failure (the merchant can retry,
     * or fall back to the manual API-key block). The API key never appears in a URL or in a log — only
     * in the request body over HTTPS.
     */
    private function pairWithFexa()
    {
        $shopUrl = $this->getShopBaseUrl();
        if (!function_exists('curl_init')) {
            return $this->pairingFailure('curl_missing', 0, 0, $shopUrl);
        }
        $this->ensureApiKey();
        $apiKey = (string) Configuration::get('FEXA_AI_API_KEY');
        if ($apiKey === '' || $shopUrl === '') {
            return $this->pairingFailure('config', 0, 0, $shopUrl);
        }

        $fields = [
            'shopUrl' => $shopUrl,
            'apiKey' => $apiKey,
            'psVersion' => _PS_VERSION_,
            'moduleVersion' => $this->version,
            // The server caps it at 32 characters; some distribution builds report longer strings.
            'phpVersion' => substr(PHP_VERSION, 0, 32),
        ];
        $uiLang = $this->getEmployeeIsoCode();
        if ($uiLang !== '') {
            $fields['uiLang'] = $uiLang;
        }

        $ch = curl_init(self::FEXA_APP_BASE_URL . '/api/connect/pair/init');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($fields),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $errno = (int) curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $errno !== 0) {
            return $this->pairingFailure($this->curlFailureCause($errno), 0, $errno, $shopUrl);
        }
        $data = json_decode((string) $resp, true);
        if ($status !== 200) {
            $apiError = (is_array($data) && isset($data['error']) && is_string($data['error'])) ? $data['error'] : '';

            return $this->pairingFailure($this->httpFailureCause($status, $apiError), $status, 0, $shopUrl);
        }
        if (!is_array($data) || empty($data['ok']) || empty($data['code']) || empty($data['claimUrl'])) {
            return $this->pairingFailure('bad_response', $status, 0, $shopUrl);
        }

        return ['code' => (string) $data['code'], 'claimUrl' => (string) $data['claimUrl']];
    }

    /**
     * Public base URL of this shop WITH its sub-folder (physical + virtual URI) and no trailing slash,
     * e.g. https://example.com/boutique — the address Fexa AI will call. Arguments are explicit: the
     * default of $auto_secure_mode differs between cores (false on 1.7.x, true on 8.x / 9.x).
     */
    private function getShopBaseUrl(): string
    {
        $shop = $this->context->shop;
        $url = $shop->getBaseURL(true, true);
        if (!$url) {
            // No domain set on the shop object: previous rule (PS_SSL_ENABLED) plus the sub-folder.
            $url = Tools::getShopDomainSsl(true) . $shop->getBaseURI();
        }

        return rtrim((string) $url, '/');
    }

    /** ISO 639-1 code of the logged-in employee's language ('' when unknown — the field is optional). */
    private function getEmployeeIsoCode(): string
    {
        if (!isset($this->context->employee->id_lang)) {
            return '';
        }
        $iso = strtolower((string) Language::getIsoById((int) $this->context->employee->id_lang));

        return preg_match('/^[a-z]{2}$/', $iso) ? $iso : '';
    }

    /** Failure cause of a cURL error (numbers rather than CURLE_* constants, not all defined on every PHP). */
    private function curlFailureCause(int $errno): string
    {
        if ($errno === 6) { // CURLE_COULDNT_RESOLVE_HOST
            return 'dns';
        }
        if ($errno === 7) { // CURLE_COULDNT_CONNECT
            return 'refused';
        }
        if ($errno === 28) { // CURLE_OPERATION_TIMEDOUT
            return 'timeout';
        }
        // SSL/TLS handshake, certificate and CA bundle errors.
        if (in_array($errno, [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91], true)) {
            return 'ssl';
        }

        return 'network';
    }

    /** Failure cause of a non-200 answer of /api/connect/pair/init. */
    private function httpFailureCause(int $status, string $apiError): string
    {
        if ($status === 429) {
            return 'rate_limited';
        }
        if ($status === 400) {
            return in_array($apiError, ['invalid_url', 'blocked_url'], true) ? 'unreachable_url' : 'invalid_request';
        }
        if ($status === 404) {
            return 'disabled';
        }

        return $status >= 500 ? 'server' : 'unexpected';
    }

    /**
     * Precise, actionable message for a failed pairing attempt, plus a trace in the PrestaShop logs
     * (Advanced Parameters > Logs). The log carries the cause, HTTP status, cURL error number, shop URL
     * and versions only — never the API key, the security code or the claim link.
     */
    private function pairingFailure(string $cause, int $httpStatus, int $curlErrno, string $shopUrl): array
    {
        switch ($cause) {
            case 'curl_missing':
                $message = $this->l('L\'extension PHP cURL n\'est pas activée sur votre serveur : le module ne peut pas contacter Fexa AI. Demandez à votre hébergeur d\'activer l\'extension « curl » de PHP, ou utilisez la connexion manuelle ci-dessous.');
                break;
            case 'config':
                $message = $this->l('Le module n\'a pas pu déterminer l\'adresse de votre boutique ou préparer sa clé API. Vérifiez l\'URL de votre boutique (Paramètres de la boutique › Trafic et SEO), puis réessayez.');
                break;
            case 'dns':
                $message = $this->l('Votre serveur n\'arrive pas à trouver l\'adresse de Fexa AI (échec de la résolution DNS de fexaai.com). Demandez à votre hébergeur de vérifier la configuration DNS du serveur, puis réessayez. En attendant, la connexion manuelle ci-dessous fonctionne.');
                break;
            case 'refused':
                $message = $this->l('Votre serveur n\'a pas pu se connecter à Fexa AI (connexion refusée ou bloquée vers fexaai.com). Un pare-feu bloque probablement les connexions sortantes : demandez à votre hébergeur d\'autoriser les connexions HTTPS sortantes (port 443) vers fexaai.com, puis réessayez. En attendant, la connexion manuelle ci-dessous fonctionne.');
                break;
            case 'timeout':
                $message = $this->l('Fexa AI n\'a pas répondu à temps (délai de 15 secondes dépassé). Réessayez dans quelques instants. Si cela se reproduit, un pare-feu ou un proxy filtre peut-être les connexions sortantes de votre serveur vers fexaai.com : signalez-le à votre hébergeur, ou utilisez la connexion manuelle ci-dessous.');
                break;
            case 'ssl':
                $message = $this->l('La connexion sécurisée (SSL) vers fexaai.com a échoué : votre serveur n\'a pas pu vérifier le certificat (certificats racines absents ou périmés, ou horloge du serveur déréglée). Demandez à votre hébergeur de mettre à jour les certificats racines du serveur (paquet ca-certificates ou réglage curl.cainfo de PHP), puis réessayez. En attendant, la connexion manuelle ci-dessous fonctionne.');
                break;
            case 'network':
                $message = sprintf($this->l('La communication entre votre serveur et Fexa AI a échoué (erreur réseau cURL n° %d). Réessayez dans quelques instants ; si cela se reproduit, contactez votre hébergeur ou utilisez la connexion manuelle ci-dessous.'), $curlErrno);
                break;
            case 'rate_limited':
                $message = $this->l('Trop de tentatives de connexion en peu de temps. Patientez une dizaine de minutes, puis cliquez sur « Réessayer » (ou utilisez la connexion manuelle ci-dessous).');
                break;
            case 'unreachable_url':
                $message = sprintf($this->l('L\'adresse de votre boutique n\'est pas accessible depuis Internet (adresse envoyée : %s). Fexa AI ne peut connecter qu\'une boutique en ligne : une boutique installée en local (localhost, adresse IP privée ou réseau interne) ne peut pas être connectée. Vérifiez l\'URL de votre boutique (Paramètres de la boutique › Trafic et SEO), puis réessayez.'), $shopUrl);
                break;
            case 'invalid_request':
                $message = $this->l('Fexa AI a refusé la demande de connexion (données invalides). Téléchargez la dernière version du module sur https://fexaai.com/connect, ou utilisez la connexion manuelle ci-dessous.');
                break;
            case 'disabled':
                $message = $this->l('La connexion automatique est momentanément désactivée chez Fexa AI. Utilisez la connexion manuelle ci-dessous (clé API à 64 caractères), ou réessayez plus tard.');
                break;
            case 'server':
                $message = sprintf($this->l('Fexa AI rencontre un problème temporaire (erreur serveur %d). Réessayez dans quelques minutes ; si cela persiste, utilisez la connexion manuelle ci-dessous.'), $httpStatus);
                break;
            case 'unexpected':
                $message = sprintf($this->l('Réponse inattendue de Fexa AI (code HTTP %d). Réessayez dans quelques instants ; si cela persiste, utilisez la connexion manuelle ci-dessous.'), $httpStatus);
                break;
            default: // bad_response
                $message = $this->l('Réponse inattendue de Fexa AI. Réessayez dans quelques instants ; si cela persiste, utilisez la connexion manuelle ci-dessous.');
        }

        try {
            PrestaShopLogger::addLog(
                'Fexa AI Connector : échec de la connexion 1-clic (cause=' . $cause
                . ', http=' . $httpStatus . ', curl_errno=' . $curlErrno . ', boutique=' . $shopUrl
                . ', module=' . $this->version . ', ps=' . _PS_VERSION_ . ', php=' . PHP_VERSION . ')',
                2,
                $httpStatus > 0 ? $httpStatus : $curlErrno,
                'Module',
                (int) $this->id,
                true
            );
        } catch (Throwable $e) {
            // Logging must never turn a connection failure into a fatal error.
        }

        return ['error' => $cause, 'message' => $message];
    }

    /**
     * "Boutique connectée à Fexa AI — dernier échange il y a X min/h/j" when Fexa AI authenticated on
     * this shop's MCP endpoint within the last 30 days (FEXA_AI_LAST_SEEN, stamped by the McpServer
     * controller at most once an hour), '' otherwise.
     */
    private function getConnectedLabel(): string
    {
        $lastSeen = (int) Configuration::getGlobalValue('FEXA_AI_LAST_SEEN');
        if ($lastSeen <= 0) {
            return '';
        }
        $elapsed = max(0, time() - $lastSeen);
        if ($elapsed >= 30 * 86400) {
            return '';
        }
        if ($elapsed < 3600) {
            return sprintf($this->l('Boutique connectée à Fexa AI — dernier échange il y a %d min'), max(1, (int) floor($elapsed / 60)));
        }
        if ($elapsed < 86400) {
            return sprintf($this->l('Boutique connectée à Fexa AI — dernier échange il y a %d h'), (int) floor($elapsed / 3600));
        }

        return sprintf($this->l('Boutique connectée à Fexa AI — dernier échange il y a %d j'), (int) floor($elapsed / 86400));
    }

    public static function getConfig(): array
    {
        return [];
    }

    public function ensureApiKey(): bool
    {
        if (!Configuration::get('FEXA_AI_API_KEY')) {
            return Configuration::updateValue('FEXA_AI_API_KEY', bin2hex(random_bytes(32)));
        }

        return true;
    }

    public function installDatabaseTables(): bool
    {
        $dbInstallFile = __DIR__ . '/sql/install.sql';

        if (!file_exists($dbInstallFile)) {
            return false;
        }

        $sql = (string) Tools::file_get_contents($dbInstallFile);

        if (empty($sql)) {
            return false;
        }

        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);
        $sql = preg_split("/;\s*[\r\n]*/", $sql);

        $success = true;

        if (!empty($sql)) {
            foreach ($sql as $query) {
                $query = preg_replace('/--.*$/m', '', $query);
                $query = preg_replace('/#.*$/m', '', $query);
                $query = preg_replace('/\/\*.*?\*\//s', '', $query);
                $query = trim($query);
                if (empty($query)) {
                    continue;
                }
                if (!Db::getInstance()->execute($query)) {
                    $success = false;
                    break;
                }
            }
        }

        return $success;
    }

    public function uninstallDatabaseTables(): bool
    {
        $dbUninstallFile = __DIR__ . '/sql/uninstall.sql';

        if (!file_exists($dbUninstallFile)) {
            return false;
        }

        $sql = (string) Tools::file_get_contents($dbUninstallFile);

        $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);
        $sql = preg_split("/;\s*[\r\n]*/", $sql);

        $success = true;

        if (!empty($sql)) {
            foreach ($sql as $query) {
                $query = trim($query);
                if (empty($query)) {
                    continue;
                }
                if (!Db::getInstance()->execute($query)) {
                    $success = false;
                    break;
                }
            }
        }

        return $success;
    }

    public function tableExist(string $tableName): bool
    {
        $table = _DB_PREFIX_ . $tableName;
        $query = 'SHOW TABLES LIKE \'' . $table . '\'';

        return (bool) Db::getInstance()->executeS($query);
    }

    public function getService($serviceName)
    {
        try {
            return $this->serviceContainer->getService($serviceName);
        } catch (Throwable $e) {
            // Don't fail hard, but leave a trace: a silent null here surfaces downstream
            // as a confusing "service is not available" 500 with no cause in the logs.
            error_log('[fexa_ai_connector] getService("' . $serviceName . '") failed: '
                . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }

        if (version_compare(_PS_VERSION_, '8.0.0', '>=')) {
            $container = SymfonyContainer::getInstance();
            if (null !== $container) {
                $shortId = 'fexa_ai_connector.' . $serviceName;
                if ($container->has($shortId)) {
                    return $container->get($shortId);
                }
                if ($container->has($serviceName)) {
                    return $container->get($serviceName);
                }
            }
        }

        return null;
    }

    public function getHooksList(): array
    {
        return [
            'moduleRoutes',
            'displayHeader',
        ];
    }

    public function hookModuleRoutes(): array
    {
        return [
            'fexa_ai_connector-mcp-server' => [
                'controller' => 'McpServer',
                'rule' => 'mcp',
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => $this->name,
                ],
            ],
            // Serve the shop's machine-readable AEO map at the domain root.
            'fexa_ai_connector-llms-txt' => [
                'controller' => 'llms',
                'rule' => 'llms.txt',
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => $this->name,
                ],
            ],
        ];
    }

    /**
     * Inject AI-generated structured data (JSON-LD) into the <head> of the
     * current product / category / CMS page. The payload is stored by the
     * set_structured_data MCP tool — never in the (sanitised) description field.
     */
    public function hookDisplayHeader($params): string
    {
        $controller = isset($this->context->controller->php_self) ? $this->context->controller->php_self : '';
        $idParam = [
            'product' => 'id_product',
            'category' => 'id_category',
            'cms' => 'id_cms',
        ];

        if (!isset($idParam[$controller])) {
            return '';
        }

        $entityId = (int) Tools::getValue($idParam[$controller]);
        if ($entityId <= 0) {
            return '';
        }

        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;

        $rows = Db::getInstance()->executeS(
            'SELECT `jsonld`, `schema_type` FROM `' . _DB_PREFIX_ . 'fexa_ai_structured_data` '
            . "WHERE entity_type='" . pSQL($controller) . "' AND entity_id=" . $entityId
            . ' AND is_active=1 AND (id_lang=' . $idLang . ' OR id_lang=0) '
            . 'AND (id_shop=' . $idShop . ' OR id_shop=0)'
        );

        if (!is_array($rows) || 0 === count($rows)) {
            return '';
        }

        // JSON-LD is rendered through a Smarty template (so the module ships no HTML in PHP).
        // The payload is passed through the `fexajsonld` modifier (views/smarty-plugins/), which
        // neutralises the only breakout vector — a premature closing sequence — while keeping the
        // JSON valid. HTML-escaping is NOT used: a ld+json script's content is raw text the browser
        // never HTML-decodes, so entity-encoding would corrupt it for crawlers. The same sanitising
        // is also applied here in PHP as a defence-in-depth safety net (the modifier is idempotent).
        $blocks = [];
        foreach ($rows as $row) {
            // Skip schema types the merchant disabled (e.g. Product / BreadcrumbList already
            // emitted natively by the theme) to avoid duplicate JSON-LD nodes that hurt SEO.
            if (!$this->isSchemaEnabled((string) $row['schema_type'])) {
                continue;
            }
            $blocks[] = str_replace('</', '<\\/', (string) $row['jsonld']);
        }

        if (0 === count($blocks)) {
            return '';
        }

        try {
            $this->context->smarty->addPluginsDir($this->local_path . 'views/smarty-plugins/');
            $this->context->smarty->assign('fexa_jsonld_blocks', $blocks);

            return $this->display(__FILE__, 'views/templates/hook/structured_data.tpl');
        } catch (Throwable $e) {
            // Fail safe: never break the page head if template/modifier rendering fails.
            return '';
        }
    }

    /**
     * Whether a given JSON-LD schema_type should be injected, per the module config.
     * Safe defaults when never configured (fresh install or pre-toggle upgrade):
     * FAQPage ON (themes never provide it — pure value-add), Product & BreadcrumbList OFF
     * (PrestaShop themes already emit these natively — re-emitting duplicates the node).
     * Unknown types (e.g. SpeakableSpecification) are always injected.
     */
    private function isSchemaEnabled(string $schemaType): bool
    {
        $map = [
            'FAQPage' => ['FEXA_AI_EMIT_FAQPAGE', '1'],
            'Product' => ['FEXA_AI_EMIT_PRODUCT', '0'],
            'BreadcrumbList' => ['FEXA_AI_EMIT_BREADCRUMB', '0'],
        ];
        if (!isset($map[$schemaType])) {
            return true;
        }
        list($key, $default) = $map[$schemaType];
        $val = Configuration::get($key);
        if ('' === (string) $val) {
            return '1' === $default;
        }

        return (bool) (int) $val;
    }
}
