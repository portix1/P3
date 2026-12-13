<header class="page-heading">
    <p class="eyebrow">{{ users_accounts }}</p>
    <h1>{{ invite_title }}</h1>
    <p>{{ invite_intro }}</p>
</header>
{% if inv_error %}<p role="alert" class="error-box">{{ inv_error }}</p>{% endif %}
<form method="post" action="Admin-users-invite.html" class="admin-section invite-form" data-p3-confirm="user.invite_admin" data-p3-confirm-if="role=admin">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    <p><label for="invite-first-name">{{ invite_first_name }}</label><br />
    <input id="invite-first-name" name="first_name" value="{{ inv_first_name }}" maxlength="100" autocomplete="off" /></p>
    <p><label for="invite-email">{{ invite_email }}</label><br />
    <input id="invite-email" type="email" name="email" value="{{ inv_email }}" maxlength="254" autocomplete="off" required /></p>
    <fieldset class="invite-roles">
        <legend>{{ invite_role }}</legend>
        <label class="role-card"><input type="radio" name="role" value="redactor" {{ inv_role_redactor_checked }} />
            <strong>{{ role_name_redactor }}</strong><span>{{ role_desc_redactor }}</span></label>
        <label class="role-card"><input type="radio" name="role" value="autonomous" {{ inv_role_autonomous_checked }} />
            <strong>{{ role_name_autonomous }}</strong><span>{{ role_desc_autonomous }}</span></label>
        <label class="role-card"><input type="radio" name="role" value="admin" {{ inv_role_admin_checked }} />
            <strong>{{ role_name_admin }}</strong><span>{{ role_desc_admin }}</span></label>
    </fieldset>
    {% if inv_has_categories == "1" %}
    <details class="invite-more"{% if inv_more_open == "1" %} open{% endif %}>
        <summary>{{ invite_more }}</summary>
        <fieldset>
            <legend>{{ invite_categories }}</legend>
            <p>{{ invite_categories_help }}</p>
            {% for invcategory in invcategory %}
            <label><input type="checkbox" name="categories[]" value="{{ invcategory.id }}" {{ invcategory.checked }} /> {{ invcategory.name }}</label><br />
            {% endfor %}
        </fieldset>
    </details>
    {% endif %}
    <p><button type="submit">{{ invite_submit }}</button> <a class="button button-quiet" href="Admin-users.html">{{ ui_cancel }}</a></p>
</form>
