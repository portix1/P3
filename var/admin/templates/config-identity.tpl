<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ ux_identity }}</h1></header>
<p class="assistant-hint"><a class="button-link" href="Admin-assistant-identity.html">{{ ux_assistant }}</a></p>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
<form action="Admin-config.html" method="post" class="settings-form" data-p3-draft>
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="ux_section" value="identity" />
<div class="form-grid">
{% include "./config-fields.tpl" %}
</div>
<div class="form-actions"><button type="submit" data-admin-icon="circle-check" title="{{ config_save }}">{{ config_save }}</button></div>
</form>
