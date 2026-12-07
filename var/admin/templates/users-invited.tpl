<header class="page-heading">
    <p class="eyebrow">{{ users_accounts }}</p>
    <h1>{{ invited_title }}</h1>
</header>
<section class="admin-section invite-done">
    <p><strong>{{ inv_first_name }}</strong> ({{ inv_email }}) — {{ inv_role_name }}</p>
    {% if inv_mail_sent == "1" %}<p class="status-message" role="status">{{ inv_mail_reason }}</p>{% endif %}
    {% if inv_mail_sent == "0" %}<p role="alert" class="error-box">{{ inv_mail_reason }}</p>{% endif %}
    <p><label for="invite-link">{{ invited_link_label }}</label><br />
    <input id="invite-link" class="invite-link" value="{{ inv_link }}" readonly size="60" />
    <button type="button" data-copy-target="invite-link" data-copied="{{ invited_copied }}">{{ invited_copy }}</button></p>
    <p><small>{{ invited_link_help }}</small></p>
    <p><a class="button" href="Admin-users.html">{{ invited_back }}</a> <a class="button button-quiet" href="Admin-users-invite.html">{{ invited_another }}</a></p>
</section>
<script src="var/admin/invitations.js" defer></script>
