<header class="page-heading">
    <h1>{{ example_title }}</h1>
    <p>{{ example_help }}</p>
</header>
{% if example_status %}<p class="status-message" role="status">{{ example_status }}</p>{% endif %}
<form method="post" action="Admin-exemple.html">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    <label for="example-message">{{ example_message_label }}</label>
    <input id="example-message" name="message" type="text" maxlength="200" value="{{ example_message }}" />
    <button type="submit">{{ example_save }}</button>
</form>
