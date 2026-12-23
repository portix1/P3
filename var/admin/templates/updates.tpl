<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ ux_updates }}</h1></header>
<section id="core-update" aria-labelledby="core-update-title">
    <h2 id="core-update-title">{{ core_update_heading }}</h2>
    <p>{{ core_update_current }} : <strong>{{ core_update_installed }}</strong></p>
    {% if core_update_message %}
    <p class="status-message" role="status">{{ core_update_message }}</p>
    {% endif %}
    {% if core_update_warning %}<p class="error-box" role="alert">{{ core_update_warning }}</p>{% endif %}
    {% if core_update_target %}
    <p>{{ core_update_available }} : <strong>{{ core_update_target }}</strong></p>
    <form action="Admin-config-updates.html#core-update" method="post">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="core_target_version" value="{{ core_update_target }}" />
        <p>{{ core_update_help }}</p>
        <input type="hidden" name="confirm_core_update" value="1" />
        <p>{{ core_update_confirm }}</p>
        <p><button type="submit" name="install_core_update" value="1">{{ core_update_action }} {{ core_update_target }}</button></p>
    </form>
    {% else %}
    {% if core_update_failed == "1" %}<p>{{ core_update_unavailable }}</p>{% else %}<p>{{ core_update_none }}</p>{% endif %}
    {% endif %}
</section>
<section id="extension-updates" aria-labelledby="extension-updates-title">
    <h2 id="extension-updates-title">{{ extension_updates_heading }}</h2>
    <form action="Admin-config-updates.html#extension-updates" method="post">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <button type="submit" name="check_extension_updates" value="1">{{ extension_updates_check }}</button>
    </form>
    {% if extension_updates_status %}
    <p class="status-message" role="status">{{ extension_updates_status }}</p>
    {% endif %}
    {% if catalogue_message %}<p class="status-message" role="status">{{ catalogue_message }}</p>{% endif %}
    {% for update in extensionupdate %}
    <div class="catalogue-update">
        <p><strong>{{ update.name }}</strong> ({{ update.installed }} → {{ update.version }})</p>
        {% if update.notes %}<p class="section-help">{{ update.notes }}</p>{% endif %}
        {% if update.needs %}<p class="section-help">{{ update.needs }}</p>{% endif %}
        {% if update.offered == "1" %}
        <form action="Admin-config-updates.html#extension-updates" method="post" class="inline-action">
            <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
            <input type="hidden" name="kind" value="{{ update.kind }}" />
            <input type="hidden" name="id" value="{{ update.id }}" />
            <input type="hidden" name="version" value="{{ update.version }}" />
            <input type="hidden" name="sha256" value="{{ update.sha256 }}" />
            <button type="submit" name="catalogue_install" value="1">{{ catalogue_update }}</button>
        </form>
        {% endif %}
    </div>
    {% endfor %}
    {% if catalogue_update_all == "1" %}
    <form action="Admin-config-updates.html#extension-updates" method="post">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <p><button type="submit" name="catalogue_update_all" value="1">{{ catalogue_update_all_action }}</button></p>
    </form>
    {% endif %}
</section>

