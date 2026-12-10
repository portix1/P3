<?php
// Settings texts of module insights (en).
return [
    'setting_panel_insights_audience_title' => "Statistics and logs",
    'setting_panel_insights_audience_intro' => "P3 can count visits to your site, with no cookie and no personal data, and keep a log of what happens. These settings say what is counted and for how long it is kept.",
    'setting_insights_mode_label' => "Audience measurement",
    'setting_insights_mode_question' => "Do you want to count visits to your site?",
    'setting_insights_mode_help' => "No cookie, and visitors’ addresses are not recorded.",
    'setting_insights_mode_option_daily' => "Yes, count visits day by day",
    'setting_insights_mode_option_off' => "No, count nothing",
    'setting_insights_mode_teaching' => "When measurement is on, P3 counts how many people visit each page, where they come from and which content they like most. Nothing is recorded that could identify someone: no cookie, no full address.\n\nThese figures help you understand what your readers look for: “my summer recipes are read ten times more than my news”, for instance.\n\nIf in doubt, turn it on: it is discreet, and you can stop it at any time.",
    'setting_insights_robots_label' => "Also count robots",
    'setting_insights_robots_question' => "Do you also want to know which robots visit your site?",
    'setting_insights_robots_help' => "Search engine and AI assistant robots are counted separately, never mixed with visitors.",
    'setting_insights_robots_teaching' => "Many visits to a site are not people but robots: search engines, artificial intelligence assistants, monitoring tools. Ticking this box counts them separately, so you know who is interested in your pages without distorting the number of readers.\n\nThis count adds a little work for your hosting. On a small, busy shared host, untick it.\n\nIf in doubt, leave it ticked.",
    'setting_insights_automated_pages_label' => "Pages per day before a visitor is judged automated",
    'setting_insights_automated_pages_question' => "How many pages per day for a single visitor?",
    'setting_insights_automated_pages_help' => "Beyond this, the visitor is set aside from the totals and counted separately (10 to 5000). A burst of ten or more pages less than five seconds apart is also set aside.",
    'setting_insights_automated_pages_teaching' => "An ordinary reader opens a few pages. A visitor who opens dozens in a day, or about ten within seconds, is almost always a robot posing as a browser. P3 then sets it aside from visitors and page views and counts it separately under “Probable automated traffic”.

The 50 pages per day limit suits most sites. Raise it if your site has long article series that readers go through in one sitting; lower it if you still see page-view spikes with no new visitors.

If in doubt, keep 50.",
    'setting_insights_analytics_days_label' => "Keep statistics (days)",
    'setting_insights_analytics_days_question' => "How long should your visit statistics be kept?",
    'setting_insights_analytics_days_help' => "From 30 to 3650 days.",
    'setting_insights_analytics_days_teaching' => "Statistics older than this are deleted. Two years lets you compare a season with the same season a year earlier.\n\nThe longer you keep them, the richer the comparisons; the shorter, the less data you hold.\n\nIf in doubt, keep 730 days (two years).",
    'setting_insights_application_days_label' => "Keep the technical log (days)",
    'setting_insights_application_days_question' => "How long should the technical incident log be kept?",
    'setting_insights_application_days_help' => "From 7 to 365 days.",
    'setting_insights_application_days_teaching' => "This log records P3’s errors and warnings. It mostly serves whoever troubleshoots the site when something breaks.\n\nA month is almost always enough: a problem is noticed quickly.\n\nIf in doubt, keep 30 days.",
    'setting_insights_audit_days_label' => "Keep the audit log (days)",
    'setting_insights_audit_days_question' => "How long should the record of who did what in the administration be kept?",
    'setting_insights_audit_days_help' => "From 30 to 3650 days.",
    'setting_insights_audit_days_teaching' => "The audit log notes sensitive actions: sign-in, invitation, setting change, deletion. It lets you find who did what and when, for example after a mistake.\n\nA full year is a good compromise for a site run by several people.\n\nIf in doubt, keep 365 days.",
];
