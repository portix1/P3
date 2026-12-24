<?php
declare(strict_types=1);

namespace Portix\Module;

/**
 * Contenus qu'un module ajoute à la recherche du site (contrat d'extension 1.4, P3 1.6.5).
 *
 * Le module la déclare dans son desc.xml (`<SearchSource>fichier.php</SearchSource>`) ; le fichier
 * renvoie un objet qui implémente cette interface. Seuls les contenus publiés sont fournis.
 */
interface SearchSource
{
    /** Choix proposé dans le filtre « Dans » de la recherche, au pluriel. */
    public function label(): string;

    /** Nature d'un résultat, au singulier. */
    public function kindLabel(): string;

    /**
     * Permet de savoir sans tout relire si l'index est à jour : nombre de contenus, et une empreinte
     * qui change dès que l'un d'eux change.
     *
     * @return array{count:int,stamp:string}
     */
    public function state(): array;

    /**
     * « url » est une adresse du site ; « body » peut contenir du HTML, le reste est du texte brut.
     *
     * @return list<array{id:string,title:string,summary:string,category:string,body:string,url:string}>
     */
    public function documents(): array;

    /**
     * Ordre d'affichage des contenus trouvés (reçus du plus pertinent au moins pertinent).
     *
     * @param list<string> $ids
     * @return list<string> les mêmes identifiants
     */
    public function arrange(array $ids): array;
}
