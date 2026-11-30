<link rel="stylesheet" href="var/modules/share/assets/share-admin.css">
<header class="page-heading">
    <p class="eyebrow">{{ share_admin_eyebrow }}</p>
    <h1>{{ share_admin_title }}</h1>
    <p>{{ share_admin_help }}</p>
</header>

{% if share_message %}<p class="status-message {{ share_message_class }}" role="status">{{ share_message }}</p>{% endif %}

<form method="post" action="Admin-share.html" class="share-admin-form">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    <input type="hidden" name="share_action" value="save" />

    <section class="admin-section">
        <h2>{{ share_section_types }}</h2>
        <p class="field-help">{{ share_section_types_help }}</p>
        {% for type in share_admin_types %}
        <label class="share-admin-choice"><input type="checkbox" name="types[]" value="{{ type.key }}" {{ type.checked }} /> <span>{{ type.label }}</span></label>
        {% endfor %}
    </section>

    <section class="admin-section">
        <h2>{{ share_section_places }}</h2>
        <label class="share-admin-choice"><input type="checkbox" name="places[]" value="title" {{ share_place_title_checked }} /> <span>{{ share_place_title }}</span></label>
        <label class="share-admin-choice"><input type="checkbox" name="places[]" value="before" {{ share_place_before_checked }} /> <span>{{ share_place_before }}</span></label>
        <label class="share-admin-choice"><input type="checkbox" name="places[]" value="after" {{ share_place_after_checked }} /> <span>{{ share_place_after }}</span></label>
    </section>

    <section class="admin-section">
        <h2>{{ share_section_look }}</h2>
        <fieldset class="share-admin-fieldset">
            <legend>{{ share_style_label }}</legend>
            <label class="share-admin-choice"><input type="radio" name="style" value="menu" {{ share_style_menu_checked }} /> <span>{{ share_style_menu }}</span></label>
            <label class="share-admin-choice"><input type="radio" name="style" value="labels" {{ share_style_labels_checked }} /> <span>{{ share_style_labels }}</span></label>
            <label class="share-admin-choice"><input type="radio" name="style" value="icons" {{ share_style_icons_checked }} /> <span>{{ share_style_icons }}</span></label>
        </fieldset>
        <fieldset class="share-admin-fieldset">
            <legend>{{ share_colors_label }}</legend>
            <label class="share-admin-choice"><input type="radio" name="colors" value="theme" {{ share_colors_theme_checked }} /> <span>{{ share_colors_theme }}</span></label>
            <label class="share-admin-choice"><input type="radio" name="colors" value="mono" {{ share_colors_mono_checked }} /> <span>{{ share_colors_mono }}</span></label>
            <label class="share-admin-choice"><input type="radio" name="colors" value="official" {{ share_colors_official_checked }} /> <span>{{ share_colors_official }}</span></label>
        </fieldset>
        <fieldset class="share-admin-fieldset">
            <legend>{{ share_size_label }}</legend>
            <label class="share-admin-choice"><input type="radio" name="size" value="small" {{ share_size_small_checked }} /> <span>{{ share_size_small }}</span></label>
            <label class="share-admin-choice"><input type="radio" name="size" value="medium" {{ share_size_medium_checked }} /> <span>{{ share_size_medium }}</span></label>
            <label class="share-admin-choice"><input type="radio" name="size" value="large" {{ share_size_large_checked }} /> <span>{{ share_size_large }}</span></label>
        </fieldset>
    </section>

    <section class="admin-section">
        <h2>{{ share_section_networks }}</h2>
        <p class="field-help">{{ share_section_networks_help }}</p>
        <table class="share-admin-networks"><caption class="visually-hidden">{{ share_section_networks }}</caption>
            <thead><tr><th scope="col">{{ share_col_enabled }}</th><th scope="col">{{ share_col_network }}</th><th scope="col">{{ share_col_order }}</th></tr></thead>
            <tbody>
            {% for network in share_admin_networks %}
            <tr>
                <td><input type="checkbox" name="network[{{ network.key }}][enabled]" value="1" {{ network.checked }} aria-label="{{ network.label }}" /></td>
                <td>{{ network.label }}{% if network.note %}<br><small class="field-help">{{ network.note }}</small>{% endif %}</td>
                <td><input type="number" name="network[{{ network.key }}][position]" value="{{ network.position }}" min="1" max="99" inputmode="numeric" aria-label="{{ share_col_order }} — {{ network.label }}" /></td>
            </tr>
            {% endfor %}
            </tbody>
        </table>
    </section>

    <p><button type="submit" class="button">{{ share_save }}</button></p>
</form>
