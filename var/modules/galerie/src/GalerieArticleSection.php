<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use Portix\Domain\UserAccount;
use Portix\Module\ArticleEditorSection;
use Portix\Support\Translator;
use RuntimeException;

/** Section « Albums » du formulaire d'un article ou d'une page. */
final class GalerieArticleSection implements ArticleEditorSection
{
    public function __construct(private readonly GalerieRepository $albums, private readonly Translator $translator)
    {
    }

    public function render(?int $articleId, ?array $submitted, UserAccount $user): string
    {
        if (!GaleriePermissions::canAttach($user)) {
            return '';
        }
        $selected = $submitted !== null
            ? array_map('intval', (array) ($submitted['galerie_albums'] ?? []))
            : ($articleId === null ? [] : $this->albums->attachedIds($articleId));
        $published = $this->albums->published(false);
        if ($published === []) {
            return '';
        }
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<fieldset><legend>' . $e($this->translator->text('galerie_section')) . '</legend><input type="hidden" name="galerie_present" value="1">'
            . '<p>' . $e($this->translator->text('galerie_section_help')) . '</p>';
        foreach ($published as $album) {
            $html .= '<label><input type="checkbox" name="galerie_albums[]" value="' . (int) $album['id'] . '"'
                . (in_array((int) $album['id'], $selected, true) ? ' checked' : '') . '>' . $e((string) $album['title']) . '</label>';
        }
        return $html . '</fieldset>';
    }

    public function validate(array $post, ?int $articleId, UserAccount $user): void
    {
        if (empty($post['galerie_present'])) {
            return;
        }
        $known = array_map(static fn (array $album): int => (int) $album['id'], $this->albums->published(false));
        // Un album déjà rattaché peut être repassé en brouillon entre-temps.
        $known = array_merge($known, $articleId === null ? [] : $this->albums->attachedIds($articleId));
        foreach ((array) ($post['galerie_albums'] ?? []) as $id) {
            if (!is_scalar($id) || !in_array((int) $id, $known, true)) {
                throw new RuntimeException('galerie_error_missing');
            }
        }
    }

    public function save(int $articleId, array $post, UserAccount $user): void
    {
        if (empty($post['galerie_present']) || !GaleriePermissions::canAttach($user)) {
            return;
        }
        // Les albums non publiés ne figurent pas dans la liste : leur rattachement est conservé.
        $published = array_map(static fn (array $album): int => (int) $album['id'], $this->albums->published(false));
        $kept = array_values(array_diff($this->albums->attachedIds($articleId), $published));
        $chosen = array_map('intval', (array) ($post['galerie_albums'] ?? []));
        $this->albums->attach($articleId, array_values(array_unique(array_merge($chosen, $kept))));
    }

    public function message(string $key): string
    {
        return $this->translator->text($key, $key);
    }
}
