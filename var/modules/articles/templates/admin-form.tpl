<header class="page-heading">
    <p class="eyebrow">{{ articles_admin_title }}</p>
    <h1>{{ articles_form_title }}</h1>
    <p>{{ articles_form_help }}</p>
</header>

{% if articles_message %}<p class="status-message" role="status">{{ articles_message }}</p>{% endif %}
{% if articles_legal_warning == "1" %}<p class="review-note-banner" role="note">{{ articles_page_legal_warning }}</p>{% endif %}
{% if articles_versions_url %}<p><a href="{{ articles_versions_url }}">{{ versions_link }}</a></p>{% endif %}
{% if review_is_pending == "1" %}<p class="review-banner" role="status">{{ articles_review_pending_edit_notice }}</p>{% endif %}
{% if review_note_value %}<p class="review-note-banner">{{ articles_review_returned }} : {{ review_note_value }}</p>{% endif %}

<form method="post" action="{{ articles_form_action }}" class="news-editor-form" data-unsaved-warning="1" data-article-autosave="{{ articles_autosave_url }}">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    {% if articles_mode == "published" %}<input type="hidden" name="status" value="published" />{% endif %}
    {% if articles_mode == "scheduled" %}<input type="hidden" name="status" value="scheduled" />{% endif %}
    <input type="hidden" name="from_page" value="{{ articles_return_page }}" />
    <input type="hidden" name="from_state" value="{{ articles_return_state }}" />
    <input type="hidden" name="from_q" value="{{ articles_return_q }}" />
    <input type="hidden" name="base_updated_at" value="{{ articles_autosave_base }}" />
    <textarea id="article-autosave-snapshot" hidden aria-hidden="true" aria-label="Sauvegarde de récupération privée">{{ articles_autosave_snapshot }}</textarea>
    <p class="article-autosave-status" id="article-autosave-status" role="status" aria-live="polite"></p>
    {% if articles_scheduled_notice %}<p class="review-banner" role="status">{{ articles_scheduled_notice }}</p>{% endif %}
    {% if articles_can_publish != "1" %}<input type="hidden" name="status" value="draft" />{% endif %}
    <label>{{ articles_field_title }}
        <input type="text" name="title" value="{{ articles_title_value }}" maxlength="250" required />
    </label>
    {% if review_required == "1" %}<p class="field-help">{{ articles_review_next_step }}</p>{% endif %}

    {% if articles_is_page != "1" %}<label>{{ articles_field_category }}
        <select name="category_id">
            {% for categoryoption in categoryoption %}
            <option value="{{ categoryoption.id }}" {{ categoryoption.selected }}>{{ categoryoption.name }}</option>
            {% endfor %}
        </select>
    </label>{% endif %}

    <label for="article-body">{{ articles_field_body }}</label>
    <p class="portix-editor-help" id="article-body-help">{{ articles_body_help }}</p>
    <div class="portix-editor" data-portix-editor="1" data-editor-label="{{ articles_field_body }}" data-upload-url="Admin-articles-upload-image.html">
        <textarea class="portix-editor-source" id="article-body" name="content" rows="18" aria-describedby="article-body-help">{{ articles_body_value }}</textarea>
        <div class="portix-editor-surface"></div>
    </div>

    <div class="article-featured">
        <label class="form-grid-wide">{{ articles_field_featured_image }}
            <input type="text" name="featured_image" value="{{ articles_featured_image_value }}" maxlength="500" placeholder="var/uploads/images/image.webp" data-p3-image-field />
            <small>{{ articles_field_featured_image_help }}</small>
        </label>
    </div>

    <details class="article-more-options" {% if articles_options_open == "1" %}open="open"{% endif %}>
        <summary>{{ articles_more_options }}</summary>
    <details class="field-optional">
        <summary>{{ articles_field_url }}</summary>
        <label><span class="visually-hidden">{{ articles_field_url }}</span>
            <span class="slug-field"><span>/</span><input type="text" name="slug" value="{{ articles_slug_value }}" maxlength="180" placeholder="{{ articles_slug_placeholder }}" /><span>.html</span></span>
        </label>
        <small>{{ articles_slug_help }}</small>
    </details>
    <label for="article-summary">{{ articles_field_summary }}</label>
    <textarea id="article-summary" name="summary" rows="3" maxlength="170">{{ articles_summary_value }}</textarea>
    <small>{{ articles_field_summary_help }}</small>
    <p class="article-summary-suggestion" data-summary-suggestion hidden><span>{{ articles_summary_suggestion }}</span> <q></q> <button type="button" class="button button-quiet">{{ articles_summary_use }}</button></p>

    <fieldset>
        <legend>{{ articles_reading_settings }}</legend>
        <input type="hidden" name="reading_settings_present" value="1">
        <label><input type="checkbox" name="toc_enabled" value="1" {{ article_toc_checked }}>{{ articles_heading_toc_enable }}</label>
        {% if articles_is_page == "1" %}<label><input type="checkbox" name="folded" value="1" {{ article_folded_checked }}>{{ articles_folded_enable }}</label>
        <small>{{ articles_folded_help }}</small>{% endif %}
        {% if articles_is_page != "1" %}<details><summary>{{ articles_related }}</summary>
            <p>{{ articles_related_help }}</p>
            <p class="article-picker-hint">{{ articles_picker_related_order }}</p>
            <div class="article-picker" data-article-picker>
            <div class="article-picker-controls" data-picker-controls hidden>
<label>{{ articles_picker_search }}<input type="search" data-picker-search autocomplete="off" placeholder="{{ articles_picker_search_hint }}"></label>
<label>{{ articles_picker_category }}<select data-picker-category-filter><option value="">{{ articles_picker_all_categories }}</option></select></label>
<p data-picker-count role="status" aria-live="polite" data-format="{{ articles_picker_count }}"></p>
</div>
            <ol data-series-order>{% for relationoption in relationoption %}<li data-picker-row data-picker-title="{{ relationoption.title }}" data-picker-category="{{ relationoption.category }}" data-picker-category-id="{{ relationoption.category_id }}">
                <label><input type="checkbox" name="related[]" value="{{ relationoption.id }}" {{ relationoption.checked }}>{{ relationoption.title }} <small>{{ relationoption.category }} · {{ relationoption.status }}</small></label>
                <span class="article-picker-order" data-picker-order>
                <label>{{ articles_series_position }}<input type="number" name="related_positions[{{ relationoption.id }}]" min="0" value="{{ relationoption.position }}"></label>
                <button type="button" data-series-move="up" title="{{ articles_series_up }}" aria-label="{{ articles_series_up }}">↑</button>
                <button type="button" data-series-move="down" title="{{ articles_series_down }}" aria-label="{{ articles_series_down }}">↓</button>
                </span>
            </li>{% endfor %}</ol>
            <button type="button" data-picker-more hidden>{{ articles_picker_more }}</button>
            </div>
        </details>
        {% endif %}
    </fieldset>
    {{ articles_editor_sections }}
    <link rel="stylesheet" href="var/modules/articles/article-picker.css?v={{ articles_asset_version }}">
    <script src="var/modules/articles/article-picker.js?v={{ articles_asset_version }}" defer></script>
    <script src="var/modules/articles/series-order.js?v={{ articles_asset_version }}" defer></script>
    <script src="var/modules/articles/summary-suggestion.js?v={{ articles_asset_version }}" defer></script>

    <div class="article-optional-metadata">
        {% if articles_is_page != "1" %}<h3>{{ articles_optional_metadata }}</h3>
        <p class="field-help">{{ articles_optional_metadata_help }}</p>{% endif %}
    <div class="news-form-grid">
        {% if articles_is_page != "1" %}<label>{{ articles_field_author }}
            <input type="text" name="author_name" value="{{ articles_author_value }}" maxlength="160" />
            <small>{{ articles_field_author_help }}</small>
        </label>
        {% endif %}
        <label class="form-grid-wide">{{ articles_field_share_media }}
            <input type="text" name="share_media" value="{{ articles_share_media_value }}" maxlength="500" placeholder="var/uploads/media/podcast.mp3" />
            <small>{{ articles_field_share_media_help }}</small>
        </label>
    </div>

    </div>

    </details>

    {% if articles_can_publish == "1" %}{% if articles_mode != "published" %}<div class="schedule-field">
        <label>{{ articles_schedule_label }}
            <input type="datetime-local" name="publish_at" value="{{ articles_publish_at_value }}" min="{{ articles_publish_min }}" />
        </label>
        <small>{{ articles_schedule_zone_text }}</small>
    </div>{% endif %}{% endif %}
    {% if articles_signal_update_visible == "1" %}<label class="checkbox-label article-signal-update">
        <input type="checkbox" name="signal_update" value="1" checked />
        <span><strong>{{ articles_signal_update }}</strong><small>{{ articles_signal_update_help }}</small></span>
    </label>{% endif %}
    {% if articles_incomplete == "1" %}<div class="review-note-banner" id="page-incomplete" role="alert">
        <p><strong>{{ articles_page_incomplete_intro }}</strong></p>
        <ul>{% for placeholder in placeholder %}<li>{{ placeholder.text }}</li>{% endfor %}</ul>
        <p><a class="button button-quiet" href="#article-body">{{ articles_page_keep_writing }}</a>
        <button type="submit" name="status_anyway" value="{{ articles_incomplete_status }}">{{ articles_page_publish_anyway }}</button></p>
    </div>{% endif %}
    <div class="form-actions news-form-actions">
        {% if articles_can_publish != "1" %}
        <button type="submit">{{ articles_save_draft }}</button>
        {% if review_required == "1" %}<button type="submit" name="submit_review" value="1">{{ articles_review_request }}</button>{% endif %}
        {% endif %}
        {% if articles_can_publish == "1" %}
        {% if articles_mode == "published" %}
        <button type="submit" name="status" value="published">{{ articles_save_first }}</button>
        <button type="submit" name="status" value="draft" class="button button-quiet">{{ articles_unpublish }}</button>
        {% endif %}
        {% if articles_mode == "scheduled" %}
        <button type="submit" name="status" value="scheduled">{{ articles_schedule_save }}</button>
        <button type="submit" name="status" value="published">{{ articles_publish_now }}</button>
        <button type="submit" name="status" value="draft" class="button button-quiet">{{ articles_schedule_cancel }}</button>
        {% endif %}
        {% if articles_mode == "draft" %}
        <button type="submit" name="status" value="draft">{{ articles_save_draft }}</button>
        <button type="submit" name="status" value="published">{{ articles_publish }}</button>
        <button type="submit" name="status" value="scheduled" class="button button-quiet">{{ articles_schedule_button }}</button>
        {% endif %}
        {% endif %}

        <button class="button button-quiet" type="submit" formaction="{{ articles_preview_action }}" formtarget="_blank" formnovalidate data-preview-submit="1">{{ ui_preview }}</button>
        <a class="button button-quiet" href="{{ articles_return_url }}">{{ ui_cancel }}</a>
    </div>
</form>
{% if articles_convert_url %}
<details class="field-optional article-convert">
    <summary>{% if articles_is_page == "1" %}{{ articles_to_article }}{% endif %}{% if articles_is_page != "1" %}{{ articles_to_page }}{% endif %}</summary>
    <p>{% if articles_is_page == "1" %}{{ articles_to_article_help }}{% endif %}{% if articles_is_page != "1" %}{{ articles_to_page_help }}{% endif %}</p>
    <form method="post" action="{{ articles_convert_url }}">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="article_version" value="{{ articles_convert_version }}" />
        <button type="submit" class="button button-quiet">{% if articles_is_page == "1" %}{{ articles_to_article }}{% endif %}{% if articles_is_page != "1" %}{{ articles_to_page }}{% endif %}</button>
    </form>
</details>
{% endif %}
