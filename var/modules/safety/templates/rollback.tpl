<header class="page-heading"><p class="eyebrow">{{ safety_title }}</p><h1>{{ safety_rollback }}</h1><p>{{ safety_rollback_help }}</p></header>
{% include "var/modules/safety/templates/nav.tpl" %}
{% if safety_message %}<p class="status-message" role="status">{{ safety_message }}</p>{% endif %}
<form method="post" action="Admin-safety-rollback.html"><input type="hidden" name="csrf_token" value="{{ csrf_token }}"><input type="hidden" name="safety_action" value="create_point"><button type="submit">{{ safety_create_point }}</button></form>
<p class="review-note-banner">{{ safety_restore_point_warning }}</p>
{% if safety_gallery_note %}<p class="field-help">{{ safety_gallery_note }}</p>{% endif %}
<section class="admin-section news-admin-list">
{% for rollbackrow in rollbackrow %}
<article class="news-admin-row trash-row">
    <div><h2>{{ rollbackrow.label }}</h2></div>
    <div class="news-row-actions">
        <form method="post" action="Admin-safety-rollback.html" data-confirm><input type="hidden" name="csrf_token" value="{{ csrf_token }}"><input type="hidden" name="safety_action" value="restore_point"><input type="hidden" name="name" value="{{ rollbackrow.name }}"><button class="button-danger" type="submit">{{ safety_restore_point }}</button></form>
        <form method="post" action="Admin-safety-rollback.html" data-confirm><input type="hidden" name="csrf_token" value="{{ csrf_token }}"><input type="hidden" name="safety_action" value="delete_point"><input type="hidden" name="name" value="{{ rollbackrow.name }}"><input type="hidden" name="confirm_delete_point" value="yes"><button class="button button-quiet" type="submit">{{ safety_delete_point }}</button></form>
    </div>
</article>
{% endfor %}
</section>
{% if safety_has_points == "0" %}<p>{{ safety_no_points }}</p>{% endif %}
<p class="field-help">{{ safety_delete_point_warning }}</p>
