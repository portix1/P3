<?php
declare(strict_types=1);

namespace Portix\Core;

use Portix\Configuration\SiteConfiguration;
use Portix\Http\Request;
use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Observability\EventLogger;
use Portix\Repository\RepositoryRegistry;
use Portix\Seo\PageMetadata;
use Portix\Seo\PublicUrl;
use Portix\Seo\SitemapGenerator;
use Throwable;

final class Application
{
    private ?RepositoryRegistry $repositories = null;
    private bool $migrated = false;
    private string $requestId;

    public function __construct(
        private readonly string $root,
        private readonly Request $request,
        private readonly SiteConfiguration $configuration,
        private readonly Database $database
    ) {
        $this->requestId = bin2hex(random_bytes(8));
    }

    public function run(): void
    {
        try {
            \PortixSecurity::sendHeaders();
            header('X-Request-Id: ' . $this->requestId);
            if (!$this->configuration->isInstalled()) {
                header('Location: ' . $this->request->basePath() . '/install.php');
                return;
            }

            $redirect = PublicUrl::redirectLocation(
                (string) $this->configuration->get('site_url', ''),
                $this->request
            );
            if ($redirect !== null) {
                http_response_code(in_array($this->request->method(), ['GET', 'HEAD'], true) ? 301 : 308);
                header('Location: ' . $redirect);
                header('Cache-Control: no-store');
                return;
            }

            $this->migrate();
            \Portix\Media\MediaBridge::configure($this->database->connection(), $this->root, !in_array($this->request->method(), ['GET', 'HEAD'], true));
            \PortixSecurity::configureRateLimiter($this->database->connection());
            $repositories = $this->repositories();
            $modules = $repositories->modules()->allOrdered();
            // 1.5.9 : l'heure du site, puis les contenus programmés qui doivent paraître, avant les flux
            // et le plan du site. IndexNow est branché avant pour recevoir leur annonce.
            \Portix\Support\SiteTime::configure((string) $this->configuration->get('timezone', ''));
            \Portix\Seo\IndexNow::register(
                $this->root,
                $this->configuration,
                $this->database->connection(),
                PublicUrl::resolve((string) $this->configuration->get('site_url', ''), $this->request),
                str_starts_with(strtolower($this->request->routeName()), 'admin')
            );
            $enabledPrefixes = [];
            foreach ($modules as $module) {
                if (!empty($module['enabled'])) {
                    $enabledPrefixes[] = strtolower((string) $module['prefix']);
                }
            }
            (new \Portix\Content\ScheduledPublication($this->database->connection()))->run(
                in_array('articles', $enabledPrefixes, true),
                in_array('news', $enabledPrefixes, true)
            );
            if ((new \Portix\Seo\DiscoveryFiles($this->root, $this->database->connection()))->respond($this->request, $this->configuration, $repositories, $modules)) {
                return;
            }
            if ($this->respondToCrawlerFiles($repositories, $modules)) {
                return;
            }
            $homeTarget = Request::normalizeHomePageTarget((string) $this->configuration->get('defaultpage', ''));
            $routeName = strtolower($this->request->routeName());
            if ($this->request->isLegacyHome()
                || (!$this->request->isFrontPage() && $homeTarget !== null && $routeName === strtolower($homeTarget))) {
                http_response_code(301);
                header('Location: ' . ($this->request->basePath() !== '' ? $this->request->basePath() : '') . '/');
                return;
            }

            $this->render($repositories, $modules);
        } catch (Throwable $error) {
            $this->renderFailure($error);
        }
    }

    public function migrate(): void
    {
        if ($this->migrated) {
            return;
        }
        (new Migrator($this->database))->migrate();
        // Register only the newly bundled media module; preserve existing module settings.
        $mediaDirectory = $this->root . '/var/modules/media';
        if (is_file($mediaDirectory . '/desc.xml') && is_file($mediaDirectory . '/config.php')) {
            $modules = new \Portix\Repository\ModuleRepository($this->database->connection());
            if ($modules->findByPrefix('media') === null) {
                $manifest = \Portix\Module\ModuleManifest::fromXml($mediaDirectory . '/desc.xml', 'media');
                $this->database->transaction(function () use ($mediaDirectory, $manifest, $modules): void {
                    (new \Portix\Module\ModuleSchemaInstaller($this->database))->install('media', $mediaDirectory . '/database');
                    $modules->synchronizeDefinition($manifest);
                });
            }
        }
        // Applique à chaque module déjà installé (livré avec le moteur ou tiers) les colonnes ou
        // tables que son desc.csv déclare aujourd'hui, sans jamais installer un module qui ne l'est
        // pas encore : un desc.csv modifié n'est sinon relu qu'à l'installation du module, jamais à
        // une mise à jour du moteur (défaut généralisé constaté le 3 décembre 2026, après le
        // correctif ponctuel de la 1.1.1 limité à Articles). Gratuit tant que la version du moteur
        // installée n'a pas changé depuis le dernier rattrapage.
        $engineVersion = trim((string) @file_get_contents($this->root . '/VERSION'));
        (new \Portix\Module\BundledModuleSynchronizer($this->root, $this->database))
            ->synchronizeIfNeeded($engineVersion);
        $this->migrated = true;
    }

    public function repositories(): RepositoryRegistry
    {
        $this->migrate();
        return $this->repositories ??= new RepositoryRegistry($this->database);
    }

    public function root(): string { return $this->root; }
    public function request(): Request { return $this->request; }
    public function configuration(): SiteConfiguration { return $this->configuration; }
    public function database(): Database { return $this->database; }

    /** @param list<array<string, mixed>> $modules */
    private function render(RepositoryRegistry $repositories, array $modules): void
    {
        if (!defined('PROFILING')) {
            define('PROFILING', false);
        }
        if (!defined('DEBUG')) {
            define('DEBUG', (bool) $this->configuration->get('debug', false));
        }

        $CONFIG = $this->configuration->all();
        $_LANG = ['TEMPLATE_PATH' => (string) $CONFIG['template']];
        $Isadmin = false;
        $modulePrefixes = array_map(
            static fn (array $module): string => (string) $module['prefix'],
            array_values(array_filter(
                $modules,
                static fn (array $module): bool => !empty($module['enabled'])
            ))
        );
        $requestedArguments = $this->request->routeArguments(
            (string) $CONFIG['defaultpage'],
            $modulePrefixes
        );
        $routeName = $this->request->routeName();
        $firstArgument = (string) ($requestedArguments[0] ?? '');
        $knownStandaloneRoutes = ['disconnect', 'login', 'personnal', 'forgot-password', 'reset-password', 'invitation'];
        // 1.6.4 : un contenu déjà publié à cette adresse passe avant un module facultatif dont le préfixe la commence.
        if (count($requestedArguments) > 1 && strcasecmp($firstArgument, 'Admin') !== 0
            && !\Portix\Module\ModuleManifest::isBundled($firstArgument)
            && \Portix\Module\AddressConflicts::publishedTitle(
                $this->database->connection(),
                $routeName,
                in_array('articles', array_map('strtolower', $modulePrefixes), true),
                in_array('news', array_map('strtolower', $modulePrefixes), true)
            ) !== null) {
            $requestedArguments = [$routeName];
            $firstArgument = $routeName;
        }
        if (count($requestedArguments) === 1
            && !in_array(strtolower($firstArgument), array_map('strtolower', $modulePrefixes), true)
            && !in_array(strtolower($firstArgument), $knownStandaloneRoutes, true)
            && strcasecmp($firstArgument, 'Admin') !== 0) {
            // Un module désactivé ne sert plus ses pages : sans module Actualités actif, aucun slug n'est résolu comme actualité.
            $newsActive = in_array('news', array_map('strtolower', $modulePrefixes), true);
            $news = $newsActive ? $repositories->news()->findPublishedBySlug($firstArgument) : null;
            if ($news !== null) {
                $requestedArguments = ['news', 'slug', $firstArgument];
            } else {
                $moduleRoute = (new \Portix\Module\PublicRouteResolver(
                    $this->root,
                    $this->database->connection()
                ))->resolve($firstArgument, $modules);
                $requestedArguments = $moduleRoute ?? ['__not_found'];
            }
        }
        $requestedRoute = isset($requestedArguments[0])
            ? (string) $requestedArguments[0]
            : (string) $CONFIG['defaultpage'];
        $isAdministrationRequest = $requestedRoute === 'Admin';
        $privateResponse = $isAdministrationRequest || session_status() === PHP_SESSION_ACTIVE
            || in_array(strtolower($requestedRoute), ['login', 'personnal', 'forgot-password', 'reset-password', 'invitation', 'disconnect'], true);
        if (!headers_sent()) {
            header('Vary: Cookie', false);
            if ($privateResponse) { header('Cache-Control: private, no-store, max-age=0'); }
            if (in_array(strtolower($requestedRoute), ['reset-password', 'invitation'], true)) { header('Referrer-Policy: no-referrer'); }
        }
        // 1.5.9 : essai d'un thème, pour l'administrateur qui l'a demandé. Copie locale : rien n'est écrit.
        $themePreview = null;
        if (!$isAdministrationRequest && session_status() === PHP_SESSION_ACTIVE && isset($_SESSION[\Portix\Theme\ThemePreview::KEY])) {
            $themePreview = \Portix\Theme\ThemePreview::current(
                $this->root,
                trim((string) file_get_contents($this->root . '/VERSION')),
                $repositories->users()->find(trim((string) ($_SESSION['user_nick'] ?? '')))
            );
            if ($themePreview !== null) {
                $CONFIG['template'] = $themePreview;
                $_LANG['TEMPLATE_PATH'] = $themePreview;
                $privateResponse = true;
                if (!headers_sent()) { header('Cache-Control: private, no-store, max-age=0'); }
            }
        }
        // 1.7.0 : aperçu de l'éditeur de thème, seul affichage autorisé dans un cadre.
        $editorPreview = null;
        if (!$isAdministrationRequest && session_status() === PHP_SESSION_ACTIVE && isset($_GET['p3_editor'])) {
            $editorPreview = \Portix\Theme\ThemeEditorPreview::current(
                $_GET['p3_editor'],
                $this->request->method(),
                $repositories->users()->find(trim((string) ($_SESSION['user_nick'] ?? '')))
            );
            if ($editorPreview !== null && is_file($this->root . '/var/templates/' . basename($editorPreview) . '/index.tpl')) {
                $CONFIG['template'] = $editorPreview;
                $_LANG['TEMPLATE_PATH'] = $editorPreview;
                $themePreview = null;
                $privateResponse = true;
                \PortixSecurity::allowSameOriginFrame(true);
                if (!headers_sent()) { header('Cache-Control: private, no-store, max-age=0'); }
            } else {
                $editorPreview = null;
            }
        }
        // 1.7.0 : version personnelle du thème affiché (réglages et textes).
        $themeVersion = null;
        if (!$isAdministrationRequest) {
            $themeVersion = \Portix\Theme\ThemeVersion::load(
                $this->root,
                basename((string) $CONFIG['template']),
                $this->database->connection(),
                ($editorPreview !== null && ($_GET['p3_before'] ?? '') !== '1') || ($themePreview !== null && !empty($_SESSION[\Portix\Theme\ThemePreview::DRAFT_KEY]))
            );
        }
        \Portix\Support\Translator::override($themeVersion?->p3Texts() ?? []);
        $templateFile = $isAdministrationRequest
            ? './var/admin/index.tpl'
            : './var/templates/' . basename((string) $CONFIG['template']) . '/index.tpl';
        $template = new \Portix\View\Template($templateFile);
        $template->set('media_enabled', \Portix\Media\MediaBridge::active() ? '1' : '0');
        $template->set('title', $CONFIG['title']);
        $template->set('site_home', 'accueil');
        $template->set('base_url', $this->request->basePath());
        $template->set('language_code', basename((string) $CONFIG['lang']));
        $template->set('csrf_token', \PortixSecurity::csrfToken());
        $template->set(
            'asset_version',
            $this->assetVersion(basename((string) $CONFIG['template']))
        );
        $template->set(
            'portix_version',
            is_file($this->root . '/VERSION')
                ? trim((string) file_get_contents($this->root . '/VERSION'))
                : ''
        );

        $defaultSocialImage = trim((string) ($CONFIG['seo_default_image'] ?? ''));
        if ($defaultSocialImage === ''
            && in_array((string) ($CONFIG['template'] ?? ''), ['univers-guitare', 'univers-guitare2'], true)
            && is_file($this->root . '/var/templates/univers-guitare/assets/guitar-fretboard-header-0703.webp')) {
            $defaultSocialImage = 'var/templates/univers-guitare/assets/guitar-fretboard-header-0703.webp';
        }
        $pageMetadata = new PageMetadata(
            (string) $CONFIG['title'],
            (string) ($CONFIG['site_description'] ?? ''),
            PublicUrl::resolve((string) ($CONFIG['site_url'] ?? ''), $this->request),
            (string) ($CONFIG['seo_default_author'] ?? ''),
            (string) ($CONFIG['seo_publisher_name'] ?? ''),
            (string) ($CONFIG['seo_publisher_logo'] ?? ''),
            $defaultSocialImage,
            (string) ($CONFIG['seo_x_account'] ?? ''),
            (string) ($CONFIG['lang'] ?? ''),
            $this->root
        );

        $request = $this->request;
        $requestId = $this->requestId;
        $configuration = $this->configuration;
        $database = $this->database;
        require $this->root . '/includes/engine.php';
        if ($themeVersion !== null) {
            foreach ($themeVersion->templateValues() + $themeVersion->p3Texts() as $name => $value) {
                $template->set($name, $value);
            }
        }
        if (!$isAdministrationRequest && $this->request->isFrontPage() && (int) http_response_code() < 400) {
            $pageMetadata->configureHomePage(
                (string) ($CONFIG['seo_home_title'] ?? ''),
                (string) ($CONFIG['seo_home_description'] ?? '')
            );
        }
        if (!$isAdministrationRequest
            && isset($breadcrumbTrail)
            && $breadcrumbTrail instanceof \Portix\Navigation\BreadcrumbTrail) {
            $breadcrumbTrail->apply(
                $template,
                $pageMetadata,
                $this->request->basePath(),
                $this->request->isFrontPage(),
                isset($translator) && $translator instanceof \Portix\Support\Translator
                    ? $translator->text('ui_breadcrumb', 'Breadcrumb')
                    : 'Breadcrumb'
            );
        }
        if (!$isAdministrationRequest && !str_contains($pageMetadata->robots(), 'noindex') && !headers_sent()) {
            header('Link: ' . \Portix\Seo\DiscoveryFiles::links(PublicUrl::resolve((string) $this->configuration->get('site_url', ''), $this->request)), false);
        }
        $template->set('document_title', $pageMetadata->documentTitle());
        $template->set('meta_description', $pageMetadata->description());
        $template->set('meta_has_description', $pageMetadata->description() !== '' ? '1' : '0');
        $template->set('meta_canonical', $pageMetadata->canonicalUrl());
        $template->set('meta_has_canonical', $pageMetadata->canonicalUrl() !== '' ? '1' : '0');
        $template->set('meta_og_type', $pageMetadata->type());
        $template->set('meta_image', $pageMetadata->imageUrl());
        $template->set('meta_has_image', $pageMetadata->imageUrl() !== '' ? '1' : '0');
        $template->set('meta_robots', $pageMetadata->robots());
        $socialTags = $pageMetadata->socialTags();
        $template->set('meta_social_extra', \Portix\View\Html::trusted($socialTags));
        $template->set('meta_has_social_extra', $socialTags !== '' ? '1' : '0');
        $template->set('meta_json_ld', \Portix\View\Html::trusted($pageMetadata->jsonLd()));
        $template->set('meta_has_json_ld', $pageMetadata->jsonLd() !== '' ? '1' : '0');
        if (!$isAdministrationRequest) {
            // Les métadonnées de la page sont définitives : les modules qui déclarent un
            // point d'accroche (PublicPageHook) peuvent s'appuyer sur l'URL canonique, le titre,
            // l'image et la consigne d'indexation sans les recalculer.
            $this->runPublicPageHooks($modules, [
                'template' => $template,
                'pageMetadata' => $pageMetadata,
                'CONFIG' => $CONFIG,
                '_LANG' => $_LANG,
                'database' => $database,
                'request' => $request,
                'route' => $route,
                'argument' => $argument,
                'user' => $user ?? null,
            ]);
        }
        if (!headers_sent()) {
            if ($privateResponse || !empty($isAuthenticated) || session_status() === PHP_SESSION_ACTIVE) {
                header('Cache-Control: private, no-store, max-age=0');
            } elseif (!$this->hasResponseHeader('Cache-Control')) {
                if (in_array($this->request->method(), ['GET', 'HEAD'], true)) {
                    header('Cache-Control: public, max-age=300, must-revalidate');
                } else {
                    header('Cache-Control: no-store');
                }
            }
        }
        if (!headers_sent()) { header('Content-Type: text/html; charset=UTF-8'); }
        $html = $template->render();
        if (!$isAdministrationRequest) {
            $html = \Portix\Seo\PageMetadata::withSocialTags($html, (string) @file_get_contents($templateFile), $socialTags);
            $html = \Portix\View\ImageZoom::inject(
                $html,
                (bool) ($CONFIG['image_zoom'] ?? true),
                $translator,
                (string) $template->get('portix_version', '')
            );
            if ($themePreview !== null) {
                $previewEntry = (new \Portix\Theme\ThemeCatalog($this->root, (string) $template->get('portix_version', '')))->inspect($themePreview, false);
                $html = \Portix\Theme\ThemePreview::banner($html, (string) $previewEntry['name'], \PortixSecurity::csrfToken(), $translator,
                    empty($_SESSION[\Portix\Theme\ThemePreview::DRAFT_KEY]) ? null : $themePreview);
            }
        }
        if ($themeVersion !== null) {
            $html = $themeVersion->apply($html, $this->request->basePath());
        }
        if ($editorPreview !== null) {
            $html = (string) preg_replace('~<head\b[^>]*>~i', '$0<meta name="robots" content="noindex, nofollow">', $html, 1);
            $agent = '<script src="var/admin/theme-editor-agent.js?v=' . rawurlencode((string) $template->get('portix_version', '')) . '"></script>';
            $html = str_ireplace('</body>', $agent . '</body>', $html);
        }
        if ($isAdministrationRequest) {
            $html = \Portix\Navigation\AdminNavigation::withPageHeading($html, (string) $template->get('ux_page_heading', ''));
        }
        echo \Portix\Media\MediaBridge::versionHtml($html);
    }

    /**
     * Run the PublicPageHook file declared by each enabled module, after the page metadata
     * is final and before the template is rendered. A failing hook never breaks the page.
     *
     * @param list<array<string, mixed>> $modules
     * @param array<string, mixed> $context
     */
    private function runPublicPageHooks(array $modules, array $context): void
    {
        foreach ($modules as $module) {
            if (empty($module['enabled'])) {
                continue;
            }
            $path = basename((string) $module['path']);
            $directory = $this->root . '/var/modules/' . $path;
            try {
                if (!is_file($directory . '/desc.xml')) {
                    continue;
                }
                $manifest = \Portix\Module\ModuleManifest::fromXml($directory . '/desc.xml', $path);
                $hookName = (string) $manifest['public_page_hook'];
                if ($hookName === '') {
                    continue;
                }
                $hookFile = $directory . '/' . $hookName;
                if (!is_file($hookFile) || is_link($hookFile)) {
                    continue;
                }
                $language = basename((string) ($context['CONFIG']['lang'] ?? 'fr'));
                $defaultLanguage = basename((string) $manifest['default_language']);
                (static function (string $__hook, string $__directory, string $__language, string $__default, array $__context, array $__manifest): void {
                    $_LANG = $__context['_LANG'];
                    foreach ([$__language, $__default] as $__code) {
                        $__langFile = $__directory . '/lang/' . $__code . '.php';
                        if (is_file($__langFile) && !is_link($__langFile)) {
                            include $__langFile;
                            break;
                        }
                    }
                    $translator = new \Portix\Support\Translator($_LANG);
                    $moduleManifest = $__manifest;
                    $moduleDirectory = $__directory;
                    unset($__context['_LANG']);
                    extract($__context, EXTR_SKIP);
                    include $__hook;
                })($hookFile, $directory, $language, $defaultLanguage, $context, $manifest);
            } catch (\Throwable $error) {
                error_log('PublicPageHook ' . $path . ' : ' . $error->getMessage());
            }
        }
    }

    private function hasResponseHeader(string $name): bool
    {
        $prefix = strtolower($name) . ':';
        foreach (headers_list() as $header) {
            if (str_starts_with(strtolower($header), $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function assetVersion(string $theme): string
    {
        $files = [
            $this->root . '/VERSION',
            $this->root . '/var/templates/' . $theme . '/style.min.css',
            $this->root . '/var/editor/portix-editor.js',
            $this->root . '/var/editor/portix-editor.css',
            $this->root . '/var/editor/portix-ui.js',
            $this->root . '/var/admin/style.css',
            $this->root . '/var/admin/icons.css',
            $this->root . '/var/admin/icons.js',
            $this->root . '/var/admin/image-field.js',
            $this->root . '/var/admin/image-prepare.js',
            $this->root . '/var/admin/page-picker.js',
            $this->root . '/var/modules/menu/admin-menu.js',
            $this->root . '/var/modules/articles/admin-order.js',
        ];

        $latestModification = 0;
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $modification = filemtime($file);
            if ($modification !== false) {
                $latestModification = max($latestModification, $modification);
            }
        }

        if ($latestModification > 0) {
            $manifest = $this->root . '/var/templates/' . $theme . '/theme.json';
            return (string) $latestModification . (is_file($manifest) ? '-' . substr((string) hash_file('sha256', $manifest), 0, 12) : '');
        }

        return '0';
    }

    /** @param list<array<string, mixed>> $modules */
    private function respondToCrawlerFiles(RepositoryRegistry $repositories, array $modules): bool
    {
        if (!$this->request->isSitemap() && !$this->request->isRobotsFile()) {
            return false;
        }
        if (!in_array($this->request->method(), ['GET', 'HEAD'], true)) {
            http_response_code(405);
            header('Allow: GET, HEAD');
            return true;
        }

        $baseUrl = PublicUrl::resolve((string) $this->configuration->get('site_url', ''), $this->request);
        if ($this->request->isRobotsFile()) {
            $body = "User-agent: *\n"
                . "Disallow: /Admin\n"
                . "Disallow: /login.html\n"
                . "Disallow: /disconnect.html\n"
                . "Disallow: /forgot-password.html\n"
                . "Disallow: /reset-password.html\n"
                . "Disallow: /invitation.html\n"
                . "Disallow: /personnal.html\n"
                . "Disallow: /articles-preview-\n"
                . "Disallow: /news-preview-\n\n"
                . "Sitemap: " . $baseUrl . "/sitemap.xml\n";
            header('Content-Type: text/plain; charset=UTF-8');
        } else {
            $body = (new SitemapGenerator($this->root, $this->database->connection()))->render(
                $baseUrl,
                $modules,
                $repositories->menu()->allOrdered(),
                (string) $this->configuration->get('defaultpage', '')
            );
            header('Content-Type: application/xml; charset=UTF-8');
        }
        header('Cache-Control: no-cache, max-age=0, must-revalidate');
        if ($this->request->method() !== 'HEAD') {
            echo $body;
        }
        return true;
    }

    private function renderFailure(Throwable $error): void
    {
        error_log((string) $error);
        try {
            (new EventLogger($this->database->connection()))->application(
                'error',
                'application.failure',
                $error->getMessage(),
                ['exception' => $error::class, 'route' => $this->request->routeName()],
                $this->requestId
            );
        } catch (Throwable) {
        }
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        $debug = (bool) $this->configuration->get('debug', false);
        $message = $debug
            ? $error->getMessage() . "\n\n" . $error->getTraceAsString()
            : 'Une erreur interne est survenue. Consultez le journal PHP.';
        echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Erreur P3</title>'
            . '<body><h1>Erreur P3</h1><pre>'
            . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</pre></body></html>';
    }
}
