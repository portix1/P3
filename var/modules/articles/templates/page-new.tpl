<header class="page-heading">
    <p class="eyebrow">{{ articles_admin_title }}</p>
    <h1>{{ articles_page_choose }}</h1>
    <p>{{ articles_page_choose_help }}</p>
</header>
<section class="admin-section">
    <ul class="page-template-list">
        {% for pagetemplate in pagetemplate %}<li><a class="button button-quiet" href="Admin-articles-pages-new.html?template={{ pagetemplate.id }}">{{ pagetemplate.name }}</a> <span>{{ pagetemplate.description }}</span></li>{% endfor %}
        <li><a class="button" href="Admin-articles-pages-new.html?template=empty">{{ articles_page_empty }}</a> <span>{{ articles_page_empty_help }}</span></li>
    </ul>
    <p><a href="Admin-articles-pages.html">{{ ui_cancel }}</a></p>
</section>
