<header class="page-heading">
    <h1>{{ faq_admin }}</h1>
    <p>{{ faq_help }}</p>
</header>
{% if faq_error %}<p class="error-box" role="alert">{{ faq_error }}</p>{% endif %}
<form method="post" action="Admin-faq.html" class="settings-form">
    <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
    <input type="hidden" name="id" value="{{ faq_form_id }}" />
    <p><label for="faq-question">{{ faq_question }}</label>
    <input id="faq-question" type="text" name="question" maxlength="200" required value="{{ faq_form_question }}" /></p>
    <p><label for="faq-answer">{{ faq_answer }}</label>
    <textarea id="faq-answer" name="answer" rows="5" maxlength="2000" required>{{ faq_form_answer }}</textarea></p>
    <p><label for="faq-position">{{ faq_position }}</label>
    <input id="faq-position" name="position" type="number" min="0" max="999" value="{{ faq_form_position }}" /></p>
    <button type="submit" class="primary">{{ faq_save }}</button>
</form>
<ul>
{% for faqitem in faqitem %}
    <li>
        {{ faqitem.question }}
        <a href="Admin-faq.html?edit={{ faqitem.id }}" aria-label="{{ faq_edit }} : {{ faqitem.question }}">{{ faq_edit }}</a>
        {% if is_admin == "1" %}
        <form method="post" action="Admin-faq.html" data-confirm-message="{{ faq_confirm }}">
            <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
            <input type="hidden" name="faq_action" value="delete" />
            <input type="hidden" name="id" value="{{ faqitem.id }}" />
            <button type="submit" aria-label="{{ faq_delete }} : {{ faqitem.question }}">{{ faq_delete }}</button>
        </form>
        {% endif %}
    </li>
{% endfor %}
</ul>
