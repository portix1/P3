{% for tocbatchnotice in tocbatchnotice %}<p class="status-message" role="status">{{ tocbatchnotice.message }}</p>{% endfor %}
<header class="page-heading">
    <p class="eyebrow">{{ ui_content }}</p>
    <h1>{{ articles_admin_title }}</h1>
    <p>{{ articles_admin_introduction }}</p>
</header>

<section class="news-admin-summary" aria-label="{{ articles_admin_summary }}">
    <p>{{ articles_admin_total }} <strong>{{ articles_total }}</strong></p>
    <p>{{ articles_admin_published_total }} <strong>{{ articles_published }}</strong></p>
    <p><strong>{{ review_pending_count }}</strong> {{ articles_admin_pending_total }}{% if articles_review_admin_shortcut == "1" %} <a href="{{ articles_list_url }}?state=pending" class="article-review-shortcut">{{ articles_review_view_pending }}</a>{% endif %}</p>
    <div class="news-admin-actions">
        {% if articles_can_create == "1" %}<a class="button" href="{{ articles_new_url }}">{{ articles_new }}</a>{% endif %}
    </div>
</section>

<section class="admin-section article-list-filters" aria-label="{{ articles_filter_heading }}">
    <form method="get" action="{{ articles_list_url }}" class="article-filter-form">
        <label for="articles-filter-query">{{ articles_filter_search }}
            <input id="articles-filter-query" type="search" name="q" value="{{ articles_filter_query }}" maxlength="120" placeholder="{{ articles_filter_placeholder }}" />
        </label>
        <label for="articles-filter-state">{{ articles_filter_status }}
            <select id="articles-filter-state" name="state">
                <option value="" {{ articles_filter_all_selected }}>{{ articles_filter_all }}</option>
                <option value="draft" {{ articles_filter_draft_selected }}>{{ articles_status_draft }}</option>
                <option value="pending" {{ articles_filter_pending_selected }}>{{ articles_status_pending }}</option>
                <option value="published" {{ articles_filter_published_selected }}>{{ articles_status_published }}</option>
            </select>
        </label>
        <button type="submit">{{ articles_filter_apply }}</button>
        {% if articles_filter_active == "1" %}<a class="button button-quiet" href="{{ articles_list_url }}">{{ articles_filter_clear }}</a>{% endif %}
    </form>
    <p class="field-help" role="status">{{ articles_filter_result_label }} <strong>{{ articles_filter_count }}</strong></p>
</section>

<section class="admin-section news-admin-list article-admin-list">
    <div class="news-admin-header" aria-hidden="true">
        <span>{{ articles_admin_title }}</span><span>{{ ui_state }}</span>
    </div>
    {% for articlerow in articlerow %}
    <article class="news-admin-row {{ articlerow.row_class }}">
        <div>
            <h2>{{ articlerow.title }}</h2>
            <p>{% if articles_is_page != "1" %}{{ articlerow.category }} · {% endif %}<code>{{ articlerow.slug }}.html</code></p>
            <p class="news-internal-meta">{{ articles_last_update }} {{ articlerow.date }}</p>
        </div>
        <div><span class="{{ articlerow.status_class }}">{{ articlerow.status }}</span>{% if articlerow.review_note %}<p class="review-note">{{ articles_review_returned }} : {{ articlerow.review_note }}</p>{% endif %}</div>
        <div class="news-row-actions article-row-actions">
            {% if articlerow.can_publish == "1" %}<form method="post" action="Admin-articles-status-{{ articlerow.id }}.html" class="inline-action article-action-slot">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
                <input type="hidden" name="article_version" value="{{ articlerow.version }}" />
                <input type="hidden" name="status" value="{{ articlerow.next_status }}" />
                <button class="button {{ articlerow.status_action_class }}" type="submit">{{ articlerow.status_action }}</button>
            </form>{% endif %}
            {% if articlerow.can_send_back == "1" %}<details class="article-review-details">
                <summary>{{ articles_review_send_back }}</summary>
                <form method="post" action="Admin-articles-status-{{ articlerow.id }}.html" class="article-review-form">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
                <input type="hidden" name="article_version" value="{{ articlerow.version }}" />
                <input type="hidden" name="status" value="draft" />
                <label>{{ articles_review_note_label }}
                    <textarea name="review_note" rows="2" maxlength="2000" required></textarea>
                </label>
                <button class="button button-quiet button-review" type="submit">{{ articles_review_send_back }}</button>
                </form>
            </details>{% endif %}
            <span class="article-action-slot"><a class="button button-quiet" href="{{ articlerow.edit_url }}">{{ ui_edit }}</a></span>
            {% if articlerow.menu_add_url %}<span class="article-action-slot"><a class="button button-quiet" href="{{ articlerow.menu_add_url }}">{{ articles_page_add_menu }}</a></span>{% endif %}
            <span class="article-action-slot">{% if articlerow.public_url %}<a class="button button-quiet" href="{{ articlerow.public_url }}">{{ ui_view }}</a>{% endif %}{% if articlerow.public_url == "" %}<form method="post" action="Admin-articles-preview-{{ articlerow.id }}.html" class="inline-action" target="_blank"><input type="hidden" name="csrf_token" value="{{ csrf_token }}" /><button class="button button-quiet" type="submit">{{ ui_preview }}</button></form>{% endif %}</span>
            <span class="article-action-slot">{% if articlerow.can_delete == "1" %}
            <form method="post" action="Admin-articles-delete-{{ articlerow.id }}.html" class="inline-action" data-confirm-delete data-confirm-title="{{ articlerow.title }}">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
                <button class="button-danger" type="submit">{{ ui_delete }}</button>
            </form>
            {% endif %}</span>
        </div>
    </article>
    {% endfor %}
</section>
{% if articles_pages_visible == "1" %}
<nav class="article-pagination" aria-label="{{ articles_page_navigation }}">
    <p>{{ articles_page_items }} {{ articles_page_from }}–{{ articles_page_to }} · {{ articles_page_current }} / {{ articles_page_total }}</p>
    <div class="article-pagination-links">
        {% if articles_page_previous_visible == "1" %}<a class="button button-quiet" href="{{ articles_page_previous_url }}">{{ articles_page_previous }}</a>{% endif %}
        {% if articles_page_next_visible == "1" %}<a class="button button-quiet" href="{{ articles_page_next_url }}">{{ articles_page_next }}</a>{% endif %}
    </div>
</nav>
{% endif %}
{% if articles_filter_active == "1" %}{% if articles_filter_no_matches == "1" %}<p class="empty-state">{{ articles_filter_no_matches_label }}</p>{% endif %}{% endif %}
{% if articles_filter_active == "0" %}{% if review_has_rows == "0" %}<p class="empty-state">{{ review_empty_help }}</p>{% endif %}{% endif %}

<dialog class="confirm-dialog" id="confirm-delete-dialog" aria-labelledby="articles-delete-dialog-title">
    <form method="dialog">
        <h2 id="articles-delete-dialog-title">{{ articles_delete_title }}</h2>
        <p>{{ articles_delete_description }} « <strong data-confirm-title></strong> ».</p>
        <div class="form-actions dialog-actions">
            <button class="button button-quiet" value="cancel">{{ ui_cancel }}</button>
            <button class="button-danger" value="confirm">{{ articles_delete_confirm }}</button>
        </div>
    </form>
</dialog>
