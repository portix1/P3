{% if modmgr_message %}
<p class="status-message" role="status">{{ modmgr_message }}</p>
{% endif %}

<header class="page-heading">
    <p class="eyebrow">{{ modules_extensions }}</p>
    <h1>{{ modules_retained_title }}</h1>
    <p>{{ modules_retained_help }}</p>
</header>
<p><a href="Admin-config-modules.html">← {{ modules_back_to_overview }}</a></p>

<section class="admin-section">
{% if retained_item %}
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
