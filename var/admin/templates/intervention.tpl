<header class="page-heading"><p class="eyebrow">{{ ux_configuration }}</p><h1>{{ intervention_title }}</h1></header>
<section class="intervention-panel" aria-labelledby="intervention-title">
    <p>{{ intervention_intro }}</p>
    {% if intervention_error %}<p role="alert" class="error-box">{{ intervention_error }}</p>{% endif %}
    {% if intervention_is_open == "1" %}
    <p class="status-message" role="status"><strong>{{ intervention_active }}</strong> {{ intervention_remaining }} {{ intervention_minutes }} min.</p>
    <form action="Admin-intervention.html" method="post">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="intervention_action" value="close" />
        <p><button type="submit">{{ intervention_close }}</button> <a href="{{ intervention_return }}">{{ intervention_back }}</a></p>
    </form>
    {% else %}
    {% if intervention_is_needed == "1" %}<p class="status-message" role="status">{{ intervention_needed }}</p>{% endif %}
    <form action="Admin-intervention.html" method="post">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="intervention_action" value="open" />
        <input type="hidden" name="retour" value="{{ intervention_return }}" />
        <p><label for="intervention-password">{{ intervention_password }}</label><br />
        <input type="password" id="intervention-password" name="pass" autocomplete="current-password" required /></p>
        <p><button type="submit">{{ intervention_open }}</button></p>
    </form>
    {% endif %}
</section>
