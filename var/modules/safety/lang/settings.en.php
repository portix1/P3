<?php
// Settings texts of module safety (en).
return [
    'setting_panel_safety_trash_title' => "Bin and history",
    'setting_panel_safety_trash_intro' => "P3 keeps a safety net: what you delete goes to a bin first, and every change to a piece of content is remembered so you can go back. These settings say for how long and how many versions.",
    'setting_safety_trash_days_label' => "Bin duration (days)",
    'setting_safety_trash_days_question' => "How long should deleted items be kept?",
    'setting_safety_trash_days_help' => "From 1 to 90 days.",
    'setting_safety_trash_days_teaching' => "When you delete an article, a page or a file, it is not erased right away: it waits in the bin, from where you can restore it. After this delay, P3 deletes it for good.\n\nIf in doubt, keep 30 days: long enough to notice a mistake, without piling up forever.",
    'setting_safety_trash_never_label' => "Never empty the bin automatically",
    'setting_safety_trash_never_question' => "Do you want to empty the bin yourself, never automatically?",
    'setting_safety_trash_never_help' => "If ticked, the duration above is ignored: only an administrator deletes permanently.",
    'setting_safety_trash_never_teaching' => "By default the bin empties itself after the chosen duration. Switching this on prevents that: nothing is erased until an administrator decides.\n\nIt is safer, but the bin grows over time.\n\nIf in doubt, leave it unticked.",
    'setting_safety_revision_limit_label' => "Versions kept per item",
    'setting_safety_revision_limit_question' => "How many previous versions should be kept for each item?",
    'setting_safety_revision_limit_help' => "From 1 to 100 versions.",
    'setting_safety_revision_limit_teaching' => "At each significant save of an article or a page, P3 remembers the previous version. This setting says how many versions it keeps; beyond that, the oldest disappear.\n\nThis is what lets you go back to what you wrote yesterday, or find a passage deleted by mistake.\n\nIf in doubt, keep 20 versions.",
];
