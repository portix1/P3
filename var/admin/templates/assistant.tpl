<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ assistant_title }}</h1></header>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
{% if assistant_invitation %}<div class="status-message" role="status"><p>{{ assistant_invitation_text }}</p><p><input type="text" readonly value="{{ assistant_invitation_link }}" aria-label="{{ assistant_invitation_text }}" /></p></div>{% endif %}
<p>{{ assistant_intro }}</p>
<p><small>{{ assistant_intro_single }}</small></p>
<ul class="assistant-list">
{% for panel in assistant_panels %}
<li class="assistant-item">
    <h2>{{ panel.title }}</h2>
    <p>{{ panel.intro }}</p>
    <p><small>{{ panel.status }}</small> <a class="button-link" href="{{ panel.url }}">{{ panel.action_label }}</a></p>
</li>
{% endfor %}
</ul>
<div class="form-actions">
{% if assistant_start_url %}<a class="button-link" href="{{ assistant_start_url }}">{{ assistant_start }}</a>{% endif %}
{% if assistant_has_answers %}<a class="button-link" href="Admin-assistant-summary.html">{{ assistant_summary_link }}</a>{% endif %}
<a class="button-link" href="Admin-assistant-handover.html">{{ assistant_handover_link }}</a>
</div>
