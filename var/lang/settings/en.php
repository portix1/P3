<?php
// Engine setting texts (label, wizard question, help, teaching text). Loaded by the administration only.
return [
    'setting_error_required' => 'This field is required.',
    'setting_error_too_long' => 'This text is too long: %d characters at most.',
    'setting_error_invalid' => 'This value is not valid.',
    'setting_error_email' => 'This e-mail address is not valid.',
    'setting_error_url' => 'This address is not valid. It must start with http:// or https://.',
    'setting_error_choice' => 'This choice is not offered.',
    'setting_error_number' => 'This number is not valid or is outside the allowed limits.',
    'setting_more' => 'Learn more',

    'setting_panel_identity_intro' => 'Your site’s name, its address, its language and the page a visitor sees on arrival: the few settings that make the site yours.',
    'setting_panel_seo_intro' => 'These settings decide what appears when your site shows up in a search engine, or when someone shares a link on social media. None is required: P3 manages with the site name and description.',
    'setting_panel_mail_intro' => 'When P3 sends a message (an invitation, a password reset, the reply to a contact form), it sends it under this name and from this address.',
    'setting_panel_appearance_intro' => 'The theme decides how your site looks: colours, fonts, layout. Changing theme deletes nothing: your pages and articles stay exactly the same.',

    'setting_conftitle_label' => 'Site name',
    'setting_conftitle_question' => 'What is your site called?',
    'setting_conftitle_help' => 'Name shown in the header and in page titles.',
    'setting_conftitle_teaching' => "This is the name visitors see at the top of every page and in their browser tab. It also appears when someone shares a link to your site.\n\nExamples: “Martin Bakery”, “Lea’s Blog”, “Lormont Tennis Club”, “Dr Durand’s Surgery”.\n\nIf in doubt, pick the name you would give over the phone. You can change it at any time.",

    'setting_site_url_label' => 'Public site address',
    'setting_site_url_question' => 'At what address do visitors find your site?',
    'setting_site_url_help' => 'Full address, without a trailing slash. Example: https://www.mysite.com',
    'setting_site_url_teaching' => "This is the address you type in a browser to reach your site, starting with “https://”. P3 uses it to write full links in e-mails, in the sitemap and in sharing previews.\n\nIf your site answers on several addresses (with and without “www”), enter the one you want search engines to show.\n\nIf in doubt, or if the site is not online yet, leave it empty: come back to this field once the site is published.",

    'setting_site_description_label' => 'General description',
    'setting_site_description_question' => 'How would you introduce your site in one or two sentences?',
    'setting_site_description_help' => 'Fallback description for pages with no summary of their own (320 characters at most).',
    'setting_site_description_teaching' => "Search engines often show a short description under a site’s title. This sentence is used when a page has not written its own.\n\nSay what your site does and for whom, as if explaining it to a neighbour. Examples: “Bread, pastries and cakes baked every morning in Namur.” or “Travel notes and tips for packing light.”\n\nIf in doubt, one clear sentence beats three sentences full of buzzwords.",

    'setting_langage_label' => 'Language',
    'setting_langage_question' => 'In which language is the site displayed?',
    'setting_langage_help' => 'Language of the fixed texts: buttons, messages, menus.',
    'setting_langage_teaching' => "This language sets the texts P3 writes itself: buttons, messages, menus. It does not translate your articles, which you write in whatever language you like.\n\nThe languages offered are those installed on your site. If in doubt, keep your readers’ language.",

    'setting_defpage_label' => 'Default page',
    'setting_defpage_question' => 'What does a visitor see on arriving at your site?',
    'setting_defpage_help' => 'Address of the page shown on the home page. You may paste a relative or full address; only the local page is kept.',
    'setting_defpage_teaching' => "This is the first page seen by someone who simply types your site’s address: the list of your posts, an introduction page, the contact page.\n\nTo choose it, open the page on your site, copy its address and paste it here. Only the page name is kept, for example “presentation.html”.\n\nIf in doubt, keep “news.html”: the list of your latest posts. You can then build a richer home page with “Compose the home page”.",

    'setting_seo_home_title_label' => 'Home page title in search engines',
    'setting_seo_home_title_question' => 'Which title do you want shown on Google for your home page?',
    'setting_seo_home_title_help' => 'Optional. Leave empty to use the site name.',
    'setting_seo_home_title_teaching' => "This is the clickable blue line in search results, above the description. It applies to your home page only; other pages have their own title.\n\nA good title says in a few words what people will find: “Martin Bakery — sourdough bread in Namur”. Stay under 60 characters, beyond that the engine cuts the end.\n\nIf in doubt, leave empty: P3 will use the site name.",

    'setting_seo_home_description_label' => 'Home page description in search engines',
    'setting_seo_home_description_question' => 'What do you want to say under that title to make people click?',
    'setting_seo_home_description_help' => 'Optional. Leave empty to use the general description (170 characters at most).',
    'setting_seo_home_description_teaching' => "This is the small grey text under the title in search results. It does not change your ranking, but it greatly affects whether people click.\n\nTalk about what the visitor will find, not about yourself. Example: “Opening hours, this week’s menu and how to order before 10 am.”\n\nIf in doubt, leave empty: the site’s general description will be used.",

    'setting_seo_default_author_label' => 'Default author',
    'setting_seo_default_author_question' => 'Who signs the content when no author is given?',
    'setting_seo_default_author_help' => 'Optional. Name used when a piece of content gives no author of its own.',
    'setting_seo_default_author_teaching' => "Search engines like to know who is behind a piece of content. When an article gives no author, this name is used instead.\n\nIt can be a person (“Lea Dupont”) or the name of your organisation (“The club team”).\n\nIf in doubt, leave empty.",

    'setting_seo_publisher_name_label' => 'Site publisher',
    'setting_seo_publisher_name_question' => 'What is the name of the person or organisation publishing the site?',
    'setting_seo_publisher_name_help' => 'Optional. Leave empty to use the site name.',
    'setting_seo_publisher_name_teaching' => "This is the name of whoever publishes the site, as given to search engines. It may differ from the site name: the site “Lea’s Blog” is published by “Lea Dupont”, the site “Park Stables” by “Park Stables Ltd”.\n\nIf in doubt, leave empty: the site name will be used.",

    'setting_seo_publisher_logo_label' => 'Publisher logo',
    'setting_seo_publisher_logo_question' => 'What is your logo?',
    'setting_seo_publisher_logo_help' => 'Optional. Full address or local path of the logo image.',
    'setting_seo_publisher_logo_teaching' => "This logo is given to search engines, which may show it next to your site. Choose a square or nearly square image that stays readable when small.\n\nTo set it, upload the image to the media library, then copy its path here (it starts with “var/uploads/images/”).\n\nIf you have no logo, leave empty: the site works just as well.",

    'setting_seo_default_image_label' => 'Default sharing image',
    'setting_seo_default_image_question' => 'Which image do you want to show when a link to your site is shared?',
    'setting_seo_default_image_help' => 'Optional. Used when a piece of content has no image of its own.',
    'setting_seo_default_image_teaching' => "When someone pastes a link to your site in a message or on social media, a thumbnail appears. This image is used when the shared page has none of its own.\n\nChoose a wide image (about 1200 × 630 pixels) with little text. Upload it to the media library then copy its path here, for example “var/uploads/images/share.webp”.\n\nIf in doubt, leave empty: links will show without a thumbnail.",

    'setting_seo_x_account_label' => 'Site X account',
    'setting_seo_x_account_question' => 'Does your site have an X (formerly Twitter) account?',
    'setting_seo_x_account_help' => 'Optional. Account name without the @ sign. Leave empty if you have none.',
    'setting_seo_x_account_invalid' => 'The X account must contain 1 to 15 letters, digits or underscores, without spaces.',
    'setting_seo_x_account_teaching' => "If your site has an X account, enter its name here: it will be mentioned in sharing previews, tying messages to your account.\n\nWrite the name without the @ sign: “mysite”, not “@mysite”. It may contain letters, digits and underscores, 15 characters at most.\n\nIf you have no account, leave empty.",

    'setting_mail_sender_name_label' => 'Sender name for site e-mails',
    'setting_mail_sender_name_question' => 'Under which name should the site’s e-mails be sent?',
    'setting_mail_sender_name_help' => 'Name shown as the sender in every e-mail sent by P3.',
    'setting_mail_sender_name_teaching' => "This is the name recipients see in their inbox: “Martin Bakery” rather than a technical address. It is used for invitations, forgotten passwords and replies from the contact form.\n\nChoose a name your correspondents will recognise at once.\n\nIf in doubt, use the site name.",

    'setting_mail_sender_email_label' => 'Sender address for site e-mails',
    'setting_mail_sender_email_question' => 'From which e-mail address do the site’s messages go out?',
    'setting_mail_sender_email_help' => 'Valid address, allowed by your mail server.',
    'setting_mail_sender_email_teaching' => "This is the address shown as the sender. It must exist and be allowed by the service hosting your site, otherwise messages may land in spam, or not leave at all.\n\nSafest: an address on your own domain name, such as “contact@mysite.com”. An address from another provider (gmail, outlook…) is more often rejected.\n\nIf in doubt, ask whoever hosts your site which address to use.",

    'setting_templ_label' => 'Theme',
    'setting_templ_question' => 'What look do you want for your site?',
    'setting_templ_help' => 'The theme does not change the administration interface.',
    'setting_templ_teaching' => "A theme is a complete look: colours, fonts, page layout. You can change it whenever you like without losing anything: your texts and images stay the same.\n\nThe theme inventory, further down the Appearance page, tells you for each one whether it is compatible with your version of P3.\n\nIf in doubt, keep “Modern”, the default theme, plain and readable on a phone.",
];
