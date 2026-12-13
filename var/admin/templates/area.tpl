<header class="page-heading"><h1>{{ ux_area_title }}</h1>{% if ux_area_help %}<p>{{ ux_area_help }}</p>{% endif %}</header>
<div class="management-grid">
{% for item in ux_entries %}<a class="management-card workspace-link" href="{{ item.url }}" data-admin-icon="{{ item.icon }}"><strong>{{ item.name }}{% if item.badge %} <span class="nav-badge" aria-hidden="true">{{ item.badge }}</span><span class="visually-hidden">{{ item.badge_label }}</span>{% endif %}</strong></a>{% endfor %}
</div>
