<!doctype html>
<html lang="{{ language_code }}">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="color-scheme" content="light" />
<base href="{{ base_url }}/" />
<title>{{ document_title }}</title>
{% if meta_has_description == "1" %}<meta name="description" content="{{ meta_description }}" />{% endif %}
{% if meta_has_canonical == "1" %}<link rel="canonical" href="{{ meta_canonical }}" /><meta property="og:url" content="{{ meta_canonical }}" />{% endif %}
<meta property="og:title" content="{{ document_title }}" />
{% if meta_has_description == "1" %}<meta property="og:description" content="{{ meta_description }}" />{% endif %}
<meta property="og:type" content="{{ meta_og_type }}" />
<meta property="og:site_name" content="{{ title }}" />
{% if meta_has_image == "1" %}<meta property="og:image" content="{{ meta_image }}" />{% endif %}
<meta name="twitter:card" content="{% if meta_has_image == "1" %}summary_large_image{% endif %}{% if meta_has_image == "0" %}summary{% endif %}" />
<meta name="twitter:title" content="{{ document_title }}" />
{% if meta_has_description == "1" %}<meta name="twitter:description" content="{{ meta_description }}" />{% endif %}
{% if meta_has_image == "1" %}<meta name="twitter:image" content="{{ meta_image }}" />{% endif %}
{% if meta_has_social_extra == "1" %}{{ meta_social_extra }}{% endif %}
<meta name="robots" content="{{ meta_robots }}" />
<meta name="theme-color" content="#2442ee" />
{% if meta_has_json_ld == "1" %}<script type="application/ld+json">{{ meta_json_ld }}</script>{% endif %}
<link rel="icon" type="image/svg+xml" href="var/templates/p3-vitrine/assets/logo.svg" />
<link rel="preload" href="var/templates/p3-vitrine/assets/fonts/bricolage-latin.woff2" as="font" type="font/woff2" crossorigin />
<link rel="stylesheet" href="var/templates/p3-vitrine/style.min.css?v={{ asset_version }}" media="screen" />
<script src="var/editor/portix-ui.js?v={{ asset_version }}" defer></script>
<script src="var/templates/p3-vitrine/assets/vitrine.js?v={{ asset_version }}" defer></script>
</head>
<body class="theme-vitrine{% if home_empty %} is-landing{% endif %}{% if is_authenticated == "1" %} is-authenticated{% endif %}">
<a class="skip-link" href="#main-content">{{ ui_skip_content }}</a>

<header class="site-header">
    <div class="wrap">
        <a class="brand" href="./" aria-label="{{ ui_home }} — {{ title }}">
            <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><rect class="m1" width="40" height="40" rx="9"/><path class="m0" d="M10 31V9h9.4a7.4 7.4 0 0 1 0 14.8H15V31z"/><path class="m2" d="M15 13.6v5.6h4a2.8 2.8 0 0 0 0-5.6z"/><circle class="mb" cx="32" cy="11" r="3"/><circle class="mo" cx="32" cy="20" r="3"/><circle class="mv" cx="32" cy="29" r="3"/></svg>
            <span>{{ title }}</span>
        </a>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="main-navigation">{{ ui_menu }}</button>
        <nav class="main-navigation" id="main-navigation" aria-label="{{ ui_main_navigation }}">
            <ul>
                {% for navigation in navigation %}
                {% if navigation.item_class != "navigation-search" %}
                {% if navigation.item_class != "navigation-search-inline" %}
                <li class="navigation-item {{ navigation.item_class }}">
                    <div class="navigation-link-row">
                        <a class="{{ navigation.current }}"{% if navigation.current == "is-current" %} aria-current="page"{% endif %} href="{{ navigation.link }}">{{ navigation.name }}</a>
                        {% if navigation.has_submenu == "1" %}<button class="submenu-toggle" type="button" data-submenu-toggle aria-expanded="false" aria-haspopup="true" aria-controls="{{ navigation.submenu_id }}" aria-label="{{ navigation.toggle_label }}"><span aria-hidden="true"></span></button>{% endif %}
                    </div>
                    {{ navigation.submenu }}
                </li>
                {% endif %}
                {% endif %}
                {% endfor %}
            </ul>
            <div class="site-header-search">
                {% for navigation in navigation %}
                {% if navigation.item_class == "navigation-search" %}{{ navigation.submenu }}{% endif %}
                {% if navigation.item_class == "navigation-search-inline" %}{{ navigation.submenu }}{% endif %}
                {% endfor %}
            </div>
        </nav>
        <div class="site-header-actions">
            {% if can_access_admin == "1" %}<a class="site-role-action action-content" href="Admin.html">{{ ui_dashboard }}</a>{% endif %}
            {% if is_authenticated == "1" %}<form method="post" action="disconnect.html" class="site-logout-form"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><button type="submit" class="site-logout-button">{{ ui_logout }}</button></form>{% endif %}
            {% if is_authenticated == "0" %}<a class="cta cta-small" href="https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php">{{ theme_text_cta_short }}</a>{% endif %}
        </div>
    </div>
</header>

{% if not home_empty %}<div class="page-layout{% if has_auxiliary_sidebar == "0" %} page-layout-wide{% endif %}">
    {% if has_auxiliary_sidebar == "1" %}
    <aside class="sidebar" aria-label="{{ ui_auxiliary_navigation }}">
        {% for menu1 in menu1 %}<section class="side-panel">{% slot menu1 %}</section>{% endfor %}
        {% for menu2 in menu2 %}<section class="side-panel">{% slot menu2 %}</section>{% endfor %}
    </aside>
    {% endif %}{% endif %}
    <main{% if not home_empty %} class="content-card"{% endif %} id="main-content" tabindex="-1">
        {% if home_empty %}{% include "./landing.tpl" %}{% else %}
        {% slot breadcrumb %}
        {% slot header %}
        {% slot main %}
        {% slot after_main %}{% endif %}
    </main>
{% if not home_empty %}</div>{% endif %}

<footer class="site-footer">
    <div class="wrap">
        <div class="footer-top">
            <p class="footer-line">{{ theme_text_footer_line }}</p>
            <a class="cta" href="https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php">{{ theme_text_cta }}</a>
        </div>
        <div class="footer-links">
            <a href="nouveautes.html">Nouveautés</a>
            <a href="articles-categorie-rediger.html">Rédiger</a>
            <a href="articles-categorie-administrer.html">Administrer</a>
            <a href="pour-les-responsables.html">Pour les responsables</a>
            <a href="pour-les-hebergeurs.html">Pour les hébergeurs</a>
            <a href="contact.html">Contact</a>
            <a href="https://github.com/portix1/P3" rel="noopener">Code source</a>
            <a href="https://github.com/portix1/P3/issues" rel="noopener">Signaler un problème</a>
            {% if is_authenticated == "0" %}<a href="login.html">{{ ui_login }}</a>{% endif %}
        </div>
        <p class="footer-note">P3 est un logiciel libre, sous licence GPL 3.0 ou ultérieure. Ce site est fait avec P3{% if p3_latest_version %}, dont la version {{ p3_latest_version }} est la dernière publiée{% endif %}.</p>
        {% slot footer %}
    </div>
</footer>
</body>
</html>
