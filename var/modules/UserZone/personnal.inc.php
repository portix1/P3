<?php
if (!empty($_SESSION['authenticated']) && isset($user) && $user->pseudo() !== '') {
    $template->setSlot('main', './var/modules/UserZone/templates/changeinfo.tpl');

    if (isset($_POST['name'])) {
        try {
        PortixSecurity::requirePostWithCsrf();
        $passwordChanged = false;
        $lastName = trim((string) $_POST['name']);
        if ($lastName === '') {
            $template->addRow('warning', array('message' => $_LANG['emptyname']));
            $lastName = $user->lastName();
        }

        $firstName = trim((string) ($_POST['firstname'] ?? ''));
        if ($firstName === '') {
            $template->addRow('warning', array('message' => $_LANG['emptyfirstname']));
            $firstName = $user->firstName();
        }

        // The current password is checked at most once per request, with the same limits as the login.
        $currentPasswordState = null;
        $currentPasswordConfirmed = static function () use (&$currentPasswordState, $user, $template, $translator): bool {
            if ($currentPasswordState !== null) {
                return $currentPasswordState;
            }
            $remaining = PortixSecurity::reserveLoginAttempt($user->pseudo());
            if ($remaining > 0) {
                $template->addRow('warning', array('message' => $translator->text('login_wait_prefix')
                    . $remaining . $translator->text('login_wait_suffix')));
                return $currentPasswordState = false;
            }
            $currentPasswordState = isset($_POST['oldpass']) && $user->verifyPassword((string) $_POST['oldpass']);
            if (!$currentPasswordState) {
                PortixSecurity::recordLoginFailure($user->pseudo());
            } else {
                PortixSecurity::clearLoginFailures($user->pseudo());
            }
            return $currentPasswordState;
        };

        $email = trim((string) ($_POST['mail'] ?? ''));
        $emailChanged = false;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $template->addRow('warning', array('message' => $translator->text('profile_invalid_email')));
            $email = $user->email();
        } elseif (strcasecmp($email, $user->email()) !== 0) {
            // A stolen session must not be enough to take the account over through "forgotten password".
            if (!$currentPasswordConfirmed()) {
                $template->addRow('warning', array('message' => $translator->text('profile_email_password_required')));
                $email = $user->email();
            } elseif ($repositories->users()->emailBelongsToAnother($email, $user->pseudo())) {
                $template->addRow('warning', array('message' => $translator->text('profile_email_taken')));
                $email = $user->email();
            } else {
                $emailChanged = true;
            }
        }
        $repositories->users()->updateProfile($user->pseudo(), $lastName, $firstName, $email);
        if ($user->isAdmin() && isset($_POST['notify_review_present'])) {
            $repositories->users()->setReviewNotice($user->pseudo(), isset($_POST['notify_review']));
        }
        if ($emailChanged) {
            $portixEventLogger->audit($user->pseudo(), 'user.email_changed', 'account', [], $requestId);
        }

        if (!empty($_POST['pass1']) || !empty($_POST['pass2'])) {
            if ($currentPasswordConfirmed()) {
                if (isset($_POST['pass1'], $_POST['pass2'])
                    && hash_equals((string) $_POST['pass1'], (string) $_POST['pass2'])
                    && strlen((string) $_POST['pass2']) >= 12) {
                    $repositories->users()->updatePassword(
                        $user->pseudo(),
                        password_hash((string) $_POST['pass2'], PASSWORD_DEFAULT)
                    );
                    $passwordChanged = true;
                } else {
                    $template->addRow(
                        'warning',
                        array('message' => $translator->text('profile_password_requirements'))
                    );
                }
            } else {
                $template->addRow('warning', array('message' => $_LANG['badpass']));
            }
        }
        $user = $repositories->users()->find($user->pseudo()) ?? $user;
        if ($passwordChanged) {
            session_regenerate_id(true);
            $portixEventLogger->audit($user->pseudo(), 'user.password_changed', 'account', [], $requestId);
        }
        $_SESSION['auth_version'] = $user->authVersion();
        $template->set('usrmsg', $_LANG['updateok']);
        } catch (RuntimeException $error) {
            $template->addRow('warning', array('message' => $translator->exception($error)));
        }
    }

    $template->set('usrname', $user->lastName());
    $template->set('usrfirstname', $user->firstName());
    $template->set('usrmail', $user->email());
    $template->set('usr_is_admin', $user->isAdmin() ? '1' : '0');
    $template->set('usr_notify_review', $user->isAdmin() && $repositories->users()->wantsReviewNotice($user->pseudo()) ? 'checked' : '');
}
