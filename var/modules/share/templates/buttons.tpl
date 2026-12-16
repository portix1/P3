<div class="p3-share p3-share-style-{{ share_style }} p3-share-size-{{ share_size }} p3-share-colors-{{ share_colors }}" data-p3-share data-share-url="{{ share_url }}" data-share-url-copy="{{ share_url_copy }}" data-share-url-native="{{ share_url_native }}" data-share-url-mastodon="{{ share_url_mastodon }}" data-share-title="{{ share_title }}" data-msg-copy-ok="{{ share_copy_ok }}" data-msg-copy-fail="{{ share_copy_fail }}" data-msg-copy-manual="{{ share_copy_manual }}" data-msg-share-fail="{{ share_share_fail }}" data-msg-mastodon-invalid="{{ share_mastodon_invalid }}">
{% if share_menu == "1" %}
    <details class="p3-share-menu">
        <summary class="p3-share-toggle">{{ share_menu_icon }}<span class="p3-share-label">{{ share_menu_label }}</span></summary>
        <ul class="p3-share-list" aria-label="{{ share_group_label }}">
{% for button in share_buttons %}
            <li>{% include "./button.tpl" %}</li>
{% endfor %}
        </ul>
    </details>
{% else %}
    <ul class="p3-share-list" aria-label="{{ share_group_label }}">
{% for button in share_buttons %}
        <li>{% include "./button.tpl" %}</li>
{% endfor %}
    </ul>
{% endif %}
    <form class="p3-share-instance" data-share-mastodon hidden>
        <label>{{ share_mastodon_label }} <input type="text" name="instance" inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="mastodon.social"></label>
        <p class="p3-share-help">{{ share_mastodon_help }}</p>
        <button type="submit" class="p3-share-button">{{ share_mastodon_submit }}</button>
        <button type="button" class="p3-share-button" data-share-cancel>{{ share_mastodon_cancel }}</button>
    </form>
    <div class="p3-share-fallback" data-share-fallback hidden><input type="text" readonly value="{{ share_url_copy }}" aria-label="{{ share_copy_manual }}"></div>
    <p class="p3-share-status" role="status" aria-live="polite" data-share-status></p>
</div>
