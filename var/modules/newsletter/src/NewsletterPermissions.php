<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use Portix\Domain\UserAccount;

/** La seule classe qui décide qui peut faire quoi dans la newsletter. */
final class NewsletterPermissions
{
    /** Préparer des lettres : l'administrateur et le rédacteur en « Publication directe ». */
    public static function canWrite(UserAccount $user): bool
    {
        return $user->isAdmin() || ($user->isRedactor() && !empty($user->articlePermissions()['publish']));
    }

    /** Envoyer, voir les adresses, régler : l'administrateur seul. */
    public static function canSend(UserAccount $user): bool
    {
        return $user->isAdmin();
    }

    public static function canEdit(UserAccount $user, array $letter): bool
    {
        return self::canWrite($user) && ($user->isAdmin() || !empty($user->articlePermissions()['edit_others'])
            || (string) $letter['created_by'] === $user->pseudo());
    }
}
