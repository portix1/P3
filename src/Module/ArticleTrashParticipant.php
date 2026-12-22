<?php
declare(strict_types=1);

namespace Portix\Module;

/**
 * Données d'un module rattachées à un article, à garder avec lui dans la corbeille (P3 1.5.9).
 *
 * Interface facultative : l'objet renvoyé par le fichier ArticleEditorSection d'un module peut aussi
 * l'implémenter. Le moteur copie les données avant la suppression, les efface avec l'article et les
 * rétablit à la récupération, parfois sous un nouveau numéro d'article.
 */
interface ArticleTrashParticipant
{
    /** @return array<mixed> données de l'article, sérialisables en JSON */
    public function snapshot(int $articleId): array;

    /** @param array<mixed> $data */
    public function restore(int $articleId, array $data): void;

    public function forget(int $articleId): void;
}
