{% if modmgr_message %}
<p class="status-message" role="status">{{ modmgr_message }}</p>
{% endif %}

{% if module_removed == "0" %}
<header class="page-heading">
    <p class="eyebrow">{{ modules_extensions }}</p>
    <h1>{{ module_name }}</h1>
    <p><small class="module-version">{{ modules_version_label }} {{ module_version }}</small>
    </p>
    {% if module_update_url %}<form action="Admin-config-updates.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="kind" value="module" /><input type="hidden" name="id" value="{{ module_prefix }}" /><input type="hidden" name="version" value="{{ module_update_version }}" /><input type="hidden" name="sha256" value="{{ module_update_sha256 }}" /><button type="submit" name="catalogue_install" value="1">{{ catalogue_update }} {{ module_update_version }}</button></form>{% endif %}
</header>
<p><a href="Admin-config-modules.html">← {{ modules_back_to_overview }}</a></p>

{% if module_about %}<p class="module-about">{{ module_about }}</p>{% endif %}
{% if module_off %}<p class="module-off">{{ function_disable_help }}{{ module_off }}</p>{% endif %}
{% if module_settings_url %}<p><a class="button-link" href="{{ module_settings_url }}">{{ function_settings_link }}</a></p>{% endif %}

{% if module_previous_version %}
<section class="admin-section">
<h2>{{ modules_previous_heading }}</h2>
<p class="section-help">{{ modules_previous_help }}</p>
<form action="Admin-config-modules.html" method="post" class="inline-action">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="rollback" />
<input type="hidden" name="prefix" value="{{ module_prefix }}" />
<button type="submit" class="button">{{ modules_previous_action }} {{ module_previous_version }}</button>
</form>
</section>
{% endif %}

{% if module_bundled == "1" %}
<section class="admin-section">
<p class="section-help">{{ modules_detail_bundled_note }}</p>
<p><span class="module-state">
{% if module_enabled == "1" %}<span class="state-enabled">{{ modules_enabled }}</span>{% endif %}
{% if module_enabled == "0" %}<span class="state-disabled">{{ modules_disabled }}</span>{% endif %}
</span></p>
</section>
{% endif %}

{% if not module_bundled %}
<section class="admin-section">
<h2>{{ modules_state_action_column }}</h2>
<p><span class="module-state">
{% if module_enabled == "1" %}<span class="state-enabled">{{ modules_enabled }}</span>{% endif %}
{% if module_enabled == "0" %}<span class="state-disabled">{{ modules_disabled }}</span>{% endif %}
</span></p>
<form action="Admin-config-modules.html" method="post" class="inline-action" {{ module_toggle_draft }}>
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="{{ module_action }}" />
<input type="hidden" name="prefix" value="{{ module_prefix }}" />
<button type="submit" class="{{ module_action_class }}">{{ module_action_label }}</button>
</form>
</section>

{% if module_uninstallable == "1" %}
<section class="admin-section data-removal">
<h2>{{ modules_detail_uninstall_heading }}</h2>
{% if uninstall_view == "0" %}
<p>{{ modules_detail_uninstall_help }}</p>
<form action="Admin-config-modules.html" method="post" class="inline-action" data-p3-confirm="none">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="uninstall" />
<input type="hidden" name="prefix" value="{{ module_prefix }}" />
<button type="submit" class="button-danger">{{ modules_uninstall }}</button>
</form>
{% endif %}
{% if uninstall_view == "1" %}
<div class="data-removal-confirm">
{% if uninstall_has_data == "1" %}
<p>{{ modules_uninstall_question }} ({{ uninstall_summary }})</p>
<form action="Admin-config-modules.html" method="post" class="inline-action">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="uninstall_confirm" />
<input type="hidden" name="prefix" value="{{ module_prefix }}" />
<button type="submit" name="data" value="keep" class="button">{{ modules_uninstall_keep }}</button>
<button type="submit" name="data" value="erase" class="button-danger">{{ modules_uninstall_erase }}</button>
</form>
<p><small>{{ modules_uninstall_keep_help }} {{ modules_uninstall_erase_help }}</small></p>
{% endif %}
{% if uninstall_has_data == "0" %}
<p>{{ modules_uninstall_nodata }}</p>
<form action="Admin-config-modules.html" method="post" class="inline-action">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="uninstall_confirm" />
<input type="hidden" name="prefix" value="{{ module_prefix }}" />
<button type="submit" name="data" value="keep" class="button-danger">{{ modules_uninstall }}</button>
</form>
{% endif %}
</div>
{% endif %}
</section>
{% endif %}
{% endif %}
{% endif %}

{% if module_removed == "1" %}
<header class="page-heading">
    <p class="eyebrow">{{ modules_extensions }}</p>
    <h1>{{ modules_removed_title }} : {{ removed_name }}</h1>
</header>
<section class="admin-section">
{% if removed_erased == "1" %}
<p>{{ modules_data_deleted }} {{ removed_backup }}</p>
{% endif %}
{% if removed_erased == "0" %}
<p>{{ modules_uninstalled_data_kept }}</p>
{% endif %}
<p><a href="Admin-config-modules.html">← {{ modules_back_to_overview }}</a></p>
{% if removed_erased == "0" %}
<p><a href="Admin-config-modules-retained.html">{{ modules_see_retained }}</a></p>
{% endif %}
</section>
{% endif %}
