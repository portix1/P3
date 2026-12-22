<?php
declare(strict_types=1);

namespace PortixModule\Affiliation;

use Portix\Domain\UserAccount;
use Portix\Module\ArticleEditorSection;
use Portix\Module\ArticleTrashParticipant;
use Portix\Support\Translator;
use RuntimeException;

/**
 * Section « Produits affiliés » du formulaire d'article (Affiliation 1.1.7, P3 1.5.1).
 * Administrateurs et rédacteurs choisissent parmi les produits existants et règlent leur ordre ;
 * créer ou modifier un produit, un lien ou un marchand reste réservé aux administrateurs.
 */
final class AffiliationArticleSection implements ArticleEditorSection, ArticleTrashParticipant
{
    public function __construct(
        private readonly AffiliationRepository $repository,
        private readonly Translator $translator
    ) {
    }

    public function snapshot(int $articleId): array
    {
        return $this->repository->isInstalled() ? $this->repository->articleLinks($articleId) : [];
    }

    public function restore(int $articleId, array $data): void
    {
        if ($this->repository->isInstalled()) {
            $this->repository->restoreArticleLinks($articleId, $data);
        }
    }

    public function forget(int $articleId): void
    {
        if ($this->repository->isInstalled()) {
            $this->repository->forgetArticle($articleId);
        }
    }

    public function render(?int $articleId, ?array $submitted, UserAccount $user): string
    {
        if (!$this->repository->isInstalled()) {
            return '';
        }
        // 1.5.4 : un rédacteur ne voit pas un bloc vide qu'il ne peut pas remplir (seul un administrateur crée un produit).
        if (!$user->isAdmin() && $this->repository->pickableProducts($articleId) === []) {
            return '';
        }
        $products = $this->repository->pickableProducts($articleId);
        $selected = $articleId === null ? [] : $this->repository->articleProductIds($articleId);
        if ($submitted !== null && isset($submitted['affiliation_products_present'])) {
            $selected = $this->submittedIds($submitted, null) ?? $selected;
        }
        $rank = array_flip($selected);
        usort($products, static function (array $a, array $b) use ($rank): int {
            $ia = $rank[(int) $a['id']] ?? null;
            $ib = $rank[(int) $b['id']] ?? null;
            if ($ia !== null || $ib !== null) {
                return $ia === null ? 1 : ($ib === null ? -1 : $ia <=> $ib);
            }
            return 0;
        });

        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $t = fn (string $key): string => $e($this->translator->text($key));
        $settings = \PortixSettings::read('affiliation', ['max_products' => 4]);
        $max = max(1, min(12, (int) ($settings['max_products'] ?? 4)));

        $html = '<fieldset class="affiliation-article-section" data-affiliation-article-section>'
            . '<legend>' . $t('affiliation_article_section') . '</legend>'
            . '<input type="hidden" name="affiliation_products_present" value="1">'
            . '<p>' . $e(str_replace('{max}', (string) $max, $this->translator->text('affiliation_article_section_help'))) . '</p>';

        if ($products === []) {
            $html .= '<p>' . $t('affiliation_article_section_empty') . '</p>';
            if ($user->isAdmin()) {
                $html .= '<p><a href="Admin-affiliation-newproduct.html" target="_blank" rel="noopener">'
                    . $t('affiliation_article_section_create') . '</a></p>';
            }
            return $html . '</fieldset>';
        }

        $html .= '<details' . ($selected !== [] ? ' open' : '') . '><summary>'
            . $e(str_replace('{count}', (string) count($selected), $this->translator->text('affiliation_article_section_summary')))
            . '</summary>'
            . '<p class="article-picker-hint">' . $t('affiliation_article_section_order') . '</p>'
            . '<div class="article-picker" data-article-picker>'
            . '<div class="article-picker-controls" data-picker-controls hidden>'
            . '<label>' . $t('affiliation_article_section_search')
            . '<input type="search" data-picker-search autocomplete="off" placeholder="' . $t('affiliation_article_section_search_hint') . '"></label>'
            . '<label hidden>' . $t('affiliation_partners') . '<select data-picker-category-filter><option value=""></option></select></label>'
            . '<p data-picker-count role="status" aria-live="polite" data-format="' . $t('affiliation_article_section_count') . '"></p>'
            . '</div><ol data-series-order>';

        foreach ($products as $index => $product) {
            $id = (int) $product['id'];
            $isSelected = isset($rank[$id]);
            $partners = trim((string) ($product['partner_names'] ?? ''));
            $notes = [];
            $notes[] = $partners !== '' ? $e($partners) : $t('affiliation_article_section_no_link');
            if ((int) $product['enabled'] !== 1) {
                $notes[] = $t('affiliation_disabled');
            }
            $html .= '<li data-picker-row data-picker-title="' . $e((string) $product['name'] . ' ' . $partners) . '" data-picker-category="" data-picker-category-id="">'
                . '<label><input type="checkbox" name="affiliation_products[]" value="' . $id . '"' . ($isSelected ? ' checked' : '') . '>'
                . $e((string) $product['name']) . ' <small>' . implode(' · ', $notes) . '</small></label>'
                . '<span class="article-picker-order" data-picker-order>'
                . '<label>' . $t('affiliation_article_section_position')
                . '<input type="number" name="affiliation_positions[' . $id . ']" min="0" value="' . ($isSelected ? $rank[$id] : $index) . '"></label>'
                . '<button type="button" data-series-move="up" title="' . $t('affiliation_article_section_up') . '" aria-label="' . $t('affiliation_article_section_up') . '">↑</button>'
                . '<button type="button" data-series-move="down" title="' . $t('affiliation_article_section_down') . '" aria-label="' . $t('affiliation_article_section_down') . '">↓</button>'
                . '</span></li>';
        }
        $html .= '</ol><button type="button" data-picker-more hidden>' . $t('affiliation_article_section_more') . '</button></div>';
        if ($user->isAdmin()) {
            $html .= '<p><a href="Admin-affiliation.html" target="_blank" rel="noopener">' . $t('affiliation_article_section_manage') . '</a></p>';
        }
        return $html . '</details></fieldset>';
    }

    public function validate(array $post, ?int $articleId, UserAccount $user): void
    {
        if (!isset($post['affiliation_products_present']) || !$this->repository->isInstalled()) {
            return;
        }
        $allowed = [];
        foreach ($this->repository->pickableProducts($articleId) as $product) {
            $allowed[(int) $product['id']] = true;
        }
        if ($this->submittedIds($post, $allowed) === null) {
            throw new RuntimeException('affiliation_article_section_invalid');
        }
    }

    public function save(int $articleId, array $post, UserAccount $user): void
    {
        if (!isset($post['affiliation_products_present']) || !$this->repository->isInstalled()) {
            return;
        }
        $allowed = [];
        foreach ($this->repository->pickableProducts($articleId) as $product) {
            $allowed[(int) $product['id']] = true;
        }
        $ids = $this->submittedIds($post, $allowed);
        if ($ids === null) {
            throw new RuntimeException('affiliation_article_section_invalid');
        }
        $this->repository->saveArticleProducts($articleId, $ids);
    }

    public function message(string $key): string
    {
        return $this->translator->text($key);
    }

    /**
     * Identifiants cochés, triés selon leurs positions ; null si l'envoi est mal formé ou
     * désigne un produit hors liste ($allowed null : pas de contrôle de liste, pour réafficher).
     *
     * @param array<string, mixed> $post
     * @param array<int, true>|null $allowed
     * @return list<int>|null
     */
    private function submittedIds(array $post, ?array $allowed): ?array
    {
        $raw = $post['affiliation_products'] ?? [];
        $positions = $post['affiliation_positions'] ?? [];
        if (!is_array($raw) || !is_array($positions)) {
            return null;
        }
        $ids = [];
        foreach ($raw as $value) {
            if (!is_scalar($value) || !ctype_digit((string) $value)) {
                return null;
            }
            $id = (int) $value;
            if ($allowed !== null && !isset($allowed[$id])) {
                return null;
            }
            $position = $positions[$id] ?? 0;
            if (!is_scalar($position) || !ctype_digit((string) $position)) {
                return null;
            }
            $ids[$id] = (int) $position;
        }
        $order = array_keys($ids);
        usort($order, static fn (int $a, int $b): int => $ids[$a] <=> $ids[$b]); // tri stable : à égalité, l'ordre d'envoi
        return $order;
    }
}
