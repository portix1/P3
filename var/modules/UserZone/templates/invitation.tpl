<header class="content-heading login-heading">
    <p class="eyebrow">{{ ui_login }}</p>
    <h1>{% if invitation_first_name %}{{ invitation_welcome }} {{ invitation_first_name }}{% else %}{{ invitation_title }}{% endif %}</h1>
    <p>{{ invitation_intro }}</p>
</header>
<section class="login-page-panel" aria-label="{{ invitation_title }}">
    {% if invitation_error %}<p class="login-message" role="alert">{{ invitation_error }}</p>{% endif %}
    {% if invitation_valid == "1" %}
    <form method="post" action="invitation.html" class="login-form" data-password-form
        data-same="{{ password_check_same }}" data-different="{{ password_check_different }}" data-short="{{ password_check_short }}">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="invitation_token" value="{{ invitation_token }}" />
        <p>{{ invitation_email_label }} : <strong>{{ invitation_email }}</strong></p>
        <label for="invitation-pseudo">{{ invitation_pseudo_label }}</label>
        <input id="invitation-pseudo" name="pseudo" value="{{ invitation_pseudo }}" minlength="2" maxlength="64" pattern="[A-Za-z0-9_.\-]{2,64}" autocomplete="username" required />
        <small>{{ invitation_pseudo_help }}</small>
        <label for="invitation-pass1">{{ password_reset_new }}</label>
        <input type="password" id="invitation-pass1" name="pass1" minlength="12" maxlength="4096" autocomplete="new-password" required />
        <small>{{ invitation_password_help }}</small>
        <label for="invitation-pass2">{{ password_reset_confirm }}</label>
        <input type="password" id="invitation-pass2" name="pass2" minlength="12" maxlength="4096" autocomplete="new-password" required />
        <p class="password-match" data-password-match role="status" aria-live="polite"></p>
        <button type="submit">{{ invitation_submit }}</button>
    </form>
    <script src="{{ password_check_script }}" defer></script>
    {% endif %}
    {% if invitation_valid == "0" %}
    <p><a href="login.html">{{ password_reset_back_login }}</a></p>
    {% endif %}
</section>
