<?php
// P3 1.7.4 : réponses repliables d'une page (affichage et migration 29).
declare(strict_types=1);

require __DIR__ . '/../includes/class/html_sanitizer.class.php';
require __DIR__ . '/../src/Support/Slugger.php';
require __DIR__ . '/../var/modules/articles/src/ReadingView.php';

use PortixModule\Articles\ReadingView;

function foldCheck(bool $condition, string $label): void
{
    if (!$condition) { fwrite(STDERR, 'ÉCHEC : ' . $label . PHP_EOL); exit(1); }
}

$html = '<p>Introduction.</p><h2>Comment venir ?</h2><p>En bus.</p><h3>Le soir</h3><p>Ligne 4.</p>'
    . '<h2>Peut-on essayer ?</h2><p>Oui.</p><table><tr><td>1</td></tr></table>';

$plain = ReadingView::document($html, 'Tableau', false, 'Sommaire', 'faq.html');
foldCheck(!str_contains($plain['body'], '<details'), 'sans le réglage, rien ne se replie');

$folded = ReadingView::document($html, 'Tableau', false, 'Sommaire', 'faq.html', true);
$body = $folded['body'];
foldCheck(substr_count($body, '<details class="p3-fold">') === 2, 'une réponse par titre du plus haut niveau');
foldCheck(strpos($body, 'Introduction.') < strpos($body, '<details'), 'le texte avant le premier titre reste visible');
foldCheck(preg_match('#<summary><h2 id="p3-heading-comment-venir[^"]*">Comment venir \?</h2></summary>#', $body) === 1, 'titre gardé, avec un identifiant');
foldCheck(preg_match('#<div class="p3-fold-answer"><p>En bus.</p><h3[^>]*>Le soir</h3><p>Ligne 4.</p></div></details>#', $body) === 1, 'le sous-titre reste dans la réponse');
foldCheck(str_contains($body, 'article-table-scroll') && substr_count($body, '</details>') === 2, 'tableau conservé dans la réponse');
foldCheck($folded['toc'] === '', 'pas de sommaire sans le demander');

$none = ReadingView::document('<p>Sans titre.</p>', 'Tableau', false, 'Sommaire', 'faq.html', true);
foldCheck($none['body'] === '<p>Sans titre.</p>', 'sans titre, rien ne change');

$third = ReadingView::document('<h3>Un</h3><p>a</p><h3>Deux</h3><p>b</p>', 'Tableau', true, 'Sommaire', 'faq.html', true);
foldCheck(substr_count($third['body'], '<details') === 2 && str_contains($third['toc'], 'faq.html#p3-heading-un'), 'niveau 3 et sommaire');
foldCheck(!str_contains(\PortixHtmlSanitizer::clean('<details><summary>x</summary><p>y</p></details>'), '<details'), 'le contenu enregistré n’accepte toujours pas <details>');

// Migration : une base sans la colonne la reçoit, et le réglage s'écrit.
require __DIR__ . '/../src/Infrastructure/Database.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE articles (id INTEGER PRIMARY KEY, title TEXT)');
require __DIR__ . '/../src/Infrastructure/Migrator.php';
$migration = new ReflectionMethod(Portix\Infrastructure\Migrator::class, 'addArticleFolded');
$migrator = (new ReflectionClass(Portix\Infrastructure\Migrator::class))->newInstanceWithoutConstructor();
$migration->setAccessible(true);
$migration->invoke($migrator, $pdo);
$migration->invoke($migrator, $pdo);
$pdo->exec("INSERT INTO articles (id, title, folded) VALUES (1, 'FAQ', 1)");
foldCheck((int) $pdo->query('SELECT folded FROM articles WHERE id = 1')->fetchColumn() === 1, 'colonne ajoutée une seule fois et écrite');

echo 'Réponses repliables des pages : OK' . PHP_EOL;
