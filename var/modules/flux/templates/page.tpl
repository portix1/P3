<link rel="stylesheet" href="var/modules/flux/assets/public.css?v={{ flux_asset_version }}">
<header class="content-heading">
    <h1>{{ flux_page_title }}</h1>
    <p>{{ flux_intro }}</p>
</header>
{% if flux_has_items == "0" %}<p class="status-message" role="status">{{ flux_empty }}</p>{% endif %}
<ul class="flux-list">
{% for fluxitem in fluxitem %}
    <li>
        <h2><a href="{{ fluxitem.url }}" target="_blank" rel="noopener">{{ fluxitem.title }}<span class="visually-hidden"> ({{ flux_new_tab }})</span></a></h2>
        <p class="flux-meta">{% if fluxitem.source %}{{ fluxitem.source }} {% endif %}{% if fluxitem.date %}<time datetime="{{ fluxitem.iso }}">{{ fluxitem.date }}</time>{% endif %}</p>
        {% if fluxitem.summary %}<p>{{ fluxitem.summary }}</p>{% endif %}
    </li>
{% endfor %}
</ul>
