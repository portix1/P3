<header class="page-heading">
    <p class="eyebrow">{{ ui_news }}</p>
    <h1>{{ news_form_title }}</h1>
    <p>{{ news_admin_form_help }}</p>
</header>

{% if news_message %}<p class="status-message" role="status">{{ news_message }}</p>{% endif %}
{% if news_review_pending == "1" %}<p class="review-banner" role="status">{{ news_review_pending_notice }}</p>{% endif %}
{% if news_review_note %}<p class="review-note-banner">{{ content_review_returned }} : {{ news_review_note }}</p>{% endif %}
{% if news_scheduled_notice %}<p class="review-banner" role="status">{{ news_scheduled_notice }}</p>{% endif %}
{% if news_versions_url %}<p><a href="{{ news_versions_url }}">{{ versions_link }}</a></p>{% endif %}

<form method="post" action="{{ news_form_action }}" class="news-editor-form" data-unsaved-warning="1">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    {% if news_mode == "published" %}<input type="hidden" name="status" value="published" />{% endif %}
    {% if news_mode == "scheduled" %}<input type="hidden" name="status" value="scheduled" />{% endif %}
    <div class="news-form-grid">
        <label>{{ news_admin_title }}
            <input type="text" name="title" value="{{ news_title }}" maxlength="250" required />
        </label>
        {% if news_can_pin == "1" %}<label class="news-pin-option">
            <span>{{ news_admin_pin }}</span>
            <span><input type="checkbox" name="is_pinned" value="1" {{ news_pinned_checked }} /> {{ news_admin_pin_help }}</span>
        </label>{% endif %}
    </div>
    <details class="field-optional">
        <summary>{{ news_admin_public_url }}</summary>
        <label><span class="visually-hidden">{{ news_admin_public_url }}</span>
            <span class="slug-field"><span>/</span><input type="text" name="slug" value="{{ news_slug }}" maxlength="180" placeholder="{{ news_admin_slug_placeholder }}" /><span>.html</span></span>
        </label>
        <small>{{ news_admin_slug_help }}</small>
    </details>

    <label for="news-intro">{{ news_admin_intro }}</label>
    <p class="portix-editor-help" id="news-intro-help">{{ news_admin_intro_help }}</p>
    <div class="portix-editor portix-editor--compact" data-portix-editor="1" data-editor-label="{{ news_admin_intro }}" data-upload-url="Admin-news-upload-image.html">
        <textarea class="portix-editor-source" id="news-intro" name="intro" rows="7" aria-describedby="news-intro-help">{{ news_intro }}</textarea>
        <div class="portix-editor-surface"></div>
    </div>

    <label for="news-body">{{ news_admin_body }}</label>
    <p class="portix-editor-help" id="news-body-help">{{ news_admin_body_help }}</p>
    <div class="portix-editor" data-portix-editor="1" data-editor-label="{{ news_admin_body }}" data-upload-url="Admin-news-upload-image.html">
        <textarea class="portix-editor-source" id="news-body" name="content" rows="18" aria-describedby="news-body-help">{{ news_content }}</textarea>
        <div class="portix-editor-surface"></div>
    </div>

    <div class="article-featured">
        <label class="form-grid-wide">{{ news_admin_featured_image }}
            <input type="text" name="featured_image" value="{{ news_featured_image }}" maxlength="500" placeholder="var/uploads/images/image.webp" data-p3-image-field />
            <small>{{ news_admin_featured_image_help }}</small>
        </label>
    </div>

    {% if news_can_publish == "1" %}{% if news_mode != "published" %}<div class="schedule-field">
        <label>{{ content_schedule_label }}
            <input type="datetime-local" name="publish_at" value="{{ news_publish_at_value }}" min="{{ news_publish_min }}" />
        </label>
        <small>{{ news_schedule_zone_text }}</small>
    </div>{% endif %}{% endif %}
    <div class="form-actions news-form-actions">
        {% if news_review_required == "1" %}
        <button type="submit" name="status" value="draft">{{ content_save_draft }}</button>
        <button type="submit" name="submit_review" value="1">{{ content_review_request }}</button>
        {% endif %}
        {% if news_can_publish == "1" %}
        {% if news_mode == "published" %}
        <button type="submit" name="status" value="published">{{ content_save_published }}</button>
        <button type="submit" name="status" value="draft" class="button button-quiet">{{ content_unpublish }}</button>
        {% endif %}
        {% if news_mode == "scheduled" %}
        <button type="submit" name="status" value="scheduled">{{ content_schedule_save }}</button>
        <button type="submit" name="status" value="published">{{ content_publish_now }}</button>
        <button type="submit" name="status" value="draft" class="button button-quiet">{{ content_schedule_cancel }}</button>
        {% endif %}
        {% if news_mode == "draft" %}
        <button type="submit" name="status" value="draft">{{ content_save_draft }}</button>
        <button type="submit" name="status" value="published">{{ content_publish }}</button>
        <button type="submit" name="status" value="scheduled" class="button button-quiet">{{ content_schedule_button }}</button>
        {% endif %}
        {% endif %}
        <button class="button button-quiet" type="submit" formaction="{{ news_preview_action }}" formtarget="_blank" formnovalidate data-preview-submit="1">{{ ui_preview }}</button>
        <a class="button button-quiet" href="Admin-news.html">{{ ui_cancel }}</a>
    </div>
</form>
