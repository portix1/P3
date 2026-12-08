<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ handover_title }}</h1></header>
<p>{{ handover_intro }}</p>
<p><strong>{{ handover_site_label }} :</strong> {{ handover_site }} — {{ handover_date_label }} {{ handover_date }}</p>
{% for section in handover_sections %}
<h2>{{ section.title }}</h2>
<dl class="assistant-handover">
{% for item in section.items %}<dt>{{ item.label }}</dt><dd>{{ item.value }}</dd>
{% endfor %}
</dl>
{% endfor %}
<ul class="assistant-list">
{% for page in handover_pages %}<li class="assistant-item"><h2><a href="{{ page.url }}">{{ page.title }}</a></h2><p>{{ page.intro }}</p></li>
{% endfor %}
</ul>
<p><a class="button-link" href="Admin-assistant.html">{{ assistant_back_to_list }}</a></p>
