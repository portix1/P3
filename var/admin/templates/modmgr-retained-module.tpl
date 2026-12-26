{% if modmgr_message %}
<p class="status-message" role="status">{{ modmgr_message }}</p>
{% endif %}

{% if purge_done == "0" %}
<header class="page-heading">
    <p class="eyebrow">{{ modules_extensions }}</p>
    <h1>{{ modules_data_title }} : {{ purge_name }}</h1>
</header>
<p><a href="Admin-config-modules-retained.html">← {{ modules_back_to_retained }}</a></p>

<section class="admin-section data-removal">
{% if purge_has_data == "0" %}
<p>{{ modules_data_none }}</p>
{% endif %}
{% if purge_has_data == "1" %}
<p>{{ modules_data_warning }}</p>
{% if purge_table %}
<p>{{ modules_data_tables }}</p>
<ul>
{% for purge_table in purge_table %}
<li>{{ purge_table.display }}</li>
{% endfor %}
</ul>
{% endif %}
{% if purge_setting %}
<p>{{ modules_data_settings }}</p>
<ul>
{% for purge_setting in purge_setting %}
<li>{{ purge_setting.name }}</li>
{% endfor %}
</ul>
{% endif %}
{% if purge_uploads %}<p>{{ purge_uploads }}</p>{% endif %}
<form action="Admin-config-modules.html" method="post" class="inline-action">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="module_action" value="purge" />
<input type="hidden" name="prefix" value="{{ purge_prefix }}" />
<label><span>{{ modules_data_confirm_label }}</span>
<input type="text" name="confirmation" value="{{ purge_typed }}" autocomplete="off" required /></label>
<button type="submit" class="button-danger">{{ modules_data_confirm_button }}</button>
<a href="Admin-config-modules-retained.html">{{ modules_data_cancel }}</a>
</form>
{% endif %}
</section>
{% endif %}

{% if purge_done == "1" %}
<header class="page-heading">
    <p class="eyebrow">{{ modules_extensions }}</p>
    <h1>{{ modules_purge_done_title }} : {{ removed_name }}</h1>
</header>
<section class="admin-section">
<p>{{ modules_data_deleted }} {{ removed_backup }}</p>
<p><a href="Admin-config-modules-retained.html">← {{ modules_back_to_retained }}</a></p>
<p><a href="Admin-config-modules.html">{{ modules_back_to_overview }}</a></p>
</section>
{% endif %}
