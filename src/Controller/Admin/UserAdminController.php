<?php
declare(strict_types=1);

namespace Portix\Controller\Admin;

use Portix\Domain\UserAccount;
use Portix\Observability\EventLogger;
use Portix\Repository\UserRepository;
use Portix\Support\Translator;
use RuntimeException;

final class UserAdminController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EventLogger $logger,
        private readonly Translator $translator,
        private readonly string $requestId,
        private readonly ?\Portix\Repository\InvitationRepository $invitations = null,
        private readonly array $config = []
    ) {
    }

    /** @param list<string> $arguments */
    public function handle(\Portix\View\Template $template, array $arguments, UserAccount $actor): void
    {
        if (!$actor->isAdmin()) {
            http_response_code(403);
            $template->setSlot('main', './var/admin/templates/access-denied.tpl');
            return;
        }

        $action = strtolower((string) ($arguments[2] ?? 'list'));
        if ($action === '' || $action === 'list') {
            $this->listing($template, $actor);
            return;
        }
        if (in_array($action, ['invite', 'invited', 'resend', 'revoke'], true) && $this->invitations !== null) {
            (new InvitationAdminController(
                $this->users, $this->invitations, $this->logger, $this->translator, $this->requestId, $this->config
            ))->handle($template, $arguments, $actor, $action);
            return;
        }
        if ($action === 'new') {
            $this->create($template, $actor);
            return;
        }
        if ($action === 'edit') {
            $this->edit($template, $arguments, $actor);
            return;
        }
        if ($action === 'permissions') {
            $pseudo = $this->pseudoFromRoute($arguments);
            $account = $this->users->find($pseudo);
            if ($account === null) { $this->notFound($template); return; }
            try {
                \PortixSecurity::requirePostWithCsrf();
                $permissions = \Portix\Domain\ArticlePermissions::DEFAULTS;
                $valid = array_map('intval', array_column($this->users->articleCategories(), 'id'));
                foreach ($permissions as $key => $default) {
                    if ($key === 'categories') {
                        $ids = isset($_POST['permissions_reset']) ? [] : ($_POST['permission_categories'] ?? []);
                        if (!is_array($ids)) { throw new RuntimeException('users_permissions_invalid'); }
                        $permissions[$key] = [];
                        foreach ($ids as $id) {
                            if (!is_scalar($id) || !ctype_digit((string)$id) || !in_array((int)$id, $valid, true)) { throw new RuntimeException('users_permissions_invalid'); }
                            $permissions[$key][] = (int)$id;
                        }
                        $permissions[$key] = array_values(array_unique($permissions[$key]));
                    } else { $permissions[$key] = isset($_POST['permission_' . $key]); }
                }
                if (!isset($_POST['permissions_reset'])) {
                    $publication = (string) ($_POST['permission_publication'] ?? '');
                    $permissions = \Portix\Domain\ArticlePermissions::withPublicationChoice($permissions, $publication);
                }
                if (isset($_POST['permissions_reset'])) { $permissions = []; }
                // 1.4.3 (recette du 11 décembre 2026) : enregistrer sans rien changer ne touche plus au
                // compte, sinon la personne était déconnectée pour rien (auth_version incrémentée).
                if (\Portix\Domain\ArticlePermissions::decode((string) json_encode($permissions)) == $account->articlePermissions()) {
                    $this->redirect('Admin-users-edit-' . rawurlencode($pseudo) . '.html?status=updated');
                }
                $this->users->saveArticlePermissions($pseudo, $permissions);
                if ($pseudo === $actor->pseudo()) { $_SESSION['auth_version'] = $this->users->find($pseudo)->authVersion(); }
                $this->logger->audit($actor->pseudo(), 'user.article_permissions', $pseudo, $permissions, $this->requestId);
                $this->redirect('Admin-users-edit-' . rawurlencode($pseudo) . '.html?status=updated');
            } catch (RuntimeException $error) {
                http_response_code(400);
                $this->accountForm($template, $this->draftFromAccount($account), $account, $this->translator->exception($error));
            }
            return;
        }
        if ($action === 'role') {
            $this->changeRole($template, $arguments, $actor);
            return;
        }
        if ($action === 'resetlink') {
            $this->sendResetLink($template, $arguments, $actor);
            return;
        }
        if ($action === 'password') {
            $this->changePassword($template, $arguments, $actor);
            return;
        }
        if ($action === 'delete') {
            $this->delete($template, $arguments, $actor);
            return;
        }

        $this->notFound($template);
    }

    private function listing(\Portix\View\Template $template, UserAccount $actor, string $error = ''): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));
        $role = strtolower(trim((string) ($_GET['role'] ?? 'all')));
        if (!in_array($role, ['all', 'admin', 'redactor'], true)) {
            $role = 'all';
        }
        if ($this->length($query) > 100) {
            $query = $this->slice($query, 100);
        }
        $rows = $this->users->searchForAdministration($query, $role);
        $message = $error !== '' ? $error : $this->statusMessage((string) ($_GET['status'] ?? ''));

        $template->setSlot('main', './var/admin/templates/users-list.tpl');
        $template->set('users_message', $message);
        $template->set('users_query', $query);
        $template->set('users_total', (string) $this->users->count());
        $template->set('users_admin_count', (string) $this->users->countAdmins());
        $template->set('users_redactor_count', (string) $this->users->countRedactors());
        $template->set('users_role_filter', $role);
        $template->set('users_filter_all_active', $role === 'all' ? '1' : '0');
        $template->set('users_filter_admin_active', $role === 'admin' ? '1' : '0');
        $template->set('users_filter_redactor_active', $role === 'redactor' ? '1' : '0');
        $template->set('users_filter_all_current', $role === 'all' ? 'is-current' : '');
        $template->set('users_filter_admin_current', $role === 'admin' ? 'is-current' : '');
        $template->set('users_filter_redactor_current', $role === 'redactor' ? 'is-current' : '');
        $template->set('users_list_title', $this->translator->text(match ($role) {
            'admin' => 'users_list_administrators',
            'redactor' => 'users_list_redactors',
            default => 'users_list_all',
        }));
        $template->set(
            'users_clear_search_url',
            $role === 'all' ? 'Admin-users.html' : 'Admin-users.html?role=' . $role
        );
        $pending = $this->invitations?->pending() ?? [];
        $template->set('inv_pending_count', (string) count($pending));
        foreach ($pending as $invitation) {
            $template->addRow('invpending', [
                'id' => (string) $invitation['id'],
                'first_name' => (string) $invitation['first_name'] !== '' ? (string) $invitation['first_name'] : $this->translator->text('users_name_missing'),
                'email' => (string) $invitation['email'],
                'role_name' => $this->translator->text('role_name_' . (string) $invitation['role']),
                'expires' => substr((string) $invitation['expires_at'], 0, 10),
            ]);
        }
        $template->set('users_has_items', $rows === [] ? '0' : '1');
        $template->set('users_has_query', $query === '' ? '0' : '1');

        foreach ($rows as $row) {
            $pseudo = (string) $row['pseudo'];
            $firstName = trim((string) ($row['first_name'] ?? ''));
            $lastName = trim((string) ($row['last_name'] ?? ''));
            $displayName = trim($firstName . ' ' . $lastName);
            $email = trim((string) ($row['email'] ?? ''));
            $role = \Portix\Domain\UserRole::of(new UserAccount($row));
            $lastLogin = trim((string) ($row['last_login_at'] ?? ''));
            $template->addRow('userrow', [
                'role' => $role,
                'role_name' => $this->translator->text('role_name_' . $role),
                'last_visit' => $lastLogin === '' ? $this->translator->text('users_never') : \Portix\Support\HumanDate::format($lastLogin, $this->translator),
                'mail_warning' => $email === '' ? '1' : '0',
                'pseudo' => $pseudo,
                'pseudo_url' => rawurlencode($pseudo),
                'display_name' => $displayName !== '' ? $displayName : $this->translator->text('users_name_missing'),
                'email' => $email !== '' ? $email : $this->translator->text('users_no_email'),
                'initials' => $this->initials($firstName, $lastName, $pseudo),
                'is_admin' => !empty($row['is_admin']) ? '1' : '0',
                'is_redactor' => !empty($row['is_redactor']) ? '1' : '0',
                'is_self' => $pseudo === $actor->pseudo() ? '1' : '0',
                'can_delete' => $pseudo === $actor->pseudo() ? '0' : '1',
            ]);
        }
    }

    private function create(\Portix\View\Template $template, UserAccount $actor): void
    {
        $draft = [
            'pseudo' => '', 'first_name' => '', 'last_name' => '', 'email' => '',
            'is_admin' => false, 'is_redactor' => true,
        ];
        $message = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $draft = $this->accountInput(true);
                $password = $this->validatedPassword();
                if ($this->users->findCaseInsensitive((string) $draft['pseudo']) !== null) {
                    throw new RuntimeException('users_pseudo_exists');
                }
                if (filter_var((string) $draft['email'], FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException('users_invitation_email_invalid');
                }
                $this->assertEmailFree((string) $draft['email'], (string) $draft['pseudo']);
                $this->users->create(
                    (string) $draft['pseudo'],
                    password_hash($password, PASSWORD_DEFAULT),
                    (string) $draft['email'],
                    (string) $draft['last_name'],
                    (string) $draft['first_name'],
                    (bool) $draft['is_admin'],
                    (bool) $draft['is_redactor']
                );
                $this->logger->audit(
                    $actor->pseudo(),
                    'user.create',
                    (string) $draft['pseudo'],
                    ['admin' => (bool) $draft['is_admin'], 'redactor' => (bool) $draft['is_redactor']],
                    $this->requestId
                );
                $this->redirect('Admin-users.html?status=created');
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
                $draft = $this->draftFromPost($draft, true);
            }
        }

        $this->accountForm($template, $draft, null, $message);
    }

    /** @param list<string> $arguments */
    private function edit(\Portix\View\Template $template, array $arguments, UserAccount $actor): void
    {
        try {
            $pseudo = $this->pseudoFromRoute($arguments);
        } catch (RuntimeException) {
            $this->notFound($template);
            return;
        }
        $account = $this->users->find($pseudo);
        if ($account === null) {
            $this->notFound($template);
            return;
        }

        $draft = $this->draftFromAccount($account);
        $message = $this->statusMessage((string) ($_GET['status'] ?? ''));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $draft = $this->accountInput(false);
                $draft['pseudo'] = $pseudo;
                if ($pseudo === $actor->pseudo() && !(bool) $draft['is_admin']) {
                    throw new RuntimeException('users_self_admin');
                }
                if ($account->isAdmin() && !(bool) $draft['is_admin']) {
                    \PortixSecurity::requireIntervention($actor, 'Admin-users-edit-' . rawurlencode($pseudo) . '.html');
                }
                $this->assertEmailFree((string) $draft['email'], $pseudo);
                $this->users->updateAccount(
                    $pseudo,
                    (string) $draft['last_name'],
                    (string) $draft['first_name'],
                    (string) $draft['email'],
                    (bool) $draft['is_admin'],
                    (bool) $draft['is_redactor']
                );
                $this->logger->audit(
                    $actor->pseudo(),
                    'user.update',
                    $pseudo,
                    ['admin' => (bool) $draft['is_admin'], 'redactor' => (bool) $draft['is_redactor']],
                    $this->requestId
                );
                $this->redirect('Admin-users-edit-' . rawurlencode($pseudo) . '.html?status=updated');
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
                $draft = $this->draftFromPost($draft, false);
            }
        }

        $this->accountForm($template, $draft, $account, $message);
    }

    /** @param list<string> $arguments */
    private function changeRole(\Portix\View\Template $template, array $arguments, UserAccount $actor): void
    {
        $pseudo = $this->pseudoFromRoute($arguments);
        $account = $this->users->find($pseudo);
        if ($account === null) { $this->notFound($template); return; }
        $back = 'Admin-users-edit-' . rawurlencode($pseudo) . '.html';
        try {
            \PortixSecurity::requirePostWithCsrf();
            $role = (string) ($_POST['role'] ?? '');
            $values = \Portix\Domain\UserRole::apply($role);
            $becomesAdmin = (bool) $values['is_admin'];
            if ($pseudo === $actor->pseudo() && !$becomesAdmin) {
                throw new RuntimeException('users_self_admin');
            }
            if ($becomesAdmin !== $account->isAdmin()) {
                \PortixSecurity::requireIntervention($actor, $back);
            }
            $this->users->updateAccount($pseudo, $account->lastName(), $account->firstName(), $account->email(), $becomesAdmin, true);
            $this->users->saveArticlePermissions($pseudo, (array) json_decode((string) $values['article_permissions'], true));
            if ($pseudo === $actor->pseudo()) { $_SESSION['auth_version'] = $this->users->find($pseudo)->authVersion(); }
            $this->logger->audit($actor->pseudo(), 'user.role', $pseudo, ['role' => $role], $this->requestId);
            $this->redirect($back . '?status=updated');
        } catch (RuntimeException $error) {
            http_response_code(400);
            $this->accountForm($template, $this->draftFromAccount($account), $account, $this->translator->exception($error));
        }
    }

    /** Issues a 7-day password link for a person; the link is shown once, and mailed when a sender is set. */
    private function sendResetLink(\Portix\View\Template $template, array $arguments, UserAccount $actor): void
    {
        $pseudo = $this->pseudoFromRoute($arguments);
        $account = $this->users->find($pseudo);
        if ($account === null) { $this->notFound($template); return; }
        $back = 'Admin-users-edit-' . rawurlencode($pseudo) . '.html';
        try {
            \PortixSecurity::requirePostWithCsrf();
            require_once './var/modules/UserZone/src/PasswordResetRepository.php';
            $token = bin2hex(random_bytes(32));
            (new \PortixModule\UserZone\PasswordResetRepository($this->users->connection()))->issue($pseudo, hash('sha256', $token), 604800);
            $siteUrl = InvitationAdminController::siteUrlFrom($this->config);
            $link = $siteUrl . '/reset-password.html?token=' . rawurlencode($token);
            $_SESSION['reset_link_flash'] = ['pseudo' => $pseudo, 'link' => $link];
            $this->logger->audit($actor->pseudo(), 'user.reset_link', $pseudo, [], $this->requestId);
            $this->redirect($back . '?status=reset_link');
        } catch (RuntimeException $error) {
            http_response_code(400);
            $this->accountForm($template, $this->draftFromAccount($account), $account, $this->translator->exception($error));
        }
    }

    /** @param list<string> $arguments */
    private function changePassword(\Portix\View\Template $template, array $arguments, UserAccount $actor): void
    {
        try {
            $pseudo = $this->pseudoFromRoute($arguments);
        } catch (RuntimeException) {
            $this->notFound($template);
            return;
        }
        $account = $this->users->find($pseudo);
        if ($account === null) {
            $this->notFound($template);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            $this->accountForm(
                $template,
                $this->draftFromAccount($account),
                $account,
                $this->translator->text('security_post_required')
            );
            return;
        }

        try {
            \PortixSecurity::requirePostWithCsrf();
            $password = $this->validatedPassword();
            $this->users->updatePassword($pseudo, password_hash($password, PASSWORD_DEFAULT));
            $updated = $this->users->find($pseudo);
            if ($pseudo === $actor->pseudo() && $updated !== null) {
                session_regenerate_id(true);
                $_SESSION['auth_version'] = $updated->authVersion();
            }
            $this->logger->audit($actor->pseudo(), 'user.password_reset', $pseudo, [], $this->requestId);
            $this->redirect('Admin-users-edit-' . rawurlencode($pseudo) . '.html?status=password');
        } catch (RuntimeException $error) {
            $this->accountForm(
                $template,
                $this->draftFromAccount($account),
                $account,
                $this->translator->exception($error)
            );
        }
    }

    /** @param list<string> $arguments */
    private function delete(\Portix\View\Template $template, array $arguments, UserAccount $actor): void
    {
        try {
            \PortixSecurity::requirePostWithCsrf();
            \PortixSecurity::requireIntervention($actor, 'Admin-users.html');
            $pseudo = $this->pseudoFromRoute($arguments);
            if ($pseudo === $actor->pseudo()) {
                throw new RuntimeException('users_self_delete');
            }
            $account = $this->users->find($pseudo);
            if ($account === null) {
                throw new RuntimeException('users_not_found');
            }
            if ($account->isAdmin() && $this->users->countAdmins() <= 1) {
                throw new RuntimeException('users_last_admin');
            }
            $this->users->delete($pseudo);
            $this->logger->audit($actor->pseudo(), 'user.delete', $pseudo, [], $this->requestId);
            $this->redirect('Admin-users.html?status=deleted');
        } catch (RuntimeException $error) {
            http_response_code(400);
            $this->listing($template, $actor, $this->translator->exception($error));
        }
    }

    /** @param array<string, mixed> $draft */
    private function accountForm(
        \Portix\View\Template $template,
        array $draft,
        ?UserAccount $account,
        string $message
    ): void {
        $isNew = $account === null;
        $pseudo = $isNew ? (string) $draft['pseudo'] : $account->pseudo();
        $encodedPseudo = rawurlencode($pseudo);
        $template->setSlot('main', './var/admin/templates/users-form.tpl');
        $template->set('users_message', $message);
        $template->set('users_is_new', $isNew ? '1' : '0');
        $template->set('users_is_edit', $isNew ? '0' : '1');
        $template->set('users_can_delete', !$isNew && $pseudo !== (string) ($_SESSION['user_nick'] ?? '') ? '1' : '0');
        $template->set('users_is_self', !$isNew && $pseudo === (string) ($_SESSION['user_nick'] ?? '') ? '1' : '0');
        $template->set('users_form_title', $this->translator->text($isNew ? 'users_form_new' : 'users_form_edit'));
        $template->set('users_form_intro', $this->translator->text($isNew ? 'users_form_new_help' : 'users_form_edit_help'));
        $template->set('users_form_action', $isNew ? 'Admin-users-new.html' : 'Admin-users-edit-' . $encodedPseudo . '.html');
        $template->set('users_password_action', 'Admin-users-password-' . $encodedPseudo . '.html');
        $template->set('users_delete_action', 'Admin-users-delete-' . $encodedPseudo . '.html');
        $template->set('users_pseudo_value', (string) $draft['pseudo']);
        $template->set('users_first_name_value', (string) $draft['first_name']);
        $template->set('users_last_name_value', (string) $draft['last_name']);
        $template->set('users_email_value', (string) $draft['email']);
        $template->set('users_admin_checked', !empty($draft['is_admin']) ? '1' : '0');
        $template->set('users_redactor_checked', !empty($draft['is_redactor']) ? '1' : '0');
        $permissions = $account?->articlePermissions() ?? \Portix\Domain\ArticlePermissions::DEFAULTS;
        $template->set('users_role_action', 'Admin-users-role-' . $encodedPseudo . '.html');
        $template->set('users_resetlink_action', 'Admin-users-resetlink-' . $encodedPseudo . '.html');
        $currentRole = $account === null ? \Portix\Domain\UserRole::REDACTOR : \Portix\Domain\UserRole::of($account);
        $template->set('users_current_role_name', $this->translator->text('role_name_' . $currentRole));
        foreach (\Portix\Domain\UserRole::CHOICES as $choice) {
            $template->set('role_checked_' . $choice, $choice === $currentRole ? '1' : '0');
            $template->set('role_label_' . $choice, $this->translator->text('role_name_' . $choice));
            $template->set('role_help_' . $choice, $this->translator->text('role_desc_' . $choice));
        }
        $flash = $_SESSION['reset_link_flash'] ?? null;
        unset($_SESSION['reset_link_flash']);
        $showLink = is_array($flash) && !$isNew && ($flash['pseudo'] ?? '') === $pseudo;
        $template->set('users_reset_link_on', $showLink ? '1' : '0');
        $template->set('users_reset_link_value', $showLink ? (string) $flash['link'] : '');
        $template->set('users_permissions_action', 'Admin-users-permissions-' . $encodedPseudo . '.html');
        $template->set('users_publication_direct', !empty($permissions['publish']) && !empty($permissions['edit_published']) ? '1' : '0');
        foreach ($permissions as $key => $value) {
            if ($key !== 'categories') { $template->set('permission_' . $key, $value ? '1' : '0'); }
        }
        foreach ($this->users->articleCategories() as $category) {
            $template->addRow('permissioncategory', ['id' => (string)$category['id'], 'name' => (string)$category['name'], 'checked' => in_array((int)$category['id'], $permissions['categories'], true) ? '1' : '0']);
        }

    }

    /**
     * « Mot de passe oublié » only works when an address belongs to a single account: a shared
     * address would lock both people out (audit of 1 December 2026).
     */
    private function assertEmailFree(string $email, string $pseudo): void
    {
        if ($email !== '' && $this->users->emailBelongsToAnother($email, $pseudo)) {
            throw new RuntimeException('users_email_exists');
        }
    }

    /** @return array{pseudo:string,first_name:string,last_name:string,email:string,is_admin:bool,is_redactor:bool} */
    private function accountInput(bool $includePseudo): array
    {
        $pseudo = $includePseudo ? trim((string) ($_POST['pseudo'] ?? '')) : '';
        $firstName = trim(strip_tags((string) ($_POST['first_name'] ?? '')));
        $lastName = trim(strip_tags((string) ($_POST['last_name'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));
        $admin = isset($_POST['is_admin']);
        $redactor = isset($_POST['is_redactor']);

        if (($includePseudo && preg_match('/^[A-Za-z0-9_.-]{2,64}$/', $pseudo) !== 1)
            || $this->length($firstName) > 100
            || $this->length($lastName) > 100
            || $this->length($email) > 254
            || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw new RuntimeException('users_invalid_identity');
        }
        if (!$admin && !$redactor) {
            throw new RuntimeException('users_role_required');
        }

        return [
            'pseudo' => $pseudo,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'is_admin' => $admin,
            'is_redactor' => $redactor,
        ];
    }

    private function validatedPassword(): string
    {
        $password = (string) ($_POST['password'] ?? '');
        $confirmation = (string) ($_POST['password_confirm'] ?? '');
        if (strlen($password) < 12 || strlen($password) > 4096 || !hash_equals($password, $confirmation)) {
            throw new RuntimeException('users_password_requirements');
        }
        return $password;
    }

    /** @param array<string, mixed> $fallback @return array<string, mixed> */
    private function draftFromPost(array $fallback, bool $includePseudo): array
    {
        return [
            'pseudo' => $includePseudo ? trim((string) ($_POST['pseudo'] ?? $fallback['pseudo'])) : (string) $fallback['pseudo'],
            'first_name' => trim(strip_tags((string) ($_POST['first_name'] ?? $fallback['first_name']))),
            'last_name' => trim(strip_tags((string) ($_POST['last_name'] ?? $fallback['last_name']))),
            'email' => trim((string) ($_POST['email'] ?? $fallback['email'])),
            'is_admin' => isset($_POST['is_admin']),
            'is_redactor' => isset($_POST['is_redactor']),
        ];
    }

    /** @return array{pseudo:string,first_name:string,last_name:string,email:string,is_admin:bool,is_redactor:bool} */
    private function draftFromAccount(UserAccount $account): array
    {
        return [
            'pseudo' => $account->pseudo(),
            'first_name' => $account->firstName(),
            'last_name' => $account->lastName(),
            'email' => $account->email(),
            'is_admin' => $account->isAdmin(),
            'is_redactor' => $account->isRedactor(),
        ];
    }

    /** @param list<string> $arguments */
    private function pseudoFromRoute(array $arguments): string
    {
        $pseudo = trim(implode('-', array_slice($arguments, 3)));
        if (preg_match('/^[A-Za-z0-9_.-]{2,64}$/', $pseudo) !== 1) {
            throw new RuntimeException('users_not_found');
        }
        return $pseudo;
    }

    private function statusMessage(string $status): string
    {
        $key = match ($status) {
            'created' => 'users_created',
            'updated' => 'users_updated',
            'password' => 'users_password_changed',
            'deleted' => 'users_deleted',
            'invite_revoked' => 'invite_revoked',
            'invite_failed' => 'invite_failed',
            'reset_link' => 'users_reset_link_ready',
            default => '',
        };
        return $key === '' ? '' : $this->translator->text($key);
    }

    private function initials(string $firstName, string $lastName, string $pseudo): string
    {
        $source = [];
        if ($firstName !== '') {
            $source[] = $firstName;
        }
        if ($lastName !== '') {
            $source[] = $lastName;
        }
        if ($source === []) {
            $source[] = $pseudo;
        }
        $initials = '';
        foreach (array_slice($source, 0, 2) as $part) {
            $initials .= $this->slice($part, 1);
        }
        return function_exists('mb_strtoupper') ? mb_strtoupper($initials, 'UTF-8') : strtoupper($initials);
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function slice(string $value, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }

    private function notFound(\Portix\View\Template $template): void
    {
        http_response_code(404);
        $template->setSlot('main', './var/admin/templates/not-found.tpl');
    }

    private function redirect(string $location): never
    {
        header('Location: ' . $location);
        exit;
    }
}
