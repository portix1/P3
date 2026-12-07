<?php
declare(strict_types=1);

namespace Portix\Repository;

use PDO;
use Portix\Domain\UserRole;
use RuntimeException;
use Throwable;

/**
 * Invitations to join the site (P3 1.4.0). The token is random and only its SHA-256 is stored.
 * An invitation is valid for 7 days and usable once; sending a new one revokes the old one.
 */
final class InvitationRepository
{
    public const TTL_SECONDS = 604800;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function looksLikeToken(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1;
    }

    /**
     * Creates an invitation and returns the plain token, which is never stored.
     *
     * @param list<int> $categories empty = all categories
     */
    public function issue(string $email, string $firstName, string $role, array $categories, string $invitedBy): string
    {
        $email = trim($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw new RuntimeException('users_invitation_email_invalid');
        }
        if (!in_array($role, UserRole::CHOICES, true)) {
            throw new RuntimeException('users_role_invalid');
        }
        return (string) $this->transaction(function () use ($email, $firstName, $role, $categories, $invitedBy): string {
            if ($this->emailUsedByAccount($email)) {
                throw new RuntimeException('users_invitation_email_used');
            }
            if ($this->pendingForEmail($email) !== null) {
                throw new RuntimeException('users_invitation_pending');
            }
            return $this->insert($email, mb_substr(trim($firstName), 0, 80), $role, $categories, $invitedBy);
        });
    }

    /** New link for a pending invitation: the old one stops working. Returns the plain token. */
    public function resend(int $id, string $invitedBy): string
    {
        return (string) $this->transaction(function () use ($id, $invitedBy): string {
            $row = $this->pendingById($id);
            if ($row === null) {
                throw new RuntimeException('users_invitation_unknown');
            }
            $this->markRevoked($id);
            return $this->insert(
                (string) $row['email'],
                (string) $row['first_name'],
                (string) $row['role'],
                $this->decodeCategories((string) $row['categories']),
                $invitedBy
            );
        });
    }

    public function revoke(int $id): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE user_invitations SET revoked_at = :now '
            . 'WHERE id = :id AND accepted_at IS NULL AND revoked_at IS NULL'
        );
        $statement->execute(['now' => gmdate('Y-m-d H:i:s'), 'id' => $id]);
        return $statement->rowCount() === 1;
    }

    /** @return list<array<string, mixed>> */
    public function pending(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, first_name, role, categories, invited_by, created_at, expires_at '
            . 'FROM user_invitations WHERE accepted_at IS NULL AND revoked_at IS NULL AND expires_at > :now '
            . 'ORDER BY created_at DESC, id DESC'
        );
        $statement->execute(['now' => gmdate('Y-m-d H:i:s')]);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<string, mixed>|null */
    public function findValid(string $token): ?array
    {
        if (!self::looksLikeToken($token)) {
            return null;
        }
        $statement = $this->pdo->prepare(
            'SELECT id, email, first_name, role, categories, invited_by, expires_at FROM user_invitations '
            . 'WHERE token_hash = :hash AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > :now LIMIT 1'
        );
        $statement->execute(['hash' => self::hashToken($token), 'now' => gmdate('Y-m-d H:i:s')]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Creates the account with the invited role and closes the invitation, in one transaction.
     * Returns the new pseudo. Throws users_invitation_invalid, users_pseudo_taken or users_invitation_email_used.
     */
    public function accept(string $token, string $pseudo, string $passwordHash, string $lastName = ''): string
    {
        $pseudo = trim($pseudo);
        if ($pseudo === '' || $passwordHash === '') {
            throw new RuntimeException('users_invitation_invalid');
        }
        return (string) $this->transaction(function () use ($token, $pseudo, $passwordHash, $lastName): string {
            $invitation = $this->findValid($token);
            if ($invitation === null) {
                throw new RuntimeException('users_invitation_invalid');
            }
            $taken = $this->pdo->prepare('SELECT 1 FROM users WHERE pseudo COLLATE NOCASE = :pseudo LIMIT 1');
            $taken->execute(['pseudo' => $pseudo]);
            if ($taken->fetchColumn() !== false) {
                throw new RuntimeException('users_pseudo_taken');
            }
            if ($this->emailUsedByAccount((string) $invitation['email'])) {
                throw new RuntimeException('users_invitation_email_used');
            }
            $rights = UserRole::apply((string) $invitation['role']);
            $categories = $this->decodeCategories((string) $invitation['categories']);
            if ($categories !== [] && $invitation['role'] !== UserRole::ADMIN) {
                $permissions = json_decode($rights['article_permissions'], true);
                $permissions['all_categories'] = false;
                $permissions['include_children'] = true;
                $permissions['categories'] = $categories;
                $rights['article_permissions'] = (string) json_encode($permissions, JSON_UNESCAPED_SLASHES);
            }
            $insert = $this->pdo->prepare(
                'INSERT INTO users (pseudo, password_hash, email, last_name, first_name, '
                . 'is_admin, is_redactor, article_permissions) '
                . 'VALUES (:pseudo, :hash, :email, :last_name, :first_name, :is_admin, :is_redactor, :permissions)'
            );
            $insert->execute([
                'pseudo' => $pseudo,
                'hash' => $passwordHash,
                'email' => (string) $invitation['email'],
                'last_name' => $lastName,
                'first_name' => (string) $invitation['first_name'],
                'is_admin' => $rights['is_admin'],
                'is_redactor' => $rights['is_redactor'],
                'permissions' => $rights['article_permissions'],
            ]);
            $close = $this->pdo->prepare(
                'UPDATE user_invitations SET accepted_at = :now, accepted_pseudo = :pseudo WHERE id = :id'
            );
            $close->execute(['now' => gmdate('Y-m-d H:i:s'), 'pseudo' => $pseudo, 'id' => (int) $invitation['id']]);
            return $pseudo;
        });
    }

    /** A free username built from the first name (letters and digits only, accents removed). */
    public function suggestPseudo(string $firstName): string
    {
        $plain = strtr(mb_strtolower($firstName), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
        ]);
        $base = substr((string) preg_replace('/[^a-z0-9]+/', '', $plain), 0, 40);
        if (strlen($base) < 2) {
            $base = 'membre';
        }
        $taken = $this->pdo->prepare('SELECT 1 FROM users WHERE pseudo COLLATE NOCASE = :pseudo LIMIT 1');
        for ($suffix = 0; $suffix < 1000; $suffix++) {
            $candidate = $suffix === 0 ? $base : $base . ($suffix + 1);
            $taken->execute(['pseudo' => $candidate]);
            if ($taken->fetchColumn() === false) {
                return $candidate;
            }
        }
        return $base . bin2hex(random_bytes(3));
    }

    /** Forgets invitations that ended more than 30 days ago. */
    public function purgeExpired(): void
    {
        $limit = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        $statement = $this->pdo->prepare(
            'DELETE FROM user_invitations WHERE expires_at <= :limit '
            . 'OR accepted_at <= :limit OR revoked_at <= :limit'
        );
        $statement->execute(['limit' => $limit]);
    }

    /** @return array<string, mixed>|null */
    public function pendingForEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM user_invitations WHERE email COLLATE NOCASE = :email AND accepted_at IS NULL '
            . 'AND revoked_at IS NULL AND expires_at > :now LIMIT 1'
        );
        $statement->execute(['email' => trim($email), 'now' => gmdate('Y-m-d H:i:s')]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    private function pendingById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM user_invitations WHERE id = :id AND accepted_at IS NULL AND revoked_at IS NULL LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function markRevoked(int $id): void
    {
        $statement = $this->pdo->prepare('UPDATE user_invitations SET revoked_at = :now WHERE id = :id');
        $statement->execute(['now' => gmdate('Y-m-d H:i:s'), 'id' => $id]);
    }

    private function emailUsedByAccount(string $email): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE email COLLATE NOCASE = :email LIMIT 1');
        $statement->execute(['email' => trim($email)]);
        return $statement->fetchColumn() !== false;
    }

    /** @param list<int> $categories */
    private function insert(string $email, string $firstName, string $role, array $categories, string $invitedBy): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = time();
        $statement = $this->pdo->prepare(
            'INSERT INTO user_invitations (token_hash, email, first_name, role, categories, invited_by, created_at, expires_at) '
            . 'VALUES (:hash, :email, :first_name, :role, :categories, :invited_by, :created_at, :expires_at)'
        );
        $statement->execute([
            'hash' => self::hashToken($token),
            'email' => $email,
            'first_name' => $firstName,
            'role' => $role,
            'categories' => (string) json_encode(array_values(array_unique(array_filter(
                array_map('intval', $categories),
                static fn (int $id): bool => $id > 0
            )))),
            'invited_by' => $invitedBy,
            'created_at' => gmdate('Y-m-d H:i:s', $now),
            'expires_at' => gmdate('Y-m-d H:i:s', $now + self::TTL_SECONDS),
        ]);
        return $token;
    }

    /** @return list<int> */
    private function decodeCategories(string $json): array
    {
        $data = json_decode($json, true);
        return is_array($data)
            ? array_values(array_filter($data, static fn ($id): bool => is_int($id) && $id > 0))
            : [];
    }

    private function transaction(callable $operation): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $operation();
        }
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
