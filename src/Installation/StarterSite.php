<?php
declare(strict_types=1);

namespace Portix\Installation;

use PDO;
use Portix\Configuration\SiteConfiguration;
use Portix\Infrastructure\Database;
use Portix\Module\ModuleSchemaInstaller;
use Portix\Repository\MenuRepository;
use Portix\Repository\ModuleRepository;
use Portix\Support\Slugger;
use PortixModule\Articles\ArticleRepository;
use PortixModule\Articles\PageTemplates;
use RuntimeException;

/**
 * Le site de départ (1.7.2) : selon l'activité choisie à la première connexion, des pages en brouillon,
 * leur menu, leur pied de page et un accueil composé. Ne s'applique qu'à un site neuf (« starter » en
 * attente) ; rejouer après un échec ne crée pas de doublons.
 */
final class StarterSite
{
    public function __construct(
        private readonly string $root,
        private readonly Database $database,
        private readonly string $language
    ) {
    }

    /** Vrai tant qu'un site neuf attend son contenu de départ. Absent : site existant, jamais demandé. */
    public static function isPending(SiteConfiguration $configuration): bool
    {
        return $configuration->get('starter') === 'pending';
    }

    private function loadArticles(): void
    {
        foreach (['ArticleRepository', 'PageTemplates'] as $class) {
            require_once $this->root . '/var/modules/articles/src/' . $class . '.php';
        }
        require_once $this->root . '/includes/class/html_sanitizer.class.php';
    }

    /** @return list<array{id:string,name:string,pages:list<array{title:string,body:string}>,legal:list<array{title:string,body:string}>,functions:list<string>}> */
    public function activities(): array
    {
        $this->loadArticles();
        $language = $this->language === 'en' ? 'en' : 'fr';
        $data = json_decode((string) file_get_contents(__DIR__ . '/starter.' . $language . '.json'), true, 32, JSON_THROW_ON_ERROR);
        $resolve = static function (array $page) use ($language): array {
            if (!isset($page['template'])) {
                return ['title' => (string) $page['title'], 'body' => (string) $page['body']];
            }
            $template = PageTemplates::find($language, (string) $page['template']);
            if ($template === null) {
                throw new RuntimeException('starter_invalid');
            }
            return ['title' => (string) ($page['title'] ?? $template['title']), 'body' => $template['body']];
        };
        return array_map(static fn (array $activity): array => [
            'pages' => array_map($resolve, $activity['pages']), 'legal' => array_map($resolve, $activity['legal']),
        ] + $activity, $data['activities']);
    }

    /** @return array{id:string,name:string,pages:list<array{title:string,body:string}>,legal:list<array{title:string,body:string}>,functions:list<string>} */
    public function activity(string $id): array
    {
        foreach ($this->activities() as $activity) {
            if ($activity['id'] === $id) {
                return $activity;
            }
        }
        throw new RuntimeException('starter_invalid');
    }

    /**
     * Fonctions conseillées et leur état sur ce site. Rien n'est téléchargé ici.
     *
     * @param list<string> $prefixes
     * @return list<array{prefix:string,state:string}> state : active, disabled ou absent
     */
    public function functions(array $prefixes): array
    {
        $modules = new ModuleRepository($this->database->connection());
        return array_map(static function (string $prefix) use ($modules): array {
            $module = $modules->findByPrefix($prefix);
            return ['prefix' => $prefix, 'state' => $module === null ? 'absent' : (!empty($module['enabled']) ? 'active' : 'disabled')];
        }, $prefixes);
    }

    /** Les entrées de menu qui suivront les pages : Agenda s'il est actif, Contact s'il est installé. */
    public function apply(SiteConfiguration $configuration, string $activityId, string $author, array $labels): void
    {
        if (!self::isPending($configuration)) {
            throw new RuntimeException('starter_done');
        }
        $activity = $this->activity($activityId);
        $pdo = $this->database->connection();
        $modules = new ModuleRepository($pdo);
        $active = static fn (string $prefix): bool => !empty($modules->findByPrefix($prefix)['enabled']);
        $home = $modules->findByPrefix('home') !== null && is_dir($this->root . '/var/modules/home/database');
        if ($home) {
            require_once $this->root . '/var/modules/home/src/Image.php';
            require_once $this->root . '/var/modules/home/src/HomeRepository.php';
            (new ModuleSchemaInstaller($this->database))->install('home', $this->root . '/var/modules/home/database');
        }
        $footer = null;
        if ($modules->findByPrefix('footer') !== null) {
            require_once $this->root . '/var/modules/footer-menu/src/FooterMenuRepository.php';
            $footer = new \PortixModule\FooterMenu\FooterMenuRepository($pdo);
            $footer->ensureDefaults();
        }

        $this->database->transaction(function (PDO $pdo) use ($activity, $author, $configuration, $labels, $active, $home, $modules, $footer): void {
            $articles = new ArticleRepository($pdo);
            $now = gmdate('Y-m-d H:i:s');
            $reserved = ['accueil', 'home', 'admin', 'install', 'index', 'login', 'disconnect', 'personnal'];
            foreach ($modules->allOrdered() as $module) {
                $reserved[] = strtolower((string) $module['prefix']);
            }
            $create = static function (array $page) use ($pdo, $articles, $author, $now, $reserved): string {
                $find = $pdo->prepare("SELECT slug FROM articles WHERE kind = 'page' AND title = ?");
                $find->execute([$page['title']]);
                $slug = $find->fetchColumn();
                if (!is_string($slug)) {
                    $slug = $articles->uniqueArticleSlug(Slugger::editorial($page['title'], 'page'), $reserved);
                    $articles->createArticle(null, $page['title'], $slug, \PortixHtmlSanitizer::clean($page['body']), 'draft', $author, null, $now, '', '', '', '', 'page');
                }
                return $slug . '.html';
            };

            $menu = new MenuRepository($pdo, $this->database);
            $byUrl = static function () use ($menu): array {
                return array_column($menu->allOrdered(), 'name', 'url');
            };
            $add = static function (string $name, string $url) use ($menu, $byUrl): void {
                if (isset($byUrl()[$url])) {
                    return;
                }
                $label = $name;
                for ($suffix = 2; in_array($label, $byUrl(), true); $suffix++) {
                    $label = $name . ' ' . $suffix;
                }
                $menu->create($label, $name, $url);
            };
            $pageUrls = [];
            $first = null;
            foreach ($activity['pages'] as $page) {
                $url = $create($page);
                $first ??= ['url' => $url, 'title' => $page['title']];
                $add($page['title'], $url);
                $pageUrls[] = $url;
            }
            if ($active('agenda')) {
                $add($labels['agenda'], 'agenda.html');
                $pageUrls[] = 'agenda.html';
            }
            // Accueil, les pages, l'agenda, puis le reste (Contact…).
            $names = $byUrl();
            $order = array_values(array_intersect_key($names, array_flip(['accueil.html'])));
            foreach ($pageUrls as $url) {
                $order[] = $names[$url];
            }
            $menu->reorder($order);

            if ($footer !== null) {
                $columns = $footer->publicColumns();
                $column = (int) ($columns[count($columns) - 1]['id'] ?? 0);
                $existing = array_column($footer->links(), 'url');
                foreach ($activity['legal'] as $position => $page) {
                    $url = $create($page);
                    if ($column > 0 && !in_array($url, $existing, true)) {
                        $footer->createLink(['column_id' => $column, 'label' => $page['title'], 'url' => $url, 'position' => $position + 1, 'target_blank' => 0, 'enabled' => 1]);
                    }
                }
            } else {
                array_map($create, $activity['legal']);
            }

            if ($home) {
                $zones = new \PortixModule\Home\HomeRepository($pdo);
                $zones->moduleSections = ['agenda' => true];
                if ($zones->sections(true) === []) {
                    $zone = static fn (array $values): array => $values + [
                        'title' => '', 'body' => '', 'layout' => 'cards', 'item_count' => 3, 'enabled' => '1', 'button_label' => '', 'button_url' => '',
                    ];
                    $zones->save($zone(['kind' => 'hero', 'layout' => 'text', 'position' => 10, 'title' => (string) $configuration->get('title'),
                        'button_label' => $first === null ? '' : mb_substr((string) $first['title'], 0, 60), 'button_url' => $first['url'] ?? '']), 0);
                    if ($active('news')) {
                        $zones->save($zone(['kind' => 'news', 'position' => 20, 'title' => $labels['news']]), 0);
                    }
                    if ($active('agenda')) {
                        $zones->save($zone(['kind' => 'module:agenda', 'position' => 30, 'title' => $labels['events']]), 0);
                    }
                }
                $modules->setEnabled('home', true);
            }
        });

        // Le fichier de configuration en dernier : tant qu'il dit « pending », on peut recommencer.
        $configuration->update(($home ? ['defaultpage' => 'home'] : []) + ['starter' => 'done']);
    }
}
