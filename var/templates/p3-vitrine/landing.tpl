<section class="hero">
    <div class="wrap hero-grid">
        <div class="hero-copy">
            {% if p3_latest_version %}<p class="hero-news"><a href="nouveautes.html">P3 {{ p3_latest_version }} est disponible</a></p>{% endif %}
            <h1>{{ theme_text_hero_title }}</h1>
            <p class="hero-lead">{{ theme_text_hero_lead }}</p>
            <div class="hero-actions">
                <a class="cta cta-invert" href="https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php">{{ theme_text_cta }}</a>
                <a class="link-strong" href="articles-categorie-mode-d-emploi.html">Ouvrir le mode d’emploi</a>
            </div>
            <p class="hero-facts">Libre et gratuit. Un seul fichier de 70 Ko à déposer chez votre hébergeur.</p>
        </div>
        <div class="habits" data-habits>
            <div class="habit-tabs" role="group" aria-label="Changer le thème du site montré en exemple">
                <button type="button" aria-pressed="true" data-habit="carnet">Carnet</button>
                <button type="button" aria-pressed="false" data-habit="orange">Orange</button>
                <button type="button" aria-pressed="false" data-habit="surf">Surf</button>
                <button type="button" aria-pressed="false" data-habit="scene">Scène</button>
                <button type="button" aria-pressed="false" data-habit="brutal">Brutal</button>
                <button type="button" aria-pressed="false" data-habit="terminal">Terminal</button>
                <button type="button" aria-pressed="false" data-habit="cupertino">Cupertino</button>
                <button type="button" aria-pressed="false" data-habit="laterale">Latérale</button>
            </div>
            <figure class="window">
                <img data-habit-image src="var/templates/p3-vitrine/assets/habit-carnet.webp" width="1280" height="800" alt="Le site d’exemple « Terre &amp; Four », habillé avec le thème Carnet" />
            </figure>
            <p class="note note-tabs" aria-hidden="true"><svg viewBox="0 0 90 70"><path d="M8 62C4 34 22 12 74 12"/><path d="M60 3l15 9-13 11"/></svg><span>Cliquez : le contenu reste,<br />le thème change</span></p>
        </div>
    </div>
</section>

<section class="spaces" aria-labelledby="t-spaces">
    <div class="wrap">
        <h2 id="t-spaces" class="huge">Que voulez-vous faire&nbsp;?</h2>
        <p class="lead">C’est la première phrase que P3 vous adresse, chaque fois que vous vous connectez. Les réponses sont des verbes, rangés en trois espaces qui gardent toujours la même couleur.</p>
    </div>
    <div class="space-columns">
        <div class="space space-write">
            <h3>Rédaction</h3>
            <p>Pour écrire et illustrer.</p>
            <ul><li>Écrire un article</li><li>Écrire une actualité</li><li>Écrire des pages</li><li>Annoncer un événement</li><li>Publier des albums d’images</li><li>Envoyer une newsletter</li></ul>
            <a href="articles-categorie-rediger.html">Le guide pour rédiger</a>
        </div>
        <div class="space space-manage">
            <h3>Administration</h3>
            <p>Pour faire vivre le site à plusieurs.</p>
            <ul><li>Inviter quelqu’un</li><li>Lire les messages reçus</li><li>Classer en catégories</li><li>Suivre un autre site</li><li>Voir les visites</li></ul>
            <a href="articles-categorie-administrer.html">Le guide pour administrer</a>
        </div>
        <div class="space space-setup">
            <h3>Configuration</h3>
            <p>Pour ce qu’on règle une fois.</p>
            <ul><li>Me guider pas à pas</li><li>Choisir les fonctions</li><li>Personnaliser le thème</li><li>Modifier le menu</li><li>Mettre à jour</li></ul>
            <a href="articles-categorie-administrer.html">Les réglages expliqués</a>
        </div>
    </div>
</section>

<section class="install" id="installer" aria-labelledby="t-install">
    <div class="wrap">
        <h2 id="t-install">En ligne en trois gestes</h2>
        <p class="lead">Pas de base de données à créer, pas de ligne de commande. P3 range tout dans un fichier, sur votre espace, chez votre hébergeur.</p>
        <ol class="steps">
            <li>
                <div class="step-visual step-file" aria-hidden="true"><span class="file"><span>php</span></span><code>p3-installer.php</code></div>
                <h3>Téléchargez</h3>
                <p>Un seul fichier, pris directement sur GitHub. Il ira chercher la dernière version de P3 et vérifiera sa signature.</p>
            </li>
            <li>
                <div class="step-visual"><img src="var/templates/p3-vitrine/assets/install-choix.webp" width="900" height="975" loading="lazy" alt="L’installeur propose les fonctions et l’apparence de départ" /></div>
                <h3>Déposez et choisissez</h3>
                <p>Placez-le dans un dossier vide, ouvrez son adresse dans votre navigateur, puis répondez&nbsp;: quelles fonctions, quelle apparence, quel nom&nbsp;?</p>
            </li>
            <li>
                <div class="step-visual"><img src="var/templates/p3-vitrine/assets/install-fini.webp" width="900" height="720" loading="lazy" alt="L’installeur annonce que le site est installé" /></div>
                <h3>Entrez</h3>
                <p>L’installeur s’efface. P3 vous demande ce que vous voulez présenter, puis <a href="site-de-depart.html">prépare vos pages</a>, votre menu et votre accueil.</p>
            </li>
        </ol>
        <div class="install-foot">
            <a class="cta" href="https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php">{{ theme_text_cta }}</a>
            <p>Il faut un hébergement avec PHP 8.2 ou plus récent. L’installeur contrôle le reste. <a href="installer-p3.html">Installer P3, image par image</a></p>
        </div>
    </div>
</section>

<section class="try" aria-labelledby="t-try">
    <div class="wrap try-grid">
        <div class="try-copy">
            <h2 id="t-try">Changez cette page</h2>
            <p class="lead">Vraiment. Touchez aux réglages : tout ce site se transforme, pour vous seul.</p>
            <form class="tuner" data-tuner>
                <fieldset><legend>La couleur</legend>
                    <div class="swatches">
                        <label><input type="radio" name="brand" value="#2442ee" checked /><span class="swatch-2442ee"></span><em>Bleu P3</em></label>
                        <label><input type="radio" name="brand" value="#0a6b52" /><span class="swatch-0a6b52"></span><em>Sapin</em></label>
                        <label><input type="radio" name="brand" value="#b3261e" /><span class="swatch-b3261e"></span><em>Guirlande</em></label>
                        <label><input type="radio" name="brand" value="#6a1b9a" /><span class="swatch-6a1b9a"></span><em>Prune</em></label>
                        <label><input type="radio" name="brand" value="#17172f" /><span class="swatch-17172f"></span><em>Encre</em></label>
                    </div>
                </fieldset>
                <fieldset><legend>Les titres</legend>
                    <div class="choices">
                        <label><input type="radio" name="font" value="" checked /><span>Bricolage</span></label>
                        <label><input type="radio" name="font" value="Georgia, serif" /><span class="face-serif">Georgia</span></label>
                        <label><input type="radio" name="font" value="ui-monospace, Menlo, Consolas, monospace" /><span class="face-mono">Machine</span></label>
                    </div>
                </fieldset>
                <label class="range"><span>L’arrondi des coins</span><input type="range" name="radius" min="0" max="32" step="2" value="14" /></label>
                <button type="reset" class="ghost">Remettre comme avant</button>
            </form>
        </div>
        <div class="try-shot">
            <figure class="window"><img src="var/templates/p3-vitrine/assets/editeur.webp" width="1440" height="860" loading="lazy" alt="L’éditeur de thème de P3 : les réglages à gauche, le vrai site à droite" /></figure>
            <p>L’éditeur de thème de P3 marche ainsi, sur votre vrai site : cliquez sur une partie, réglez-la, essayez, puis publiez. Vos visiteurs ne voient rien avant.</p>
        </div>
    </div>
</section>

<section class="calm" aria-labelledby="t-calm">
    <div class="wrap calm-grid">
        <div>
            <h2 id="t-calm">Rien ne change sans vous</h2>
            <p class="lead">Se tromper fait partie du métier. P3 est construit pour que ce ne soit jamais grave.</p>
            <dl>
                <dt>Les réglages attendent votre feu vert</dt>
                <dd>Vous modifiez, P3 met de côté. Un récapitulatif montre l’avant et l’après, puis votre mot de passe applique tout d’un coup.</dd>
                <dt>Un texte supprimé se récupère</dt>
                <dd>Corbeille, bouton Annuler et versions précédentes de chaque article.</dd>
                <dt>On peut remonter le temps</dt>
                <dd>Créez un point de retour avant de grands travaux et remettez les textes, leurs images et les réglages à cette date.</dd>
                <dt>Les mises à jour sont signées</dt>
                <dd>P3 refuse un fichier qui ne vient pas de ses auteurs.</dd>
                <dt>Les visites se comptent sur place</dt>
                <dd>Vos statistiques restent chez vous, sans traceur extérieur.</dd>
            </dl>
        </div>
        <figure class="window calm-shot"><img src="var/templates/p3-vitrine/assets/valider.webp" width="1280" height="720" loading="lazy" alt="Le récapitulatif des tâches en attente demande le mot de passe avant d’appliquer les changements" /></figure>
    </div>
</section>

<section class="parts" aria-labelledby="t-parts">
    <div class="wrap parts-grid">
        <h2 id="t-parts">Ce dont vous avez besoin, et rien de plus</h2>
        <div>
            <h3>Toujours là</h3>
            <ul class="part-list">
                <li><strong>Articles</strong> en catégories et en séries</li>
                <li><strong>Actualités</strong> avec leur flux RSS</li>
                <li><strong>Pages</strong> pour l’équipe, les horaires, les tarifs</li>
                <li><strong>Questions fréquentes</strong> qui s’ouvrent d’un clic</li>
                <li><strong>Accueil</strong> à composer par zones</li>
                <li><strong>Menu et pied de page</strong></li>
                <li><strong>Images et fichiers</strong></li>
                <li><strong>Recherche</strong> dans tout le site</li>
                <li><strong>Protection des contenus</strong></li>
            </ul>
        </div>
        <div>
            <h3>À ajouter d’un clic</h3>
            <ul class="part-list">
                <li><strong>Contact</strong> et réponses depuis le site</li>
                <li><strong>Agenda</strong> avec dates, lieux, réservation et séances répétées</li>
                <li><strong>Galerie</strong> d’albums d’images avec légendes</li>
                <li><strong>Newsletter</strong> avec inscription confirmée par e-mail</li>
                <li><strong>Actualités d’autres sites</strong> affichées chez vous</li>
                <li><strong>Statistiques</strong> de visite</li>
                <li><strong>Partage</strong> vers les réseaux</li>
                <li><strong>Téléchargements</strong></li>
                <li><strong>Affiliation</strong> pour recommander des produits</li>
            </ul>
            <p class="parts-more"><a href="ajouter-des-fonctions.html">Ajouter ou retirer une fonction</a></p>
        </div>
    </div>
</section>

<section class="orgs" aria-labelledby="t-orgs">
    <div class="wrap">
        <h2 id="t-orgs">Un club, un restaurant, un blog&nbsp;: à chacun son P3</h2>
        <p class="lead">Même logiciel, même simplicité. Seules changent les fonctions que l’on allume.</p>
        <div class="org-list">
            <div class="org">
                <h3>Un club sportif</h3>
                <p>Les matchs de la saison avec leur date et leur lieu, la mention «&nbsp;reporté&nbsp;» quand il pleut, et les nouvelles de la fédération.</p>
                <ul>
                    <li class="is-on"><span>Contact</span><em>activé</em></li>
                    <li class="is-on"><span>Agenda</span><em>activé</em></li>
                    <li class="is-on"><span>Galerie</span><em>activé</em></li>
                    <li><span>Newsletter</span><em>éteint</em></li>
                    <li class="is-on"><span>Actualités d’autres sites</span><em>activé</em></li>
                    <li><span>Téléchargements</span><em>éteint</em></li>
                    <li class="is-on"><span>Partage</span><em>activé</em></li>
                    <li><span>Statistiques</span><em>éteint</em></li>
                    <li><span>Affiliation</span><em>éteint</em></li>
                </ul>
            </div>
            <div class="org">
                <h3>Une association</h3>
                <p>Les prochains rendez-vous, une lettre aux personnes inscrites, et les statuts ou le bulletin d’inscription à télécharger.</p>
                <ul>
                    <li class="is-on"><span>Contact</span><em>activé</em></li>
                    <li class="is-on"><span>Agenda</span><em>activé</em></li>
                    <li><span>Galerie</span><em>éteint</em></li>
                    <li class="is-on"><span>Newsletter</span><em>activé</em></li>
                    <li><span>Actualités d’autres sites</span><em>éteint</em></li>
                    <li class="is-on"><span>Téléchargements</span><em>activé</em></li>
                    <li><span>Partage</span><em>éteint</em></li>
                    <li class="is-on"><span>Statistiques</span><em>activé</em></li>
                    <li><span>Affiliation</span><em>éteint</em></li>
                </ul>
            </div>
            <div class="org">
                <h3>Un cabinet médical</h3>
                <p>L’équipe, les horaires, l’accès, les questions fréquentes, et une actualité pour annoncer les congés. Pas besoin de plus.</p>
                <ul>
                    <li class="is-on"><span>Contact</span><em>activé</em></li>
                    <li><span>Agenda</span><em>éteint</em></li>
                    <li><span>Galerie</span><em>éteint</em></li>
                    <li><span>Newsletter</span><em>éteint</em></li>
                    <li><span>Actualités d’autres sites</span><em>éteint</em></li>
                    <li><span>Téléchargements</span><em>éteint</em></li>
                    <li><span>Partage</span><em>éteint</em></li>
                    <li><span>Statistiques</span><em>éteint</em></li>
                    <li><span>Affiliation</span><em>éteint</em></li>
                </ul>
            </div>
            <div class="org">
                <h3>Un restaurant</h3>
                <p>La carte et les horaires sur leurs pages, les plats en images, et les soirées à thème avec leur lien de réservation.</p>
                <ul>
                    <li class="is-on"><span>Contact</span><em>activé</em></li>
                    <li class="is-on"><span>Agenda</span><em>activé</em></li>
                    <li class="is-on"><span>Galerie</span><em>activé</em></li>
                    <li><span>Newsletter</span><em>éteint</em></li>
                    <li><span>Actualités d’autres sites</span><em>éteint</em></li>
                    <li><span>Téléchargements</span><em>éteint</em></li>
                    <li><span>Partage</span><em>éteint</em></li>
                    <li class="is-on"><span>Statistiques</span><em>activé</em></li>
                    <li><span>Affiliation</span><em>éteint</em></li>
                </ul>
            </div>
            <div class="org">
                <h3>Un artiste peintre</h3>
                <p>Les toiles en albums, avec le titre et la technique sous chaque image, et les dates des prochaines expositions.</p>
                <ul>
                    <li class="is-on"><span>Contact</span><em>activé</em></li>
                    <li class="is-on"><span>Agenda</span><em>activé</em></li>
                    <li class="is-on"><span>Galerie</span><em>activé</em></li>
                    <li class="is-on"><span>Newsletter</span><em>activé</em></li>
                    <li><span>Actualités d’autres sites</span><em>éteint</em></li>
                    <li><span>Téléchargements</span><em>éteint</em></li>
                    <li class="is-on"><span>Partage</span><em>activé</em></li>
                    <li><span>Statistiques</span><em>éteint</em></li>
                    <li><span>Affiliation</span><em>éteint</em></li>
                </ul>
            </div>
            <div class="org">
                <h3>Un blogueur</h3>
                <p>Des articles classés en catégories et en séries, publiés à la date choisie, et une lettre pour prévenir les lecteurs.</p>
                <ul>
                    <li class="is-on"><span>Contact</span><em>activé</em></li>
                    <li><span>Agenda</span><em>éteint</em></li>
                    <li><span>Galerie</span><em>éteint</em></li>
                    <li class="is-on"><span>Newsletter</span><em>activé</em></li>
                    <li><span>Actualités d’autres sites</span><em>éteint</em></li>
                    <li><span>Téléchargements</span><em>éteint</em></li>
                    <li class="is-on"><span>Partage</span><em>activé</em></li>
                    <li class="is-on"><span>Statistiques</span><em>activé</em></li>
                    <li class="is-on"><span>Affiliation</span><em>activé</em></li>
                </ul>
            </div>
        </div>
        <p class="org-more">C’est vous qui décidez&nbsp;? <a href="pour-les-responsables.html">Coût, autonomie, données : ce qu’il faut savoir avant de choisir</a></p>
    </div>
</section>

<section class="manual" aria-labelledby="t-manual">
    <div class="wrap">
        <h2 id="t-manual">Un mode d’emploi qui montre du doigt</h2>
        <p class="lead">De vraies copies d’écran, des flèches, des phrases courtes. Choisissez votre rôle.</p>
        <div class="manual-cards">
            <a class="manual-card card-write" href="articles-categorie-rediger.html">
                <strong>J’écris</strong>
                <span>Se connecter, écrire, illustrer, publier, corriger.</span>
                <img src="var/templates/p3-vitrine/assets/guide-rediger.webp" width="900" height="560" loading="lazy" alt="" />
            </a>
            <a class="manual-card card-manage" href="articles-categorie-administrer.html">
                <strong>Je gère le site</strong>
                <span>Installer, régler, inviter, habiller, entretenir.</span>
                <img src="var/templates/p3-vitrine/assets/guide-administrer.webp" width="900" height="560" loading="lazy" alt="" />
            </a>
        </div>
        <p class="manual-dev">Vous développez ? <a href="articles-categorie-guide-du-developpeur.html">Structure de P3 et écriture d’un module</a></p>
    </div>
</section>

<section class="news" aria-labelledby="t-news">
    <div class="wrap">
        <div class="news-head"><h2 id="t-news">Quoi de neuf&nbsp;?</h2><a class="link-strong" href="nouveautes.html">Toutes les nouveautés</a></div>
        <ul class="news-list">
            {% for p3news in p3news %}
            <li class="news-{{ p3news.kind }}"><p class="news-meta"><span>{{ p3news.label }}</span><time datetime="{{ p3news.iso }}">{{ p3news.date }}</time></p><h3><a href="{{ p3news.url }}" rel="noopener">{{ p3news.title }}</a></h3>{% if p3news.text %}<p>{{ p3news.text }}</p>{% endif %}</li>
            {% endfor %}
        </ul>
    </div>
</section>
