<header class="page-heading">
    <p class="eyebrow">{{ starter_eyebrow }}</p>
    <h1>{{ starter_title }}</h1>
    <p>{{ starter_introduction }}</p>
</header>
{% if starter_message %}<p class="status-message" role="status">{{ starter_message }}</p>{% endif %}
{% if starter_preview != "1" %}
<section class="admin-section">
    <form method="get" action="Admin-starter.html">
        <fieldset>
            <legend>{{ starter_choose }}</legend>
            {% for activity in activity %}<p><label class="checkbox-label"><input type="radio" name="activity" value="{{ activity.id }}" required /> <span><strong>{{ activity.name }}</strong><small>{{ activity.pages }}</small></span></label></p>{% endfor %}
        </fieldset>
        <div class="form-actions"><button type="submit">{{ starter_see }}</button></div>
    </form>
</section>
<section class="admin-section">
    <form method="post" action="Admin-starter.html" class="inline-action">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <button type="submit" name="starter_action" value="later" class="button button-quiet">{{ starter_later }}</button>
        <button type="submit" name="starter_action" value="skip" class="button button-quiet">{{ starter_skip }}</button>
    </form>
</section>
{% endif %}
{% if starter_preview == "1" %}
<section class="admin-section">
    <h2>{{ starter_name }}</h2>
    {% if starter_has_pages == "1" %}<h3>{{ starter_pages_heading }}</h3>
    <ul>{% for starterpage in starterpage %}<li>{{ starterpage.title }}</li>{% endfor %}</ul>
    <h3>{{ starter_menu_heading }}</h3>
    <p>{{ starter_menu }}</p>{% endif %}
    <h3>{{ starter_home_heading }}</h3>
    <p>{{ starter_home }}</p>
    <h3>{{ starter_functions_heading }}</h3>
    <ul>{% for starterfunction in starterfunction %}<li>{{ starterfunction.name }} : {{ starterfunction.state }}{% if starterfunction.url %} <a href="{{ starterfunction.url }}">{{ starterfunction.action }}</a>{% endif %}</li>{% endfor %}</ul>
    <p class="field-help">{{ starter_drafts_note }}</p>
    <form method="post" action="Admin-starter.html">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="starter_action" value="apply" />
        <input type="hidden" name="activity" value="{{ starter_id }}" />
        <p><label>{{ starter_password }}<input type="password" name="p3_confirm_password" autocomplete="current-password" required /></label></p>
        <div class="form-actions"><button type="submit">{{ starter_create }}</button> <a class="button button-quiet" href="Admin-starter.html">{{ starter_back }}</a></div>
    </form>
</section>
{% endif %}
