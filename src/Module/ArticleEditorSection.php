<?php
declare(strict_types=1);

namespace Portix\Module;

use Portix\Domain\UserAccount;

/**
 * Section ajoutée par un module au formulaire d'un article (contrat d'extension 1.3, P3 1.5.1).
 *
 * Le module la déclare dans son desc.xml (`<ArticleEditorSection>fichier.php</ArticleEditorSection>`) ;
 * le fichier renvoie un objet qui implémente cette interface. Le moteur l'affiche dans le formulaire
 * de tout article que la personne peut modifier, administrateur ou rédacteur.
 */
interface ArticleEditorSection
{
    /**
     * HTML de la section, déjà échappé par le module. $submitted vaut $_POST quand l'enregistrement
     * a échoué (la saisie doit alors être conservée), null sinon.
     *
     * @param array<string, mixed>|null $submitted
     */
    public function render(?int $articleId, ?array $submitted, UserAccount $user): string;

    /**
     * Contrôle l'envoi avant tout enregistrement. Lève une RuntimeException dont le message est une
     * clé de traduction du module pour refuser l'envoi ; l'article n'est alors pas enregistré.
     *
     * @param array<string, mixed> $post
     */
    public function validate(array $post, ?int $articleId, UserAccount $user): void;

    /**
     * Enregistre la section, dans la même transaction que l'article. Une section absente du
     * formulaire envoyé (ancien gabarit, envoi automatique) ne doit rien changer.
     *
     * @param array<string, mixed> $post
     */
    public function save(int $articleId, array $post, UserAccount $user): void;

    /** Texte d'erreur pour une clé levée par validate() ou save(). */
    public function message(string $key): string;
}
