<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ pending_t_title }}</h1></header>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
{% if pending_replaying %}
<section data-p3-task-replay data-csrf="{{ csrf_token }}" data-done="{{ pending_t_replay_done }}" data-failed="{{ pending_t_replay_failed }}" data-finished="{{ pending_t_replay_finished }}">
<h2>{{ pending_t_replay_title }}</h2>
<ol class="tasks-list">
{% for task in pending_replay %}<li data-task="{{ task.id }}" data-url="{{ task.url }}"><span class="task-number">{{ task.number }}</span> <span>{{ task.description }}</span> <span class="task-result" data-task-result>{{ pending_t_replay_waiting }}</span></li>
{% endfor %}
</ol>
<p role="status" data-task-summary></p>
<p><a class="button-link" href="Admin-config-pending.html">{{ pending_t_replay_back }}</a></p>
</section>
{% else %}
<p>{{ pending_t_intro }}</p>
{% if pending_has_errors %}<div class="assistant-errors" role="alert"><p>{{ pending_t_errors_found }}</p><ul>
{% for item in pending_errors %}<li>{{ item.panel }} : {{ item.messages }} <a href="{{ item.url }}">{{ pending_t_fix }}</a></li>{% endfor %}
</ul></div>{% endif %}
{% if pending_has_changes %}
{% if pending_has_conflicts %}<p class="field-error" role="alert">{{ pending_t_conflict }}</p>{% endif %}
<ul class="tasks-list">
{% for change in pending_changes %}<li{% if change.conflict %} class="is-conflict"{% endif %}><span class="task-number">{{ change.number }}</span> <span class="task-text">{{ change.panel }} — {{ change.label }} : « <span class="task-old">{{ change.old }}</span> » devient « <strong>{{ change.new }}</strong> »{% if change.conflict %} <small>({{ pending_t_base }} : {{ change.base }})</small>{% endif %}</span>
<form action="Admin-config-pending.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="remove" /><input type="hidden" name="panel" value="{{ change.panel_id }}" /><input type="hidden" name="name" value="{{ change.name }}" /><button type="submit" class="button-link task-remove">({{ change.remove_label }})</button></form></li>
{% endfor %}
{% for task in pending_tasks %}<li><span class="task-number">{{ task.number }}</span> <span>{{ task.description }}</span>
<form action="Admin-config-pending.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="remove_task" /><input type="hidden" name="task" value="{{ task.id }}" /><button type="submit" class="button-link task-remove">({{ task.remove_label }})</button></form></li>
{% endfor %}
</ul>
{% else %}<p>{{ pending_t_none }}</p>{% endif %}
<div class="form-actions tasks-validate">
{% if pending_can_apply %}<form action="Admin-config-pending.html" method="post" class="inline-action" data-p3-confirm="settings.apply"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="apply" /><button type="submit" data-admin-icon="circle-check">{{ pending_t_apply }}</button></form>{% endif %}
{% if pending_has_changes %}<form action="Admin-config-pending.html" method="post" class="inline-action"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><input type="hidden" name="pending_action" value="discard" /><button type="submit" class="button-link">{{ pending_t_discard }}</button></form>{% endif %}
</div>
{% endif %}
