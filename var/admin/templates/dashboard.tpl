<header class="page-heading"><h1>{{ home_question }}</h1></header>
{% if home_status_visible == "1" %}
<section class="home-status" aria-labelledby="home-status-heading">
<h2 id="home-status-heading">{{ home_status }}</h2>
<ul>
{% for item in home_status_items %}<li class="home-status-item is-{{ item.state }}"><span class="home-status-label">{{ item.label }}</span> <strong>{{ item.value }}</strong> <span class="home-status-state">{% if item.url %}<a href="{{ item.url }}">{{ item.text }}</a>{% else %}{{ item.text }}{% endif %}</span></li>{% endfor %}
</ul>
<p><a href="Admin-diagnostics.html">{{ home_status_details }}</a></p>
</section>
{% endif %}
{% if home_todo_visible == "1" %}
<section class="home-todo" aria-labelledby="home-todo-heading">
<h2 id="home-todo-heading">{{ home_todo }}</h2>
{% if home_starter_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ home_todo_starter }}</p>
<p><a href="Admin-starter.html">{{ home_todo_starter_action }}</a></p>
</div>
{% endif %}
{% if home_pages_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ home_pages_message }}</p>
<p><a href="Admin-articles-pages.html">{{ home_todo_page_action }}</a></p>
</div>
{% endif %}
{% if dashboard_review_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ dashboard_review_message }}</p>
<p><a href="Admin-articles.html?state=pending">{{ dashboard_review_action }}</a></p>
</div>
{% endif %}
{% if home_news_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ home_news_message }}</p>
<p><a href="Admin-news.html">{{ home_news_action }}</a></p>
</div>
{% endif %}
{% if home_unread_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ home_unread_message }}</p>
<p><a href="Admin-contact.html">{{ home_unread_action }}</a></p>
</div>
{% endif %}
{% if home_mail_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ home_mail_message }}</p>
<p><a href="Admin-config-mail.html">{{ home_mail_action }}</a></p>
</div>
{% endif %}
{% if home_fix_visible == "1" %}
<div class="dashboard-review-notice">
<p>{{ home_fix_message }}</p>
</div>
{% endif %}
</section>
{% endif %}
{% if home_drafts_visible == "1" %}
<section class="home-drafts" aria-labelledby="home-drafts-heading">
<h2 id="home-drafts-heading">{{ home_my_drafts }}</h2>
<ul>
{% for draft in home_drafts %}<li><a href="{{ draft.url }}">{{ draft.title }}</a>{% if draft.note %} <small>{{ home_reviewer_note }} {{ draft.note }}</small>{% endif %}</li>{% endfor %}
</ul>
<p><a href="Admin-articles.html">{{ home_my_drafts_all }}</a></p>
</section>
{% endif %}
{% if home_my_review_visible == "1" %}
<section class="home-drafts" aria-labelledby="home-review-heading">
<h2 id="home-review-heading">{{ home_my_review_heading }}</h2>
<ul>
{% for item in home_my_review %}<li><a href="{{ item.url }}">{{ item.title }}</a></li>{% endfor %}
</ul>
</section>
{% endif %}
{% if home_my_scheduled_visible == "1" %}
<section class="home-drafts" aria-labelledby="home-scheduled-heading">
<h2 id="home-scheduled-heading">{{ home_my_scheduled_heading }}</h2>
<ul>
{% for item in home_my_scheduled %}<li><a href="{{ item.url }}">{{ item.title }}</a> <small>{{ item.date }}</small></li>{% endfor %}
</ul>
</section>
{% endif %}
{% if home_audience_visible == "1" %}
<section class="home-drafts" aria-labelledby="home-audience-heading">
<h2 id="home-audience-heading">{{ home_audience_heading }}</h2>
<p><strong>{{ home_audience_visits }}</strong>{% if home_audience_change %} <small>{{ home_audience_change }}</small>{% endif %}</p>
{% if home_audience_best %}<p>{{ home_audience_best }}</p>{% endif %}
<p><a href="Admin-insights.html">{{ home_audience_link }}</a></p>
</section>
{% endif %}
<nav class="management-grid home-tasks" aria-label="{{ home_question }}">
{% for task in home_tasks %}<a class="management-card {{ task.color }}" href="{{ task.url }}" data-admin-icon="{{ task.icon }}"><strong>{{ task.label }}{% if task.badge %} <span class="nav-badge" aria-hidden="true">{{ task.badge }}</span><span class="visually-hidden">{{ task.badge_label }}</span>{% endif %}</strong>{% if task.help %}<span>{{ task.help }}</span>{% endif %}</a>{% endfor %}
</nav>
{% if home_has_more_tasks == "1" %}
<details class="home-more-tasks">
<summary>{{ home_more_tasks }}</summary>
<nav class="management-grid" aria-label="{{ home_more_tasks }}">
{% for task in home_extra_tasks %}<a class="management-card {{ task.color }}" href="{{ task.url }}" data-admin-icon="{{ task.icon }}"><strong>{{ task.label }}{% if task.badge %} <span class="nav-badge" aria-hidden="true">{{ task.badge }}</span><span class="visually-hidden">{{ task.badge_label }}</span>{% endif %}</strong>{% if task.help %}<span>{{ task.help }}</span>{% endif %}</a>{% endfor %}
</nav>
</details>
{% endif %}
