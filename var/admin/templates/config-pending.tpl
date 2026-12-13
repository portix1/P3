<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ pending_t_title }}</h1></header>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
<p>{{ pending_t_intro }}</p>
{% if pending_has_errors %}<div class="assistant-errors" role="alert"><p>{{ pending_t_errors_found }}</p><ul>
{% for item in pending_errors %}<li>{{ item.panel }} : {{ item.messages }} <a href="{{ item.url }}">{{ pending_t_fix }}</a></li>{% endfor %}
</ul></div>{% endif %}
{% if pending_has_changes %}
{% if pending_has_conflicts %}<p class="field-error" role="alert">{{ pending_t_conflict }}</p>{% endif %}
<table class="assistant-changes"><caption>{{ pending_t_title }}</caption><thead><tr><th scope="col">{{ pending_t_title }}</th><th scope="col">{{ pending_t_old }}</th><th scope="col">{{ pending_t_new }}</th><th scope="col"></th></tr></thead><tbody>
{% for change in pending_changes %}<tr{% if change.conflict %} class="is-conflict"{% endif %}><th scope="row">{{ change.panel }} — {{ change.label }}</th><td>{{ change.old }}{% if change.conflict %}<br /><small>{{ pending_t_base }} : {{ change.base }}</small>{% endif %}</td><td>{{ change.new }}</td>
<td><form action="Admin-config-pending.html" method="post" class="inline-action" data-p3-confirm="none"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="remove" /><input type="hidden" name="panel" value="{{ change.panel_id }}" /><input type="hidden" name="name" value="{{ change.name }}" /><button type="submit" class="button-link">{{ change.remove_label }}</button></form></td></tr>
{% endfor %}
</tbody></table>
{% else %}<p>{{ pending_t_none }}</p>{% endif %}
<div class="form-actions">
{% if pending_can_apply %}<form action="Admin-config-pending.html" method="post" class="inline-action" data-p3-confirm="settings.apply"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="apply" /><button type="submit" data-admin-icon="circle-check">{{ pending_t_apply }}</button></form>{% endif %}
{% if pending_has_changes %}<form action="Admin-config-pending.html" method="post" class="inline-action" data-p3-confirm="none"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="discard" /><button type="submit">{{ pending_t_discard }}</button></form>{% endif %}
</div>
