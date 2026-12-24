<?php
declare(strict_types=1);

namespace Portix\Module;

/**
 * Zone proposée par un module à l'accueil composé (contrat d'extension 1.4, P3 1.6.4).
 *
 * Le module la déclare dans son desc.xml (`<HomeSection>fichier.php</HomeSection>`) ; le fichier
 * renvoie un objet qui implémente cette interface. Le module fournit des données, l'accueil les
 * échappe et les affiche.
 */
interface HomeSection
{
    /** Nom de la zone dans « Composer l'accueil », et titre par défaut. */
    public function label(): string;

    public function help(): string;

    /**
     * Au plus $limit éléments, du plus proche au plus lointain. Une liste vide masque la zone.
     * Toutes les valeurs sont du texte brut ; « url » est une adresse du site, « image » un chemin
     * du site ou une chaîne vide.
     *
     * @return list<array{title:string,url:string,summary:string,image:string,meta:string,badge:string}>
     */
    public function items(int $limit): array;

    /** Lien « Tout voir » : ['label' => …, 'url' => …], ou null. */
    public function more(): ?array;
}
