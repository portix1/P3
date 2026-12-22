<header class="page-heading">
    <h1>{{ nav_trash }}</h1>
    <p>{{ trash_intro }}</p>
    {% if trash_is_admin == "1" %}<p><a href="Admin-safety-settings.html">{{ trash_retention_link }}</a></p>{% endif %}
</header>

{% if trash_message %}<p class="status-message" role="status">{{ trash_message }}</p>{% endif %}

{% if trash_is_admin == "1" %}
<form method="get" action="Admin-trash.html" class="news-admin-summary">
    <label>{{ trash_filter }}
        <select name="type">
            <option value="" {{ trash_all_selected }}>{{ trash_filter_all }}</option>
            {% for trashfilter in trashfilter %}<option value="{{ trashfilter.value }}" {{ trashfilter.selected }}>{{ trashfilter.label }}</option>{% endfor %}
        </select>
    </label>
    <button class="button button-quiet" type="submit">{{ trash_filter_apply }}</button>
</form>
{% endif %}

{% if trash_any == "1" %}
<section class="admin-section news-admin-list">
    {% for trashrow in trashrow %}
    <article class="news-admin-row trash-row">
        <div>
            <h2>{{ trashrow.title }}</h2>
            <p>{{ trashrow.type }} · {{ trashrow.deleted }}</p>
            <p class="news-internal-meta">{{ trashrow.expires }} · <strong>{{ trashrow.effect }}</strong></p>
        </div>
        <div class="news-row-actions">
            <form method="post" action="Admin-trash.html" class="inline-action">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                <input type="hidden" name="trash_action" value="restore">
                <input type="hidden" name="id" value="{{ trashrow.id }}">
                <button type="submit">{{ trash_restore }}</button>
            </form>
            {% if trashrow.is_admin == "1" %}
            <form method="post" action="Admin-trash.html" class="inline-action">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                <input type="hidden" name="trash_action" value="delete">
                <input type="hidden" name="id" value="{{ trashrow.id }}">
                <input type="hidden" name="trash_title" value="{{ trashrow.title }}">
                <button class="button-danger" type="submit">{{ trash_delete_forever }}</button>
            </form>
            {% endif %}
        </div>
    </article>
    {% endfor %}
</section>
{% else %}
<p>{{ trash_empty }}</p>
{% endif %}

{% if trash_is_admin == "1" %}{% if trash_count != "0" %}
<form method="post" action="Admin-trash.html">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
    <input type="hidden" name="trash_action" value="empty">
    <input type="hidden" name="max_id" value="{{ trash_max_id }}">
    <input type="hidden" name="trash_count" value="{{ trash_count }}">
    <button class="button-danger" type="submit">{{ trash_empty_all }}</button>
</form>
{% endif %}{% endif %}
