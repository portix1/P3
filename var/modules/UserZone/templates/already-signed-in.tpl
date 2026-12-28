<header class="content-heading login-heading">
    <p class="eyebrow">{{ ui_login }}</p>
    <h1>{{ signed_in_link_title }}</h1>
    <p>{{ signed_in_link_as }} <strong>{{ username }}</strong>. {{ signed_in_link_intro }}</p>
</header>
<section class="login-page-panel" aria-label="{{ signed_in_link_title }}">
    <form method="post" action="disconnect.html" class="login-form">
        <input type="hidden" name="csrf_token" value="{{ csrf_token }}" />
        <input type="hidden" name="link_route" value="{{ link_route }}" />
        <input type="hidden" name="link_token" value="{{ link_token }}" />
        <button type="submit">{{ signed_in_link_submit }}</button>
    </form>
    <p><a href="./">{{ signed_in_link_stay }}</a></p>
</section>
