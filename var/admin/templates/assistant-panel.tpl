<header class="page-heading"><p class="eyebrow">{{ assistant_step_label }}</p><h1>{{ assistant_panel_title }}</h1></header>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
<p>{{ assistant_panel_intro }}</p>
{% if assistant_is_dedicated %}
<p><small>{{ assistant_dedicated_help }}</small></p>
<div class="form-actions"><a class="button-link" href="{{ assistant_all_url }}">{{ assistant_dedicated_open }}</a>
<a class="button-link" href="{{ assistant_skip_url }}">{{ assistant_continue_label }}</a>
<a class="button-link" href="{{ assistant_previous_url }}">{{ assistant_previous_label }}</a>
<a class="button-link" href="Admin-assistant.html">{{ assistant_back_to_list }}</a></div>
{% else %}
{% if assistant_kept_note %}<p><small>{{ assistant_kept_note }}</small></p>{% endif %}
<form action="Admin-assistant-{{ assistant_panel_id }}.html" method="post" class="settings-form">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<div class="form-grid">
{% include "./config-fields.tpl" %}
</div>
<div class="form-actions"><button type="submit" data-admin-icon="circle-check">{{ assistant_next_label }}</button>
<a class="button-link" href="{{ assistant_skip_url }}">{{ assistant_skip_label }}</a>
<a class="button-link" href="{{ assistant_previous_url }}">{{ assistant_previous_label }}</a>
{% if assistant_has_all_url %}<a class="button-link" href="{{ assistant_all_url }}">{{ assistant_all_label }}</a>{% endif %}
<a class="button-link" href="Admin-assistant.html">{{ assistant_back_to_list }}</a></div>
</form>
{% endif %}
