<header class="page-heading">
    <p class="eyebrow">{{ modules_extensions }}</p>
    <h1>{{ ui_module_management }}</h1>
    <p>{{ modules_introduction }}</p>
</header>

{% if modmgr_message %}
<p class="status-message" role="status">{{ modmgr_message }}</p>
{% endif %}

{% if extension_updates_warning %}<p role="alert" class="error-box">{{ extension_updates_warning }}</p>{% endif %}



<section class="admin-section">
<h2>{{ modules_group_engine }}</h2>
<p class="section-help">{{ modules_group_engine_help }}</p>
<div class="module-list module-list-readonly">
{% for engine_module in engine_module %}
<div class="module-row module-row-readonly">
<span class="module-state">
{% if engine_module.enabled == "1" %}<span class="state-enabled">{{ modules_enabled }}</span>{% endif %}
{% if engine_module.enabled == "0" %}<span class="state-disabled">{{ modules_disabled }}</span>{% endif %}
</span>
<div class="module-identity">
<strong>{{ engine_module.name }}</strong>
<small class="module-version">{{ modules_version_label }} {{ engine_module.version }}</small>
{% if engine_module.about %}<p class="module-about">{{ engine_module.about }}</p>{% endif %}
{% if engine_module.settings_url %}<p><a href="{{ engine_module.settings_url }}">{{ function_settings_link }}</a></p>{% endif %}
{% if engine_module.enabled == "0" %}<form action="Admin-config-modules.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="module_action" value="enable" /><input type="hidden" name="prefix" value="{{ engine_module.prefix }}" /><small>{{ modules_bundled_disabled_help }}</small> <button type="submit" class="button-enable">{{ modules_enable }}</button></form>{% endif %}
{% if engine_module.update_url %}<form action="Admin-config-updates.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="kind" value="module" /><input type="hidden" name="id" value="{{ engine_module.prefix }}" /><input type="hidden" name="version" value="{{ engine_module.update_version }}" /><input type="hidden" name="sha256" value="{{ engine_module.update_sha256 }}" /><button type="submit" name="catalogue_install" value="1">{{ catalogue_update }} {{ engine_module.update_version }}</button></form>{% endif %}
</div>
</div>
{% endfor %}
</div>
</section>

<section class="admin-section">
<h2>{{ modules_group_other }}</h2>
<p class="section-help">{{ modules_group_other_help }}</p>
<div class="module-list" id="module-list">
{% for other_module in other_module %}
<div class="module-item">
<a class="module-row module-row-link" href="Admin-config-modules-{{ other_module.prefix }}.html">
<span class="module-state">
{% if other_module.enabled == "1" %}<span class="state-enabled">{{ modules_enabled }}</span>{% endif %}
{% if other_module.enabled == "0" %}<span class="state-disabled">{{ modules_disabled }}</span>{% endif %}
</span>
<div class="module-identity">
<strong>{{ other_module.name }}</strong>
<small class="module-version">{{ modules_version_label }} {{ other_module.version }}</small>
{% if other_module.about %}<span class="module-about">{{ other_module.about }}</span>{% endif %}
{% if other_module.off %}<small class="module-off">{{ function_disable_help }}{{ other_module.off }}</small>{% endif %}
</div>
<span class="module-open">{{ modules_open }} →</span>
</a>
{% if other_module.update_url %}<form action="Admin-config-updates.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="kind" value="module" /><input type="hidden" name="id" value="{{ other_module.prefix }}" /><input type="hidden" name="version" value="{{ other_module.update_version }}" /><input type="hidden" name="sha256" value="{{ other_module.update_sha256 }}" /><button type="submit" name="catalogue_install" value="1">{{ catalogue_update }} {{ other_module.update_version }}</button></form>{% endif %}
{% if other_module.settings_url %}<p class="module-settings"><a href="{{ other_module.settings_url }}">{{ function_settings_link }}</a></p>{% endif %}
</div>
{% endfor %}
</div>
</section>

{% if offer %}
<section class="admin-section">
<h2>{{ catalogue_offers_functions }}</h2>
<div class="module-list">
{% for offer in offer %}
<div class="module-row module-row-readonly"><span class="module-state"></span><div class="module-identity"><strong>{{ offer.name }}</strong><small class="module-version">{{ modules_version_label }} {{ offer.version }}</small>{% if offer.notes %}<span class="module-about">{{ offer.notes }}</span>{% endif %}
<form action="Admin-config-updates.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="kind" value="module" /><input type="hidden" name="id" value="{{ offer.id }}" /><input type="hidden" name="version" value="{{ offer.version }}" /><input type="hidden" name="sha256" value="{{ offer.sha256 }}" /><button type="submit" name="catalogue_install" value="1">{{ catalogue_install_action }}</button></form>
</div></div>
{% endfor %}
</div>
</section>
{% endif %}

<section class="admin-section">
<details class="module-upload-disclosure">
<summary>{{ modules_add_toggle }}</summary>
<h2>{{ modules_install }}</h2>
<p>{{ extension_updates_upload_help }}</p>
<form enctype="multipart/form-data" action="Admin-config-modules.html" method="post" class="upload-form">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="upload" />
<input type="hidden" name="MAX_FILE_SIZE" value="5242880" />
<label><span>{{ modules_archive }}</span><input name="userfile" accept="application/zip, application/x-zip-compressed" type="file" required /></label>
<button type="submit">{{ modules_install_button }}</button>
</form>
</details>
</section>

<section class="admin-section">
<h2>{{ modules_retained_section }}</h2>
{% if retained_item %}
<p>{{ modules_retained_help }}</p>
<div class="module-list module-list-retained">
{% for retained_item in retained_item %}
<a class="module-row module-row-link" href="Admin-config-modules-retained-{{ retained_item.prefix }}.html">
<div class="module-identity">
<strong>{{ retained_item.name }}</strong>
<small>{{ retained_item.summary }}</small>
</div>
<span class="module-open">{{ modules_data_delete }} →</span>
</a>
{% endfor %}
</div>
{% endif %}
{% if not retained_item %}
<p>{{ modules_retained_empty }}</p>
{% endif %}
</section>
