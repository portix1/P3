<?php
declare(strict_types=1);

namespace Portix\Controller\Admin;

use Portix\Domain\UserAccount;
use Portix\Installation\BundledGuides;
use Portix\Repository\ContentSafetyRepository;
use Portix\Support\Flash;
use Portix\Support\Translator;
use Portix\View\Html;
use Portix\View\Template;
use RuntimeException;

/** « Aide » (1.7.2) : le mode d'emploi de P3, hors du site public. */
final class HelpAdminController
{
    public function __construct(
        private readonly \PDO $pdo,
        private readonly ContentSafetyRepository $safety,
        private readonly Translator $translator
    ) {
    }

    /** @param list<string> $arguments */
    public function handle(Template $template, array $arguments, UserAccount $user): void
    {
        require_once dirname(__DIR__, 3) . '/includes/class/html_sanitizer.class.php';
        $guides = BundledGuides::forRole($user->isAdmin());
        $slug = implode('-', array_slice($arguments, 2));
        $message = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                if (!$user->isAdmin() || ($_POST['help_action'] ?? '') !== 'remove_guides') {
                    throw new RuntimeException('security_access_denied');
                }
                \PortixSecurity::requireConfirmation($user, 'help.remove_guides');
                $removed = $this->removeGuides($user->pseudo());
                Flash::set(sprintf($this->translator->text('help_guides_removed'), $removed));
                header('Location: Admin-help.html', true, 303);
                exit;
            } catch (RuntimeException $error) {
                if ($error->getMessage() === 'security_access_denied') { http_response_code(403); }
                $message = $this->translator->exception($error);
            }
        }

        $template->set('help_message', $message);
        $template->set('help_developer_url', BundledGuides::DEVELOPER_URL);
        $template->set('help_is_admin', $user->isAdmin() ? '1' : '0');

        if ($slug !== '') {
            if (!isset($guides[$slug])) {
                http_response_code(404);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
                return;
            }
            $template->setSlot('main', './var/admin/templates/help-guide.tpl');
            $template->set('help_guide_title', $guides[$slug]['title']);
            $template->set('help_guide_body', Html::trusted($this->links(\PortixHtmlSanitizer::clean($guides[$slug]['body']), $guides)));
            return;
        }

        $template->setSlot('main', './var/admin/templates/help.tpl');
        foreach ($guides as $guideSlug => $guide) {
            $template->addRow('helpguide', ['url' => 'Admin-help-' . $guideSlug . '.html', 'title' => $guide['title']]);
        }
        $untouched = $user->isAdmin() ? BundledGuides::untouched($this->pdo) : [];
        $template->set('help_can_remove', $untouched === [] ? '0' : '1');
        $template->set('help_remove_count', (string) count($untouched));
        foreach ($untouched as $item) {
            $template->addRow('helpremove', ['title' => $item['title']]);
        }
    }

    private function removeGuides(string $pseudo): int
    {
        $removed = 0;
        foreach (BundledGuides::untouched($this->pdo) as $item) {
            $table = $item['type'] === 'article' ? 'articles' : 'news';
            $this->safety->trashContent($item['type'], $item['id'], $pseudo, function () use ($table, $item): void {
                $this->pdo->prepare('DELETE FROM ' . $table . ' WHERE id = ?')->execute([$item['id']]);
            });
            $removed++;
        }
        BundledGuides::hideEmptiedCategories($this->pdo);
        return $removed;
    }

    /** Les liens d'un guide à l'autre restent dans « Aide » ; les pages des développeurs sont sur le site de P3. */
    private function links(string $body, array $guides): string
    {
        return (string) preg_replace_callback('/href="([a-z0-9-]+)\.html"/', static fn (array $link): string => isset($guides[$link[1]])
            ? 'href="Admin-help-' . $link[1] . '.html"'
            : 'href="https://p3.universguitare.be/' . $link[1] . '.html"', $body);
    }
}
