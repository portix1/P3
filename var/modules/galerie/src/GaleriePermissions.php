<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use Portix\Domain\UserAccount;

/** La seule classe qui décide qui peut faire quoi dans la galerie. */
final class GaleriePermissions
{
    /** Écrans d'administration : l'administrateur et le rédacteur en « Publication directe ». */
    public static function canManage(UserAccount $user): bool
    {
        return $user->isAdmin() || ($user->isRedactor() && !empty($user->articlePermissions()['publish']));
    }

    /** Rattacher un album publié à une page ou un article que l'on modifie. */
    public static function canAttach(UserAccount $user): bool
    {
        return $user->isAdmin() || $user->isRedactor();
    }

    /** Modifier, publier ou supprimer un album ; corriger la légende d'une image. */
    public static function canEdit(UserAccount $user, ?array $record): bool
    {
        if (!self::canManage($user)) {
            return false;
        }
        return $record === null || $user->isAdmin() || !empty($user->articlePermissions()['edit_others'])
            || (string) $record['created_by'] === $user->pseudo();
    }

    /** Un rédacteur ne retire que ses images, et seulement si aucun album ne les emploie. */
    public static function canDeleteImage(UserAccount $user, array $image, int $uses): bool
    {
        if (!self::canManage($user)) {
            return false;
        }
        return $user->isAdmin() || ((string) $image['created_by'] === $user->pseudo() && $uses === 0);
    }
}
