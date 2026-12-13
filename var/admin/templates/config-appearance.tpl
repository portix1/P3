<h2>{{ ux_appearance }}</h2>
<p class="assistant-hint"><a class="button-link" href="Admin-assistant-appearance.html">{{ ux_assistant }}</a></p>

<form action="Admin-config-themes.html" method="post" class="settings-form" data-p3-draft>
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="ux_section" value="appearance" />
<div class="form-grid">
{% include "./config-fields.tpl" %}
</div>
<div class="form-actions"><button type="submit" data-admin-icon="circle-check" title="{{ ux_use_theme }}">{{ ux_use_theme }}</button></div>
</form>
