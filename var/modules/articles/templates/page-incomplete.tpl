<header class="page-heading"><h1>{{ incomplete_title }}</h1></header>
<section class="admin-section" role="alert">
    <p><strong>{{ articles_page_incomplete_intro }}</strong></p>
    <ul>{% for placeholder in placeholder %}<li>{{ placeholder.text }}</li>{% endfor %}</ul>
    <form method="post" action="{{ incomplete_action }}">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="article_version" value="{{ incomplete_version }}" />
        <input type="hidden" name="status" value="published" />
        <input type="hidden" name="publish_incomplete" value="1" />
        <p><a class="button" href="{{ incomplete_edit_url }}">{{ articles_page_keep_writing }}</a>
        <button type="submit" class="button button-quiet">{{ articles_page_publish_anyway }}</button></p>
    </form>
</section>
