<?php
// Settings texts of module contact (en).
return [
    'setting_panel_contact_messages_title' => "Messages received",
    'setting_panel_contact_messages_intro' => "When a visitor writes to you through the contact form, these settings decide who gets the alert, under which name you reply, and how long deleted messages stay recoverable.",
    'setting_contact_recipient_name_default' => "The site team",
    'setting_contact_recipient_name_label' => "Recipient name",
    'setting_contact_recipient_name_question' => "Under which name do visitors write to you?",
    'setting_contact_recipient_name_help' => "Name shown in the contact form (120 characters at most).",
    'setting_contact_recipient_name_teaching' => "This is the name the visitor sees on the contact page, for example “Write to Lea” or “Contact the club team”. It helps the person writing know who they are addressing.\n\nPick a simple name matching the person or service that really reads the messages.\n\nIf in doubt, keep “The site team”.",
    'setting_contact_notification_email_label' => "Address that receives alerts",
    'setting_contact_notification_email_question' => "At which e-mail address do you want to be told of a new message?",
    'setting_contact_notification_email_help' => "Required. An alert is sent to this address for every new message.",
    'setting_contact_notification_email_teaching' => "Each time a visitor sends a message, P3 e-mails this address to let you know. You then reply from P3, in “Messages”.\n\nUse an address you really check, such as “contact@mysite.com” or your personal address.\n\nIf in doubt, use your personal address: you can change it later, for example when someone else takes over the messages.",
    'setting_contact_retention_days_label' => "Erase conversations with no activity for (days)",
    'setting_contact_retention_days_question' => "After how long should a conversation with no follow-up be erased?",
    'setting_contact_retention_days_help' => "0 to 3650 days. 0 keeps everything. The conversation goes to the trash first.",
    'setting_contact_retention_days_teaching' => "Your visitors' messages contain their name and address. Keeping them forever helps nobody.\n\nAfter this delay with no new message, a conversation you have read goes to the trash, then it is erased. An unread conversation stays.\n\nIf in doubt, keep 365 days. Use 0 to never erase anything.",
    'setting_contact_trash_retention_days_label' => "Keep deleted messages (days)",
    'setting_contact_trash_retention_days_question' => "How long should a deleted message be kept before it is erased for good?",
    'setting_contact_trash_retention_days_help' => "From 1 to 3650 days. After that the message is permanently erased.",
    'setting_contact_trash_retention_days_teaching' => "A deleted message is not lost right away: it goes to the bin, where you can recover it if you made a mistake. This setting says for how many days it stays there before being permanently erased.\n\nThe longer the delay, the more time you have to fix a mistake; the shorter, the less personal data of your visitors you keep.\n\nIf in doubt, keep 30 days.",
];
