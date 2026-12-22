<header class="page-heading">
    <h1>{{ versions_heading_text }} : {{ versions_title }}</h1>
    <p>{{ versions_help_text }}</p>
</header>

{% if versions_message %}<p class="status-message" role="status">{{ versions_message }}</p>{% endif %}
<p><a class="button button-quiet" href="{{ versions_back }}">{{ versions_back_label_text }}</a></p>

{% if versions_any == "1" %}
<section class="admin-section news-admin-list">
    {% for versionrow in versionrow %}
    <article class="news-admin-row trash-row">
        <div>
            <h2>{{ versionrow.title }}</h2>
            <p>{{ versionrow.date }} · {{ versionrow.person }}</p>
        </div>
        <div class="news-row-actions">
            <form method="post" action="{{ versions_action }}" class="inline-action" target="_blank">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                <input type="hidden" name="version" value="{{ versionrow.id }}">
                <button class="button button-quiet" type="submit" name="version_action" value="read">{{ versions_read_text }}</button>
            </form>
            <form method="post" action="{{ versions_action }}" class="inline-action">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                <input type="hidden" name="version" value="{{ versionrow.id }}">
                <input type="hidden" name="{{ versions_guard_name }}" value="{{ versions_guard_value }}">
                <button type="submit" name="version_action" value="restore">{{ versions_restore_text }}</button>
            </form>
        </div>
    </article>
    {% endfor %}
</section>
{% else %}
<p>{{ versions_empty_text }}</p>
{% endif %}
