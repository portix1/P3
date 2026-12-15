<header class="page-heading"><h1>{{ ux_area_title }}</h1>{% if ux_area_help %}<p>{{ ux_area_help }}</p>{% endif %}</header>
{% for group in ux_groups %}
<section class="area-group">
{% if group.heading == "1" %}<h2 class="area-group-title"><a href="{{ group.url }}">{{ group.name }}</a></h2>{% if group.help %}<p class="area-group-help">{{ group.help }}</p>{% endif %}{% endif %}
<div class="management-grid">
{% for item in group.children %}<a class="management-card workspace-link" href="{{ item.url }}" data-admin-icon="{{ item.icon }}"><strong>{{ item.name }}{% if item.badge %} <span class="nav-badge" aria-hidden="true">{{ item.badge }}</span><span class="visually-hidden">{{ item.badge_label }}</span>{% endif %}</strong>{% if item.help %}<span>{{ item.help }}</span>{% endif %}</a>{% endfor %}
</div>
</section>
{% endfor %}
