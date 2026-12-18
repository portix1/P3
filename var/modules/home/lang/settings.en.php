<?php
// Settings texts of module home (en).
return [
    'setting_panel_home_settings_title' => "Home page draw and images",
    'setting_panel_home_settings_intro' => "Your home page can feature articles drawn at random, favouring those your visitors read most. These settings decide how that draw works. The home page layout itself (which zones, in which order) is managed day to day in Configuration › Present the site › Compose the home page.",
    'setting_home_days_label' => "Observed period (days)",
    'setting_home_days_question' => "Over how many days should we look at what your visitors read?",
    'setting_home_days_help' => "Between 7 and 90 days. 28 days suits most sites.",
    'setting_home_days_teaching' => "To know which articles people like, the home page looks at visits over the last days. A short period follows the news closely; a long one gives a steadier home page.

If you publish rarely, lengthen the period: otherwise too few visits are counted for the ranking to mean anything.",
    'setting_home_exploration_label' => "Share of chance (%)",
    'setting_home_exploration_question' => "How much of the home page should be left to pure chance?",
    'setting_home_exploration_help' => "Between 20 and 100%. 100% = completely random draw.",
    'setting_home_exploration_teaching' => "Without chance, already popular articles would always stay on top and the others would never be seen. A share of chance gives less-read articles their turn.

50% is a good balance. Choose 100% if you prefer a home page that changes regardless of visits.",
    'setting_home_refresh_minutes_label' => "Refresh (minutes)",
    'setting_home_refresh_minutes_question' => "How often should the displayed selection be renewed?",
    'setting_home_refresh_minutes_help' => "Between 5 and 1,440 minutes (one day).",
    'setting_home_refresh_minutes_teaching' => "Every visitor sees the same selection for this long, then a new draw takes place. Frequent renewal makes the home page livelier; rare renewal spares a small hosting plan.

60 minutes suits most sites.",
    'setting_home_tracking_label' => "Measure views and clicks",
    'setting_home_tracking_question' => "Do you want to know which home page articles are seen and clicked?",
    'setting_home_tracking_help' => "Requires the Statistics module to be active with collection enabled.",
    'setting_home_tracking_teaching' => "This measure feeds the “Home page results” page: how many times each article was actually visible on screen, and how many times it was clicked.

It follows the same exclusions as statistics: signed-in people, browsers asking not to be tracked and known robots are not counted.",
    'setting_home_hide_mobile_images_label' => "Hide images on phones",
    'setting_home_hide_mobile_images_question' => "Do you want to remove home page images on phones?",
    'setting_home_hide_mobile_images_help' => "Computers and tablets keep the images.",
    'setting_home_hide_mobile_images_teaching' => "On a small screen, thumbnails take up room and slow down loading. Without them, the home page shows more titles at once and appears faster, especially on a weak mobile connection.

The phone then does not download the images. Article pages keep their images.",
];
