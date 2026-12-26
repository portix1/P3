<?php
declare(strict_types=1);

foreach (['NewsletterStore', 'NewsletterPermissions', 'NewsletterMailer', 'NewsletterMessage', 'NewsletterSender', 'NewsletterForm', 'NewsletterContents', 'NewsletterDns', 'NewsletterAdminView'] as $newsletterClass) {
    require_once __DIR__ . '/' . $newsletterClass . '.php';
}
