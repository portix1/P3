<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ ux_mail }}</h1></header>
<p class="assistant-hint"><a class="button-link" href="Admin-assistant-mail.html">{{ ux_assistant }}</a></p>
{% if confmessage %}<p class="status-message" role="status">{{ confmessage }}</p>{% endif %}
<form action="Admin-config-mail.html" method="post" class="settings-form" data-p3-draft>
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<input type="hidden" name="ux_section" value="mail" />
<div class="form-grid">
{% include "./config-fields.tpl" %}
</div>
<div class="form-actions"><button type="submit" data-admin-icon="circle-check" title="{{ config_save }}">{{ config_save }}</button></div>
</form>
<section class="mail-test">
<h2>{{ mail_test_title }}</h2>
<p class="field-help">{{ mail_test_help }}</p>
{% if pending_banner == "1" %}<p class="field-help">{{ mail_test_pending }}</p>{% endif %}
<form action="Admin-config-mail.html" method="post" data-p3-confirm="none">
<input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
<button type="submit" name="mail_test" value="1" class="secondary">{{ mail_test_button }}</button>
</form>
</section>
