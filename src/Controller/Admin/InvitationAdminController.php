<?php
declare(strict_types=1);

namespace Portix\Controller\Admin;

use Portix\Domain\UserAccount;
use Portix\Domain\UserRole;
use Portix\Mail\NativeMailTransport;
use Portix\Observability\EventLogger;
use Portix\Repository\InvitationRepository;
use Portix\Repository\UserRepository;
use Portix\Support\Translator;
use Portix\View\Template;
use RuntimeException;

/** Screens "Inviter quelqu'un" and "Invitation envoyée", and the resend / cancel actions (P3 1.4.0). */
final class InvitationAdminController
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly UserRepository $users,
        private readonly InvitationRepository $invitations,
        private readonly EventLogger $logger,
        private readonly Translator $translator,
        private readonly string $requestId,
        private readonly array $config
    ) {
    }

    /** @param list<string> $arguments */
    public function handle(Template $template, array $arguments, UserAccount $actor, string $action): void
    {
        match ($action) {
            'invite' => $this->invite($template, $actor),
            'invited' => $this->invited($template),
            'resend' => $this->resend($arguments, $actor),
            default => $this->revoke($arguments, $actor),
        };
    }

    private function invite(Template $template, UserAccount $actor): void
    {
        $draft = ['first_name' => '', 'email' => '', 'role' => UserRole::REDACTOR, 'categories' => []];
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $draft = $this->draftFromPost();
                if ($draft['role'] === UserRole::ADMIN) {
                    // Giving full control is as sensitive as removing it.
                    \PortixSecurity::requireConfirmation($actor, 'user.invite_admin');
                }
                if (!in_array($draft['role'], UserRole::CHOICES, true)) {
                    throw new RuntimeException('users_role_invalid');
                }
                $valid = array_map('intval', array_column($this->users->articleCategories(), 'id'));
                if (array_diff($draft['categories'], $valid) !== []) {
                    throw new RuntimeException('users_permissions_invalid');
                }
                $token = $this->invitations->issue(
                    $draft['email'],
                    $draft['first_name'],
                    $draft['role'],
                    $draft['role'] === UserRole::ADMIN ? [] : $draft['categories'],
                    $actor->pseudo()
                );
                $this->deliver($token, $draft, $actor, 'user.invite');
                $this->redirect('Admin-users-invited.html');
            } catch (RuntimeException $caught) {
                $error = $this->translator->exception($caught);
            }
        }

        $template->setSlot('main', './var/admin/templates/users-invite.tpl');
        $template->set('inv_error', $error);
        $template->set('inv_first_name', $draft['first_name']);
        $template->set('inv_email', $draft['email']);
        $template->set('inv_more_open', $draft['categories'] === [] ? '0' : '1');
        foreach (UserRole::CHOICES as $role) {
            $template->set('inv_role_' . $role . '_checked', $draft['role'] === $role ? 'checked' : '');
        }
        foreach ($this->users->articleCategories() as $category) {
            $template->addRow('invcategory', [
                'id' => (string) $category['id'],
                'name' => (string) $category['name'],
                'checked' => in_array((int) $category['id'], $draft['categories'], true) ? 'checked' : '',
            ]);
        }
        $template->set('inv_has_categories', $template->rows('invcategory') === [] ? '0' : '1');
    }

    /**
     * Invitation decided in the configuration assistant and confirmed at its summary (the
     * intervention mode is already open there). Same checks and delivery as the invitation screen;
     * the link is kept in the session for the next screen.
     *
     * @param array{first_name:string,email:string,role:string} $draft
     */
    public function inviteFromAssistant(array $draft, UserAccount $actor): void
    {
        if (!in_array($draft['role'], UserRole::CHOICES, true)) {
            throw new RuntimeException('users_role_invalid');
        }
        $token = $this->invitations->issue($draft['email'], $draft['first_name'], $draft['role'], [], $actor->pseudo());
        $this->deliver($token, $draft, $actor, 'user.invite');
    }

    private function invited(Template $template): void
    {
        $flash = $_SESSION['invitation_flash'] ?? null;
        unset($_SESSION['invitation_flash']);
        if (!is_array($flash)) {
            $this->redirect('Admin-users.html');
        }
        $template->setSlot('main', './var/admin/templates/users-invited.tpl');
        $template->set('inv_email', (string) $flash['email']);
        $template->set('inv_first_name', (string) $flash['first_name']);
        $template->set('inv_role_name', $this->translator->text('role_name_' . (string) $flash['role']));
        $template->set('inv_link', (string) $flash['link']);
        $template->set('inv_mail_sent', $flash['mail'] === 'sent' ? '1' : '0');
        $template->set('inv_mail_reason', $this->translator->text('invite_mail_' . (string) $flash['mail']));
    }

    /** @param list<string> $arguments */
    private function resend(array $arguments, UserAccount $actor): void
    {
        try {
            \PortixSecurity::requirePostWithCsrf();
            $id = (int) ($arguments[3] ?? 0);
            $row = $this->pendingRow($id);
            $token = $this->invitations->resend($id, $actor->pseudo());
            $this->deliver($token, [
                'first_name' => (string) $row['first_name'], 'email' => (string) $row['email'], 'role' => (string) $row['role'],
            ], $actor, 'user.invite_resend');
            $this->redirect('Admin-users-invited.html');
        } catch (RuntimeException $caught) {
            $this->redirect('Admin-users.html?status=invite_failed');
        }
    }

    /** @param list<string> $arguments */
    private function revoke(array $arguments, UserAccount $actor): void
    {
        try {
            \PortixSecurity::requirePostWithCsrf();
            $id = (int) ($arguments[3] ?? 0);
            $row = $this->pendingRow($id);
            if ($this->invitations->revoke($id)) {
                $this->logger->audit($actor->pseudo(), 'user.invite_revoke', (string) $row['email'], [], $this->requestId);
            }
        } catch (RuntimeException $caught) {
            $this->redirect('Admin-users.html?status=invite_failed');
        }
        $this->redirect('Admin-users.html?status=invite_revoked');
    }

    /** @return array<string, mixed> */
    private function pendingRow(int $id): array
    {
        foreach ($this->invitations->pending() as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }
        throw new RuntimeException('users_invitation_unknown');
    }

    /** @return array{first_name:string,email:string,role:string,categories:list<int>} */
    private function draftFromPost(): array
    {
        $categories = $_POST['categories'] ?? [];
        $ids = [];
        foreach (is_array($categories) ? $categories : [] as $id) {
            if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }
        return [
            'first_name' => mb_substr(trim(strip_tags((string) ($_POST['first_name'] ?? ''))), 0, 100),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'role' => (string) ($_POST['role'] ?? UserRole::REDACTOR),
            'categories' => array_values(array_unique($ids)),
        ];
    }

    /**
     * Sends the e-mail when the site can send one, and keeps the link for the next screen in any case:
     * a failed e-mail must never lose the invitation.
     *
     * @param array{first_name:string,email:string,role:string} $invitation
     */
    private function deliver(string $token, array $invitation, UserAccount $actor, string $event): void
    {
        $siteUrl = $this->siteUrl();
        $link = $siteUrl . '/invitation.html?t=' . rawurlencode($token);
        $siteTitle = (string) ($this->config['title'] ?? 'P3');
        $senderName = trim((string) ($this->config['mail_sender_name'] ?? '')) ?: $siteTitle;
        $senderEmail = trim((string) ($this->config['mail_sender_email'] ?? ''));
        $mail = 'not_configured';
        if ($senderEmail === '') {
            (new \Portix\Mail\MailStatus())->recordMissingSender();
        }
        if ($senderEmail !== '') {
            $inviter = trim($actor->firstName() . ' ' . $actor->lastName()) ?: $actor->pseudo();
            $body = sprintf($this->translator->text('invite_mail_intro'), $inviter, $siteTitle,
                    $this->translator->text('role_name_' . $invitation['role'])) . "\n\n"
                . $this->translator->text('invite_mail_instruction') . "\n" . $link . "\n\n"
                . $this->translator->text('invite_mail_ignore');
            $mail = (new NativeMailTransport())->send(
                $invitation['email'],
                $siteTitle . ' — ' . $this->translator->text('invite_mail_subject'),
                $body,
                $senderName,
                $senderEmail
            ) ? 'sent' : 'failed';
        }
        $_SESSION['invitation_flash'] = [
            'email' => $invitation['email'], 'first_name' => $invitation['first_name'],
            'role' => $invitation['role'], 'link' => $link, 'mail' => $mail,
        ];
        $this->logger->audit($actor->pseudo(), $event, $invitation['email'], ['role' => $invitation['role'], 'mail' => $mail], $this->requestId);
    }

    public function siteUrl(): string
    {
        return self::siteUrlFrom($this->config);
    }

    /** @param array<string, mixed> $config */
    public static function siteUrlFrom(array $config): string
    {
        $configured = rtrim(trim((string) ($config['site_url'] ?? '')), '/');
        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($configured, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return $configured;
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (preg_match('/^[A-Za-z0-9.\-]+(:[0-9]{1,5})?$/D', $host) !== 1) {
            $host = 'localhost';
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $directory = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        return ($https ? 'https' : 'http') . '://' . $host . ($directory === '.' ? '' : $directory);
    }

    private function redirect(string $location): never
    {
        header('Location: ' . $location, true, 303);
        exit;
    }
}
