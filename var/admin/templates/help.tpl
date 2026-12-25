<header class="page-heading">
    <p class="eyebrow">{{ help_eyebrow }}</p>
    <h1>{{ help_title }}</h1>
    <p>{{ help_introduction }}</p>
</header>
{% if help_message %}<p class="status-message" role="status">{{ help_message }}</p>{% endif %}
<section class="admin-section">
    <h2>{{ help_guides }}</h2>
    <ul>{% for helpguide in helpguide %}<li><a href="{{ helpguide.url }}">{{ helpguide.title }}</a></li>{% endfor %}</ul>
    {% if help_language_note %}<p class="field-help">{{ help_language_note }}</p>{% endif %}
    {% if help_is_admin == "1" %}<p><a href="{{ help_developer_url }}" target="_blank" rel="noopener">{{ help_developer }}</a></p>{% endif %}
</section>
{% if help_can_remove == "1" %}
<section class="admin-section">
    <h2>{{ help_remove_title }}</h2>
    <p>{{ help_remove_help }}</p>
    <details class="field-optional"><summary>{{ help_remove_list }} ({{ help_remove_count }})</summary>
        <ul>{% for helpremove in helpremove %}<li>{{ helpremove.title }}</li>{% endfor %}</ul>
    </details>
    <form method="post" action="Admin-help.html">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="help_action" value="remove_guides" />
        <button type="submit" class="button button-quiet">{{ help_remove_button }}</button>
    </form>
</section>
{% endif %}
