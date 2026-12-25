<link rel="stylesheet" href="var/modules/nouveautes/assets/public.css?v=1.1.0">
<header class="content-heading">
    <h1>{{ nouveautes_title }}</h1>
    <p>{{ nouveautes_intro }}</p>
</header>
{% if nouveautes_can_refresh == "1" %}
<form method="post" action="nouveautes.html" class="p3-news-refresh">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    <button type="submit" name="nouveautes_refresh" value="1">{{ nouveautes_refresh }}</button>
    <small>{{ nouveautes_refresh_help }}</small>
</form>
{% if nouveautes_refresh_result %}<p class="status-message" role="status">{{ nouveautes_refresh_result }}</p>{% endif %}
{% endif %}
{% if nouveautes_has_items == "0" %}<p class="status-message" role="status">{{ nouveautes_empty }}</p>{% endif %}
<ol class="p3-releases">
{% for nouveaute in nouveaute %}
    <li class="p3-release p3-release-{{ nouveaute.kind }}">
        <p class="p3-release-meta"><span class="p3-release-kind">{{ nouveaute.label }}</span> <time datetime="{{ nouveaute.iso }}">{{ nouveaute.date }}</time></p>
        <h2>{{ nouveaute.title }}</h2>
        {% if nouveaute.text %}<p>{{ nouveaute.text }}</p>{% endif %}
        <p><a href="{{ nouveaute.url }}" rel="noopener">{{ nouveautes_more }}</a></p>
    </li>
{% endfor %}
</ol>
