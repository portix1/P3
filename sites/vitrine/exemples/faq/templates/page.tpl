<header class="content-heading">
    <h1>{{ faq_title }}</h1>
    <p>{{ faq_intro }}</p>
</header>
{% if faq_has_items == "0" %}<p role="status">{{ faq_empty }}</p>{% endif %}
{% for faqitem in faqitem %}
<details class="faq-item">
    <summary>{{ faqitem.question }}</summary>
    <p>{{ faqitem.answer }}</p>
</details>
{% endfor %}
