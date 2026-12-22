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
{% if themecard.incompatible == "1" %}<p class="theme-card-note">{{ themes_incompatible }}</p>{% endif %}
{% if themecard.update_url %}<p class="theme-card-note"><a href="{{ themecard.update_url }}">{{ extension_updates_download }} {{ themecard.update_version }}</a></p>{% endif %}
<div class="theme-card-actions">
{% if themecard.can_try == "1" %}<form method="post" action="Admin-config-themes.html" data-p3-confirm="none"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="themes_action" value="try" /><input type="hidden" name="theme_id" value="{{ themecard.id }}" /><button type="submit" class="secondary" title="{{ theme_preview_try }} : {{ themecard.name }}">{{ theme_preview_try }}</button></form>{% endif %}
{% if themecard.can_use == "1" %}<form method="post" action="Admin-config-themes.html"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="ux_section" value="appearance" /><input type="hidden" name="templ" value="{{ themecard.id }}" /><button type="submit" title="{{ ux_use_theme }} : {{ themecard.name }}">{{ ux_use_theme }}</button></form>{% endif %}
</div></div></li>
{% endfor %}</ul>
</section>
