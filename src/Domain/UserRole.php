<?php
declare(strict_types=1);

namespace Portix\Domain;

/**
 * Names the three roles offered in the back-office on top of the existing rights
 * (is_admin, is_redactor, article_permissions). Nothing is stored: the role is read
 * on the fly, and an account whose rights match no role is reported as "custom".
 */
final class UserRole
{
    public const REDACTOR = 'redactor';
    public const AUTONOMOUS = 'autonomous';
    public const ADMIN = 'admin';
    public const CUSTOM = 'custom';

    /** Roles that can be chosen (custom is only ever read, never applied). */
    public const CHOICES = [self::REDACTOR, self::AUTONOMOUS, self::ADMIN];

    public static function of(UserAccount $user): string
    {
        if ($user->isAdmin()) {
            return self::ADMIN;
        }
        if (!$user->isRedactor()) {
            return self::CUSTOM;
        }
        $permissions = $user->articlePermissions();
        if ($permissions === self::permissionsFor(self::REDACTOR)) {
            return self::REDACTOR;
        }
        if ($permissions === self::permissionsFor(self::AUTONOMOUS)) {
            return self::AUTONOMOUS;
        }
        return self::CUSTOM;
    }

    /**
     * Values to store for a chosen role.
     *
     * @return array{is_admin: int, is_redactor: int, article_permissions: string}
     */
    public static function apply(string $role): array
    {
        if (!in_array($role, self::CHOICES, true)) {
            throw new \RuntimeException('users_role_invalid');
        }
        return [
            'is_admin' => $role === self::ADMIN ? 1 : 0,
            'is_redactor' => 1,
            'article_permissions' => (string) json_encode(self::permissionsFor($role), JSON_UNESCAPED_SLASHES),
        ];
    }

    /** @return array<string, mixed> */
    private static function permissionsFor(string $role): array
    {
        return ArticlePermissions::withPublicationChoice(
            ArticlePermissions::DEFAULTS,
            $role === self::REDACTOR ? 'review' : 'direct'
        );
    }
}
