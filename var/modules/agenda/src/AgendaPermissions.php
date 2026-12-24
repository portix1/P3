<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

/** Seul endroit qui décide qui encode les événements (1.0.0 : l'administrateur). */
final class AgendaPermissions
{
    public static function canManage(object $user): bool
    {
        return method_exists($user, 'isAdmin') && (bool) $user->isAdmin();
    }
}
