<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ assistant_summary_title }}</h1></header>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
<p>{{ assistant_summary_intro }}</p>
{% if assistant_has_errors %}<div class="assistant-errors" role="alert"><p>{{ assistant_errors_found }}</p><ul>
{% for item in assistant_errors %}<li>{{ item.panel }} : {{ item.messages }} <a href="{{ item.url }}">{{ item.fix }}</a></li>{% endfor %}
</ul></div>{% endif %}
{% if assistant_has_changes %}
<table class="assistant-changes"><caption>{{ assistant_summary_title }}</caption><thead><tr><th scope="col">{{ assistant_summary_title }}</th><th scope="col">{{ assistant_old }}</th><th scope="col">{{ assistant_new }}</th></tr></thead><tbody>
{% for change in assistant_changes %}<tr><th scope="row">{{ change.panel }} — {{ change.label }}</th><td>{{ change.old }}</td><td>{{ change.new }}</td></tr>
{% endfor %}
</tbody></table>
{% else %}<p>{{ assistant_summary_none }}</p>{% endif %}
<form action="Admin-assistant-summary.html" method="post" class="settings-form">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
{% if assistant_can_apply %}{% if assistant_needs_password %}<div class="setting-field"><label><span>{{ assistant_password_label }}</span><input type="password" name="pass" autocomplete="current-password" aria-describedby="assistant-password-help" /><small id="assistant-password-help">{{ assistant_password_help }}</small></label></div>{% endif %}{% endif %}
<div class="form-actions">
{% if assistant_can_apply %}<button type="submit" name="assistant_action" value="apply" data-admin-icon="circle-check">{{ assistant_summary_apply }}</button>{% endif %}
<button type="submit" name="assistant_action" value="cancel">{{ assistant_summary_cancel }}</button>
<a class="button-link" href="Admin-assistant.html">{{ assistant_back_to_list }}</a>
</div>
</form>
