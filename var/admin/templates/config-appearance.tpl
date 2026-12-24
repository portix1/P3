<section class="admin-section" aria-labelledby="theme-gallery-title">
<h2 id="theme-gallery-title">{{ themes_gallery_title }}</h2><p>{{ themes_gallery_help }}</p>
<p class="assistant-hint"><a class="button-link" href="Admin-assistant-appearance.html">{{ ux_assistant }}</a></p>
<ul class="theme-gallery">{% for themecard in themecard %}
<li class="theme-card" id="theme-{{ themecard.id }}">
{% if themecard.image %}<img src="{{ themecard.image }}" alt="" width="640" height="400" loading="lazy" />{% endif %}
{% if themecard.no_image == "1" %}<div class="theme-card-blank" aria-hidden="true">{{ themecard.name }}</div>{% endif %}
<div class="theme-card-body"><h3>{{ themecard.name }}</h3>
{% if themecard.variant %}<p class="theme-card-note">{{ themecard.variant }}</p>{% endif %}
{% if themecard.active == "1" %}<p><span class="theme-badge">{{ themes_active_badge }}</span></p>{% endif %}
{% if themecard.pending == "1" %}<p><span class="theme-badge is-pending">{{ config_pending_field }}</span></p>{% endif %}
{% if themecard.trying == "1" %}<p><span class="theme-badge is-pending">{{ themes_trying_badge }}</span></p>{% endif %}
{% if themecard.version_state %}<p class="theme-card-note">{{ themecard.version_state }}</p>{% endif %}
{% if themecard.incompatible == "1" %}<p class="theme-card-note">{{ themes_incompatible }}</p>{% endif %}
{% if themecard.update_url %}<form action="Admin-config-updates.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="kind" value="theme" /><input type="hidden" name="id" value="{{ themecard.id }}" /><input type="hidden" name="version" value="{{ themecard.update_version }}" /><input type="hidden" name="sha256" value="{{ themecard.update_sha256 }}" /><button type="submit" name="catalogue_install" value="1">{{ catalogue_update }} {{ themecard.update_version }}</button></form>{% endif %}
<div class="theme-card-actions">
{% if themecard.can_edit == "1" %}<a class="button-link" href="Admin-config-themes-editeur-{{ themecard.id }}.html">{{ theme_editor_open }}</a>{% endif %}
{% if themecard.can_try == "1" %}<form method="post" action="Admin-config-themes.html" data-p3-confirm="none"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="themes_action" value="try" /><input type="hidden" name="theme_id" value="{{ themecard.id }}" /><button type="submit" class="secondary" title="{{ theme_preview_try }} : {{ themecard.name }}">{{ theme_preview_try }}</button></form>{% endif %}
{% if themecard.can_use == "1" %}<form method="post" action="Admin-config-themes.html"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="ux_section" value="appearance" /><input type="hidden" name="templ" value="{{ themecard.id }}" /><button type="submit" title="{{ ux_use_theme }} : {{ themecard.name }}">{{ ux_use_theme }}</button></form>{% endif %}
{% if themecard.can_delete == "1" %}<form method="post" action="Admin-config-themes.html"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="themes_action" value="delete" /><input type="hidden" name="theme_id" value="{{ themecard.id }}" /><button type="submit" class="secondary" title="{{ themes_delete }} : {{ themecard.name }}">{{ themes_delete }}</button></form>{% endif %}
</div></div></li>
{% endfor %}</ul>
</section>
{% if themeoffer %}
<section class="admin-section">
<h2>{{ catalogue_offers_themes }}</h2>
<ul class="theme-gallery">{% for themeoffer in themeoffer %}
<li class="theme-card">
{% if themeoffer.image %}<img src="{{ themeoffer.image }}" alt="" width="640" height="400" loading="lazy" />{% endif %}
{% if themeoffer.no_image == "1" %}<div class="theme-card-blank" aria-hidden="true">{{ themeoffer.name }}</div>{% endif %}
<div class="theme-card-body"><h3>{{ themeoffer.name }}</h3>
{% if themeoffer.notes %}<p>{{ themeoffer.notes }}</p>{% endif %}
<p class="theme-card-note">{{ themeoffer.version }}</p>
<div class="theme-card-actions"><form action="Admin-config-updates.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="kind" value="theme" /><input type="hidden" name="id" value="{{ themeoffer.id }}" /><input type="hidden" name="version" value="{{ themeoffer.version }}" /><input type="hidden" name="sha256" value="{{ themeoffer.sha256 }}" /><button type="submit" name="catalogue_install" value="1">{{ catalogue_install_action }}</button></form></div></div></li>
{% endfor %}</ul>
</section>
{% endif %}
