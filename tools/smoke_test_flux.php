<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit(1); }
// Module Actualités d'autres sites : adresses refusées, lecture RSS et Atom, parcours et relecture, sur une copie jetable.
// Aucun accès au réseau : la copie lit des réponses rangées dans un dossier.
$source=dirname(__DIR__);
require $source.'/bootstrap/autoload.php';require $source.'/includes/class/settings.class.php';
require $source . "/includes/class/security.class.php";
$fixture=sys_get_temp_dir().'/p3-flux-'.bin2hex(random_bytes(6));
mkdir($fixture,0770,true);
$skip=['.git','database','sessions','tmp','dist','var/private','var/sys','var/uploads','var/cache'];
$copy=static function(string $from,string $to,string $relative='')use(&$copy,$skip):void {
    foreach (scandir($from)?:[] as $name) {
        if ($name==='.' || $name==='..') { continue; }
        $rel=ltrim($relative.'/'.$name,'/');
        if (in_array($rel,$skip,true) || is_link($from.'/'.$name)) { continue; }
        if (is_dir($from.'/'.$name)) { @mkdir($to.'/'.$name,0770,true); $copy($from.'/'.$name,$to.'/'.$name,$rel); }
        else { copy($from.'/'.$name,$to.'/'.$name); }
    }
};
$server=null; $db=null; $status=0;
try {
    $copy($source,$fixture);
    // Dans la copie seulement : noms de domaine et réponses viennent de $fixture/net.
    $client=$fixture.'/var/modules/flux/src/FluxClient.php';
    $code=(string)file_get_contents($client);
    $patched=str_replace(['$resolver ?? self::resolve(...)','$transport ?? self::curl(...)'],
        ['static fn (string $host): array => ["93.184.216.34"]',
         'static function (string $url): array { $f = dirname(__DIR__, 4) . "/net/" . hash("sha256", $url); return is_file($f) ? json_decode((string) file_get_contents($f), true) : ["status" => 404, "headers" => [], "body" => ""]; }'],$code,$replaced);
    if ($replaced!==2) { throw new RuntimeException('FluxClient a changé : adapter le test'); }
    file_put_contents($client,$patched); mkdir($fixture.'/net');
    $net=static function(string $url,string $body,int $status=200,array $headers=[]) use($fixture): void { file_put_contents($fixture.'/net/'.hash('sha256',$url),json_encode(['status'=>$status,'headers'=>$headers,'body'=>$body])); };
    $db=new Portix\Infrastructure\Database($fixture.'/database/flux-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos=new Portix\Repository\RepositoryRegistry($db);
    $installer=new Portix\Module\ModuleInstaller($db,$repos->modules());
    foreach (glob($fixture.'/var/modules/*/desc.xml')?:[] as $file) {
        $manifest=Portix\Module\ModuleManifest::fromXml($file,basename(dirname($file)));
        if ($manifest['schema_format']==='desc-csv' && !is_dir(dirname($file).'/database')) { mkdir(dirname($file).'/database',0770,true); }
        $installer->installDirectory(dirname($file));
    }
    foreach (['admin','editor','publisher'] as $actor) { $repos->users()->create($actor,password_hash('test-home-password',PASSWORD_DEFAULT),$actor.'@example.test','Test',$actor,$actor==='admin',true); }
    $repos->users()->saveArticlePermissions('publisher', ['publish' => true, 'edit_published' => true]);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(),'admin',gmdate('Y-m-d H:i:s'));
    $config=Portix\Configuration\SiteConfiguration::load($fixture);
    $config->update(['database_file'=>'flux-test.sqlite','defaultpage'=>'home','template'=>'six-cordes-ux-clair','title'=>'Flux test','debug'=>true]);
    foreach (['Image','HomeRepository'] as $class) { require_once $source.'/var/modules/home/src/'.$class.'.php'; }
    $home=new PortixModule\Home\HomeRepository($db->connection());
    PortixSettings::write('insights',['mode'=>'minimal'],$fixture);
    file_put_contents($fixture.'/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
    if (!$socket) { throw new RuntimeException($error); }
    $address=stream_socket_get_name($socket,false);fclose($socket);
    $base='http://'.$address;
    $server=proc_open([PHP_BINARY,'-S',$address,'-t',$fixture,$fixture.'/router.php'],[['pipe','r'],['file',$fixture.'/server.log','a'],['file',$fixture.'/server.log','a']],$pipes,$fixture);
    if (!is_resource($server)) { throw new RuntimeException('Test server unavailable'); }
    fclose($pipes[0]);
    $request=static function(string $path,string $method='GET',string $body='',array $headers=[])use($base):array {
        $context=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
        // The disposable PHP test server can transiently refuse a connection
        // under CI load. Retry safe reads only when there was no HTTP response.
        // Never retry POST, which could repeat a state-changing operation.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $text = @file_get_contents($base . $path, false, $context);
            $responseHeaders = $http_response_header ?? [];
            preg_match('~HTTP/\S+ (\d+)~', $responseHeaders[0] ?? '', $match);
            $code = (int) ($match[1] ?? 0);
            if ($code !== 0 || !in_array($method, ['GET', 'HEAD'], true) || $attempt === 2) {
                return [$code, $text === false ? '' : $text, $responseHeaders];
            }
            usleep(150000 * ($attempt + 1));
        }
        throw new RuntimeException('Réponse HTTP absente après trois tentatives.');
    };
    for ($attempt=0;$attempt<40;$attempt++) { $response=$request('/');if ($response[0]!==0) { break; }usleep(100000); }
    $check=static function(bool $value,string $message):void { if (!$value) { throw new RuntimeException($message); } };
    // Exercise the actual ZIP upload screen, not a file-copy substitute.
    $login=$request('/login.html');
    preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$login[2]),$cookie);
    preg_match('/name="csrf_token" value="([^"]+)"/',$login[1],$token);
    $auth=['Content-Type: application/x-www-form-urlencoded','Cookie: '.($cookie[1]??'')];
    $logged=$request('/login.html','POST',http_build_query(['pseudo'=>'admin','pass'=>'test-home-password','csrf_token'=>$token[1]??'']),$auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$logged[2]),$cookie)) { $auth[1]='Cookie: '.$cookie[1]; }
    require __DIR__.'/fixtures/confirm_password.php';
    $passwordedRequest=p3PasswordedRequest($request,'test-home-password');
    require_once $source.'/var/modules/flux/src/autoload.php';
    $pdo=$db->connection();

    // Adresses : seules les adresses publiques en HTTPS passent, à chaque redirection.
    $refusedKey=static function(callable $work): string { try { $work(); return ''; } catch (PortixModule\Flux\FluxException $error) { return $error->getMessage(); } };
    foreach (['127.0.0.1','https://169.254.169.254/latest','https://[::1]/','https://exemple.org:8080/','https://a:b@exemple.org/','file:///etc/passwd','gopher://exemple.org','localhost','https://2130706433/',"https://exemple.org/\r\nX: y",'javascript:alert(1)',''] as $address) {
        $check($refusedKey(static fn() => PortixModule\Flux\FluxClient::normalize($address))==='flux_error_address', 'Adresse acceptée : '.$address);
    }
    $check(PortixModule\Flux\FluxClient::normalize('http://www.Exemple.org/a?b=1')==='https://www.exemple.org/a?b=1' && PortixModule\Flux\FluxClient::normalize('exemple.org')==='https://exemple.org/', 'Adresse complétée');
    foreach (['127.0.0.1','10.0.0.1','172.16.5.5','192.168.0.1','169.254.169.254','100.64.0.1','0.0.0.0','192.0.2.1','224.0.0.1','255.255.255.255','::1','::ffff:10.0.0.1','fe80::1','fd12::1','64:ff9b::a00:1','2002:a00:1::1','x'] as $ip) {
        $check(!PortixModule\Flux\FluxClient::isPublicAddress($ip), 'IP interne acceptée : '.$ip);
    }
    $check(PortixModule\Flux\FluxClient::isPublicAddress('93.184.216.34') && PortixModule\Flux\FluxClient::isPublicAddress('2606:4700::1'), 'IP publique refusée');
    $calls=[];
    $dns=static fn(string $host): array => $host==='interne.exemple.org' ? ['93.184.216.34','10.0.0.5'] : ['93.184.216.34'];
    $client=new PortixModule\Flux\FluxClient($dns,static function(string $url,string $host,array $ips) use(&$calls): array { $calls[]=[$host,$ips]; return ['status'=>302,'headers'=>['location'=>'https://interne.exemple.org/'],'body'=>'']; });
    $check($refusedKey(static fn() => $client->get('exemple.org'))==='flux_error_address' && $calls===[['exemple.org',['93.184.216.34']]], 'Redirection vers le réseau interne');
    $loop=new PortixModule\Flux\FluxClient($dns,static fn(): array => ['status'=>301,'headers'=>['location'=>'/encore'],'body'=>'']);
    $check($refusedKey(static fn() => $loop->get('exemple.org'))==='flux_error_unreachable', 'Redirections sans fin');

    // Lecture.
    $parse=PortixModule\Flux\FluxParser::parse(...);
    $rss='<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>Fédération d&#8217;essai</title><atom:link rel="self" href="https://exemple.org/feed/"/><link>https://exemple.org/</link>'
        .'<item><title>Ancienne</title><link>https://exemple.org/1</link><pubDate>Mon, 05 Oct 2026 15:15:19 +0200</pubDate><description>Vieux</description></item>'
        .'<item><media:title>Piège</media:title><title>L&amp;#8217;<![CDATA[été <b>&amp;</b>]]></title><link>https://exemple.org/?a=1&amp;amp;b=2</link><pubDate>Mon, 07 Dec 2026 15:03:29 +0100</pubDate><description><![CDATA[<p>Un <a href="javascript:alert(1)">lien</a>, <img src=x onerror=alert(1)>du texte.</p><script>alert(1)</script><p>L’article Un truc est apparu en premier sur Fédération.</p>]]></description></item>'
        .'<item><title>Piégé</title><link>javascript:alert(1)</link></item></channel></rss>';
    $feed=$parse($rss,'https://exemple.org/feed/');
    $check($feed!==null && $feed['title']==='Fédération d’essai' && $feed['site_url']==='https://exemple.org/' && count($feed['items'])===2, 'RSS : titre, lien et nombre');
    $first=$feed['items'][0];
    $check($first['title']==='L’été &' && $first['url']==='https://exemple.org/?a=1&b=2' && $first['summary']==='Un lien, du texte.' && $first['date']==='2026-12-07 14:03:29', 'RSS : textes nettoyés '.json_encode($first,JSON_UNESCAPED_UNICODE));
    $atom='<feed xmlns="http://www.w3.org/2005/Atom"><title>Blog</title><entry><title type="html">&lt;i&gt;Un&lt;/i&gt; titre</title><id>x</id><link rel="edit" href="/non"/><link href="/oui"/><updated>2026-12-01T10:00:00Z</updated><summary type="xhtml"><div xmlns="http://www.w3.org/1999/xhtml">Bon<br/>jour</div></summary></entry></feed>';
    $feed=$parse($atom,'https://exemple.org/blog/atom.xml');
    $check($feed['items'][0]['url']==='https://exemple.org/oui' && $feed['items'][0]['title']==='Un titre', 'Atom');
    $check($parse(mb_convert_encoding('<rss><channel><item><title>Été</title><link>https://exemple.org/</link></item></channel></rss>','Windows-1252','UTF-8'),'https://exemple.org/')['items'][0]['title']==='Été', 'Flux non annoncé en Windows-1252');
    $check($parse('<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><item><title>&x;</title><link>https://exemple.org/</link></item></channel></rss>','https://exemple.org/')===null, 'Entités XML refusées');
    $check($parse('<html><body>non</body></html>','https://exemple.org/')===null && $parse('','https://exemple.org/')===null, 'Page web prise pour un flux');

    // Administration : du nom du site à la page publique.
    $post=static fn(string $path,array $data,?array $headers=null) => $request($path,'POST',http_build_query($data),$headers ?? $auth);
    $screen=$request('/Admin-flux.html','GET','',$auth);
    $check($screen[0]===200 && preg_match('/name="csrf_token" value="([^"]+)"/',$screen[1],$m)===1 && str_contains($screen[1],'Afficher les actualités d’autres sites') && preg_match('/>[^<]*flux_[a-z]/',$screen[1])!==1, 'Écran d’administration');
    // 1.0.1 : la fonction est dans Administration, pas dans Rédaction (remarque de Marc du 25 décembre 2026).
    $check(str_contains($request('/Admin-management.html','GET','',$auth)[1],'Admin-flux.html') && !str_contains($request('/Admin-writing.html','GET','',$auth)[1],'Admin-flux.html'), 'Fonction rangée dans Administration');
    $token=$m[1];
    $act=static fn(string $action,array $data=[],?array $headers=null) => $post('/Admin-flux.html',['csrf_token'=>$token,'flux_action'=>$action]+$data,$headers);
    $check($request('/flux.html')[0]===404, 'Pas de page sans site suivi');
    $net('https://federation.exemple.org/','<html><head><link rel="alternate" type="application/rss+xml" title="Commentaires" href="/comments/feed/"><link rel="alternate" type="application/rss+xml" href="/feed/"></head><body></body></html>');
    $net('https://federation.exemple.org/feed/',$rss,200,['etag'=>'"un"']);
    $net('https://joomla.exemple.org/','<html><body>Accueil</body></html>');
    $net('https://joomla.exemple.org/?format=feed&type=rss',str_replace('exemple.org/','joomla.exemple.org/',$rss));
    $net('https://sans.exemple.org/','<html><body>Rien</body></html>');
    $found=$act('look',['address'=>'federation.exemple.org']);
    $check($found[0]===200 && str_contains($found[1],'L’été &amp;amp;')===false && str_contains($found[1],'L’été &amp;') && str_contains($found[1],'value="Fédération d’essai"') && str_contains($found[1],'/comments/feed/'), 'Aperçu');
    $check(str_contains($act('look',['address'=>'sans.exemple.org'])[1],'Facebook'), 'Site sans flux expliqué');
    $check(str_contains($act('look',['address'=>'http://127.0.0.1/"><b>'])[1],'127.0.0.1/&quot;&gt;&lt;b&gt;'), 'Adresse refusée réaffichée, échappée');
    $check($act('add',['address'=>'https://federation.exemple.org/feed/','name'=>'Ma <b>fédération</b>'])[0]===303, 'Ajout');
    $repo=new PortixModule\Flux\FluxRepository($pdo);
    $sources=$repo->sources();
    $check(count($sources)===1 && $sources[0]['name']==='Ma fédération' && (int)$sources[0]['items']===2 && $sources[0]['etag']==='"un"', 'Site enregistré');
    $check(str_contains($act('add',['address'=>'federation.exemple.org','name'=>'Bis'])[1],'déjà dans votre liste'), 'Doublon refusé');
    $check($request('/Admin-flux.html','GET','',$auth)[1]!=='' && str_contains($request('/Admin-flux.html','GET','',$auth)[1],'2 actualités'), 'Liste');

    // Page publique et accueil.
    $public=$request('/flux.html');
    $check($public[0]===200 && str_contains($public[1],'Actualités : Ma fédération') && str_contains($public[1],'href="https://exemple.org/?a=1&amp;b=2" target="_blank" rel="noopener"') && str_contains($public[1],'7 décembre 2026'), 'Page publique');
    $check(!str_contains($public[1],'onerror') && !str_contains($public[1],'javascript:') && preg_match('/<meta name="robots" content="noindex/',$public[1])===1, 'Page publique : rien d’actif, pas d’indexation');
    $check($request('/flux-autre.html')[0]===404, 'Adresse inconnue');
    $repos->modules()->setEnabled('home',true);
    $pdo->exec('DELETE FROM home_sections');
    $pdo->exec("INSERT INTO home_sections (kind,title,category_id,layout,image_path,image_alt,body,item_count,descendants,weighted,position,enabled) VALUES ('module:flux','',0,'cards','','','',3,0,0,0,1)");
    $homePage=$request('/');
    $check($homePage[0]===200 && str_contains($homePage[1],'Ma fédération · 7 décembre 2026') && str_contains($homePage[1],'flux.html'), 'Zone d’accueil : '.$homePage[0].substr(strip_tags(strstr($homePage[1],'<main')?:''),0,600));
    $check(str_contains($request('/Admin-home-new.html','GET','',$auth)[1],'value="module:flux"'), 'Type de zone proposé');

    // Relecture au fil des visites.
    $wait=static function(callable $done) use($pdo): bool { for ($i=0;$i<40;$i++) { if ($done()) { return true; } usleep(50000); } return false; };
    $source_=static fn(): array => $repo->sources()[0];
    $net('https://federation.exemple.org/feed/',str_replace('Ancienne','Toute nouvelle',$rss));
    $request('/flux.html');
    $check($source_()['failures']==0 && !str_contains($request('/flux.html')[1],'Toute nouvelle'), 'Pas de relecture avant une heure');
    $pdo->exec('UPDATE flux_sources SET next_check=0');
    $request('/');
    $check($wait(static fn() => (int)$source_()['next_check']>time()+3000) && str_contains($request('/flux.html')[1],'Toute nouvelle'), 'Relecture après une visite');
    $net('https://federation.exemple.org/feed/','',503);
    $pdo->exec('UPDATE flux_sources SET next_check=0');
    $request('/flux.html');
    $check($wait(static fn() => (int)$source_()['failures']===1) && str_contains($request('/flux.html')[1],'Toute nouvelle'), 'Panne : actualités gardées');
    $check(str_contains($request('/Admin-flux.html','GET','',$auth)[1],'La dernière lecture a échoué'), 'Panne annoncée');
    $repo->failed((int)$source_()['id'],'flux_error_none');
    $check((int)$source_()['next_check']>time()+7000, 'Essais espacés');
    $net('https://federation.exemple.org/feed/','',304);
    $pdo->exec("UPDATE flux_sources SET etag='\"un\"'");
    $check($act('refresh',['id'=>$source_()['id']])[0]===303 && (int)$source_()['failures']===0 && (int)$source_()['items']===2, 'Réponse « inchangé »');
    $check($repo->claimDue(time()+99999,900)!==null && $repo->claimDue(time(),900)===null, 'Un seul lecteur à la fois');

    // Deuxième site, nom, retrait et « Annuler ».
    $check($act('add',['address'=>'joomla.exemple.org','name'=>'Joomla'])[0]===303, 'Flux Joomla trouvé sans annonce');
    $check(str_contains($request('/flux.html')[1],'Actualités d’autres sites'), 'Titre avec plusieurs sites');
    $id=(int)$repo->sources()[0]['id'];
    $act('rename',['id'=>$id,'name'=>'Autre nom']);
    $check($repo->find($id)['name']==='Autre nom', 'Nom changé');
    $check($act('remove',['id'=>$id])[0]===303 && $repo->find($id)===null && (int)$pdo->query('SELECT COUNT(*) FROM flux_items WHERE source_id='.$id)->fetchColumn()===0, 'Retiré');
    $check(str_contains($request('/Admin-flux.html','GET','',$auth)[1],'name="flux_action" value="add"'), '« Annuler » proposé');

    // Droits.
    $editorLogin=$request('/login.html');
    preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$editorLogin[2]),$c);
    preg_match('/name="csrf_token" value="([^"]+)"/',$editorLogin[1],$t);
    $editor=['Content-Type: application/x-www-form-urlencoded','Cookie: '.$c[1]];
    $in=$request('/login.html','POST',http_build_query(['pseudo'=>'editor','pass'=>'test-home-password','csrf_token'=>$t[1]]),$editor);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$in[2]),$c)) { $editor[1]='Cookie: '.$c[1]; }
    $editorHome=$request('/Admin.html','GET','',$editor);
    $check($editorHome[0]===200 && !str_contains($editorHome[1],'Admin-flux.html'), 'Fonction absente du menu du rédacteur');
    preg_match('/name="csrf_token" value="([^"]+)"/',$editorHome[1],$t);
    foreach ([$editor,[]] as $who) {
        $check(!str_contains($request('/Admin-flux.html','GET','',$who)[1],'flux-form'), 'Écran refusé');
        $post('/Admin-flux.html',['csrf_token'=>$t[1]??'','flux_action'=>'add','address'=>'joomla.exemple.org','name'=>'Intrus'],$who ?: ['Content-Type: application/x-www-form-urlencoded']);
    }
    $post('/Admin-flux.html',['csrf_token'=>'faux','flux_action'=>'add','address'=>'joomla.exemple.org','name'=>'Intrus']);
    $check(count($repo->sources())===1, 'Envoi direct du rédacteur, du visiteur ou sans jeton : sans effet');

    $repos->modules()->setEnabled('flux',false);
    $check($request('/flux.html')[0]===404 && !str_contains($request('/')[1],'home-kind-module'), 'Fonction désactivée');
    $log=(string)file_get_contents($fixture.'/server.log');
    $check(!preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/',$log), 'Erreurs PHP : '.substr($log,-1500));
    echo "Module Actualités d'autres sites : OK\n";

} catch (Throwable $error) {
    fwrite(STDERR,$error->getMessage()."\n");
    if (is_resource($server)) {
        $serverState = proc_get_status($server);
        fwrite(STDERR, 'Fixture PHP server running: '
            . (($serverState['running'] ?? false) ? 'yes' : 'no')
            . ', exit code: ' . ($serverState['exitcode'] ?? 'unknown') . "\n");
    }
    if (is_file($fixture.'/server.log')) { fwrite(STDERR,substr((string)file_get_contents($fixture.'/server.log'),-2400)); }
    $status=1;
} finally {
    if (is_resource($server)) { proc_terminate($server);proc_close($server); }
    $repo=null;$pdo=null;$db?->close();
    if (is_dir($fixture)) { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach ($it as $file) { $file->isDir()?@rmdir($file->getPathname()):@unlink($file->getPathname()); }@rmdir($fixture); }
}

exit($status);
