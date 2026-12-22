<?php
declare(strict_types=1);

namespace Portix\Controller\Admin;

use Portix\Support\HumanDate;
use Portix\Support\Translator;
use Portix\View\Template;

/** Liste des versions précédentes d'un article ou d'une actualité (P3 1.5.9). */
final class VersionsPage
{
    /**
     * @param list<array<string, mixed>> $revisions
     * @param array{title:string,action:string,back:string,guard_name:string,guard_value:string,message:string} $page
     */
    public static function render(Template $template, Translator $translator, array $revisions, array $page): void
    {
        $template->setSlot('main', './var/admin/templates/versions.tpl');
        foreach ($page as $key => $value) {
            $template->set('versions_' . $key, $value);
        }
        foreach (['link', 'heading', 'help', 'date', 'person', 'name', 'read', 'restore', 'back_label', 'empty'] as $key) {
            $template->set('versions_' . $key . '_text', $translator->text('versions_' . $key));
        }
        $template->set('versions_any', $revisions === [] ? '0' : '1');
        foreach ($revisions as $revision) {
            $template->addRow('versionrow', [
                'id' => (string) $revision['id'],
                'title' => (string) $revision['title'],
                'date' => HumanDate::format((string) $revision['created_at'], $translator),
                'person' => (string) $revision['created_by'],
            ]);
        }
    }
}
