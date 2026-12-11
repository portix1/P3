<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ all_title }}</h1></header>
<p>{{ all_intro }}</p>
<div class="form-actions">{% if all_return_url %}<a class="button-link" href="{{ all_return_url }}" data-admin-icon="arrow-up-down">{{ all_return_label }}</a>{% endif %}
{% if all_has_pending %}<a class="button-link" href="{{ all_summary_url }}">{{ all_summary_label }}</a>{% endif %}
<a class="button-link" href="Admin-assistant.html">{{ assistant_back_to_list }}</a></div>
{% for section in all_sections %}
<section class="assistant-all-section">
<h2>{{ section.title }} <a class="button-link" href="{{ section.url }}">{{ all_edit }}</a></h2>
<dl class="assistant-handover">
{% for item in section.items %}<dt>{{ item.label }}</dt><dd>{{ item.value }}{% if item.pending %} <small class="assistant-pending">{{ all_pending }}</small>{% endif %}</dd>
{% endfor %}
</dl>
</section>
{% endfor %}
<div class="form-actions">{% if all_return_url %}<a class="button-link" href="{{ all_return_url }}">{{ all_return_label }}</a>{% endif %}
<a class="button-link" href="Admin-assistant.html">{{ assistant_back_to_list }}</a></div>
