<link rel="stylesheet" href="var/modules/nouveautes/assets/public.css?v=1.0.0">
<header class="content-heading">
    <h1>{{ nouveautes_title }}</h1>
    <p>{{ nouveautes_intro }}</p>
</header>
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
