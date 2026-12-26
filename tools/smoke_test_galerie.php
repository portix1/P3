<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit(1); }
// Module Galerie : envoi, albums, droits, pages publiques et effacement, sur une copie jetable.
$source=dirname(__DIR__);
require $source.'/bootstrap/autoload.php';require $source.'/includes/class/settings.class.php';
require $source . "/includes/class/security.class.php";
$fixture=sys_get_temp_dir().'/p3-galerie-'.bin2hex(random_bytes(6));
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
    $db=new Portix\Infrastructure\Database($fixture.'/database/galerie-test.sqlite');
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
    $config->update(['database_file'=>'galerie-test.sqlite','defaultpage'=>'home','template'=>'six-cordes-ux-clair','title'=>'Galerie test','debug'=>true]);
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
    $signIn=static function(string $pseudo) use($request):array {
    $login=$request('/login.html');
    preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$login[2]),$cookie);
    preg_match('/name="csrf_token" value="([^"]+)"/',$login[1],$token);
    $auth=['Content-Type: application/x-www-form-urlencoded','Cookie: '.($cookie[1]??'')];
    $logged=$request('/login.html','POST',http_build_query(['pseudo'=>$pseudo,'pass'=>'test-home-password','csrf_token'=>$token[1]??'']),$auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$logged[2]),$cookie)) { $auth[1]='Cookie: '.$cookie[1]; }
        return $auth;
    };

    $pdo=$db->connection();
    require_once $source.'/var/modules/galerie/src/GalerieBoot.php';
    $repo=new PortixModule\Galerie\GalerieRepository($pdo);
    $auth=$signIn('admin');
    $csrf=static function(string $path,array $who) use($request,$check): string {
        $page=$request($path,'GET','',$who);
        $check($page[0]===200 && preg_match('/name="csrf_token" value="([^"]+)"/',$page[1],$m)===1, 'Page illisible : '.$path.' '.$page[0].' '.substr(strip_tags($page[1]),0,400));
        return $m[1];
    };
    $post=static fn(string $path,array $data,array $who) => $request($path,'POST',http_build_query($data),$who);
    $upload=static function(string $token,array $who,string $name,string $bytes) use($request): array {
        $mark='----p3'.bin2hex(random_bytes(8));
        $body="--$mark\r\nContent-Disposition: form-data; name=\"csrf_token\"\r\n\r\n$token\r\n--$mark\r\nContent-Disposition: form-data; name=\"image\"; filename=\"$name\"\r\nContent-Type: application/octet-stream\r\n\r\n$bytes\r\n--$mark--\r\n";
        $response=$request('/Admin-galerie-upload.html','POST',$body,['Content-Type: multipart/form-data; boundary='.$mark,$who[1]]);
        return [$response[0],json_decode($response[1],true),$response[1]];
    };
    $picture=static function(int $w,int $h,string $type='jpeg'): string {
        $image=imagecreatetruecolor($w,$h);imagefill($image,0,0,imagecolorallocate($image,random_int(0,255),80,120));
        ob_start();('image'.$type)($image);return (string)ob_get_clean();
    };

    $list=$request('/Admin-galerie.html','GET','',$auth);
    $check($list[0]===200 && str_contains($list[1],'Créer un album') && str_contains($list[1],'admin-area-writing') && str_contains($list[1],'Photothèque'), 'Liste des albums '.$list[0].' '.substr(strip_tags($list[1]),0,500));
    $check(preg_match('/>[^<]*galerie_[a-z]/',$list[1])!==1,'Clé non traduite dans la liste');
    $token=$csrf('/Admin-galerie-new.html',$auth);

    // Envoi.
    [$code,$big,$raw]=$upload($token,$auth,'grande.jpg',$picture(3200,1600));
    $check($code===200 && $big['ok'], 'Envoi JPEG : '.$code.' '.substr($raw,0,300));
    [$code,$small]=$upload($token,$auth,'capture.png',$picture(300,200,'png'));
    $check($small['ok'] && $small['image']['width']===300, 'Petite image non agrandie');
    [$code,$bad]=$upload($token,$auth,'x.jpg','pas une image');
    $check($code===422 && !$bad['ok'] && str_contains($bad['error'],'JPEG'), 'Fichier refusé avec message');
    $check(is_file($fixture.'/var/uploads/galerie/.htaccess') && is_file($fixture.'/var/uploads/galerie/.p3-owner'), 'Dossier protégé et marqué');
    $first=$big['image']['id'];$second=$small['image']['id'];
    $check($big['image']['width']===2400 && is_file($fixture.'/'.$big['image']['thumb']), 'Grande taille 2400 et vignette');

    // Album : refus sans perte, puis publication.
    $form=['csrf_token'=>$token,'galerie_action'=>'publish','title'=>'','intro'=>'Deux <b>images</b>','day'=>'2026-12-20','crop'=>'square','size'=>'medium','captions'=>'below','sort'=>'manual','in_gallery'=>'1','people'=>'1','updated_at'=>'',
        'album_json'=>json_encode(['cover_id'=>$second,'items'=>[['image_id'=>$first,'focus_x'=>10,'focus_y'=>20,'own'=>false,'title'=>'Façade "nord"','text'=>'<script>x</script>','alt'=>'','library'=>true],['image_id'=>$second,'own'=>false,'title'=>'','text'=>'','alt'=>'','library'=>true]]])];
    $refused=$post('/Admin-galerie-new.html',$form,$auth);
    $check($refused[0]===200 && str_contains($refused[1],'Donnez un titre') && str_contains($refused[1],'Façade'), 'Titre exigé, saisie gardée');
    $form['title']='Nos travaux';
    $saved=$post('/Admin-galerie-new.html',$form,$auth);
    $check($saved[0]===303, 'Publication : '.$saved[0].' '.substr(strip_tags($saved[1]),0,500));
    $album=$repo->publishedBySlug('nos-travaux');
    $check($album!==null && (int)$album['cover_id']===$second && count($repo->items($album))===2, 'Album enregistré');
    $check($repo->image($first)['title']==='Façade "nord"', 'Légende écrite dans la photothèque');
    $edit=$request('/Admin-galerie-edit-'.$album['id'].'.html','GET','',$auth);
    $check($edit[0]===200 && str_contains($edit[1],'Ajouter au menu'), 'Éditeur');
    $form['updated_at']='2000-01-01';$form['galerie_action']='save';
    $conflict=$post('/Admin-galerie-edit-'.$album['id'].'.html',$form,$auth);
    $check($conflict[0]===200 && str_contains($conflict[1],'entre-temps'), 'Conflit détecté');

    // Pages publiques.
    $gallery=$request('/galerie.html');
    $check($gallery[0]===200 && str_contains($gallery[1],'galerie-nos-travaux.html'), 'galerie.html '.$gallery[0]);
    $page=$request('/galerie-nos-travaux.html');
    $check($page[0]===200 && str_contains($page[1],'data-p3-gallery') && str_contains($page[1],'Façade &quot;nord&quot;') && !str_contains($page[1],'<script>x') && str_contains($page[1],'contact.html?sujet='), 'Album public '.$page[0]);
    $check($request('/galerie-inconnu.html')[0]===404 && $request('/galerie-page-1.html')[0]===404, 'Adresses inconnues en 404');
    $check(str_contains($request('/sitemap.xml')[1],'galerie-nos-travaux.html'), 'Plan du site');
    $search=$request('/search.html?q=travaux');
    $check(str_contains($search[1],'galerie-nos-travaux.html'), 'Recherche');

    // Rattachement à une page.
    $pdo->prepare("INSERT INTO articles (id, title, slug, summary, body, status, position, created_by, published_at, created_at, updated_at, kind) VALUES (900,'Atelier','atelier','','<p>Texte.</p>','published',1,'admin',datetime('now'),datetime('now'),datetime('now'),'page')")->execute();
    $editor=$request('/Admin-articles-pages-edit-900.html','GET','',$auth);
    $check(str_contains($editor[1],'galerie_albums[]'), 'Section Albums du formulaire '.$editor[0]);
    $repo->attach(900,[(int)$album['id']]);
    $attached=$request('/atelier.html');
    $check($attached[0]===200 && str_contains($attached[1],'p3-gallery-attached') && str_contains($attached[1],'viewer.js'), 'Album sous la page');

    // Caché et brouillon.
    $pdo->exec('UPDATE galerie_albums SET hidden = 1');
    $hidden=$request('/galerie-nos-travaux.html');
    $check($hidden[0]===200 && str_contains($hidden[1],'noindex') && !str_contains($request('/sitemap.xml')[1],'galerie-nos-travaux'), 'Album caché des moteurs');
    $pdo->exec("UPDATE galerie_albums SET hidden = 0, status = 'draft'");
    $check($request('/galerie-nos-travaux.html')[0]===404 && !str_contains($request('/atelier.html')[1],'p3-gallery-attached'), 'Brouillon invisible partout');
    $pdo->exec("UPDATE galerie_albums SET status = 'published'");

    // Droits.
    $redactor=$signIn('editor');
    foreach (['/Admin-galerie.html','/Admin-galerie-new.html','/Admin-galerie-phototheque.html','/Admin-galerie-settings.html'] as $path) {
        $denied=$request($path,'GET','',$redactor);
        $check(!str_contains($denied[1],'galerie-admin'), 'Rédacteur avec relecture refusé : '.$path);
    }
    $publisher=$signIn('publisher');
    $own=$request('/Admin-galerie.html','GET','',$publisher);
    $check($own[0]===200 && str_contains($own[1],'galerie-admin') && !str_contains($own[1],'Admin-galerie-edit-'.$album['id'].'.html'), 'Publication directe : écrans ouverts, album d’autrui fermé');
    $check($request('/Admin-galerie-edit-'.$album['id'].'.html','GET','',$publisher)[0]===404, 'Album d’autrui inaccessible');
    $check(!str_contains($request('/Admin-galerie-settings.html','GET','',$publisher)[1],'galerie-admin'), 'Réglages réservés');
    $check(str_contains($request('/Admin-galerie-new.html','GET','',$publisher)[1],'data-galerie-editor'), 'Rédacteur : nouvel album');

    // Rotation, suppression, rétablissement, effacement après 30 jours.
    $turned=$post('/Admin-galerie-rotate.html',['csrf_token'=>$token,'id'=>$first],$auth);
    $result=json_decode($turned[1],true);clearstatcache();
    $check($result['ok'] && $result['image']['height']===2400 && !is_file($fixture.'/'.$big['image']['thumb']), 'Rotation sous un nouveau nom '.$turned[1]);
    $library=$request('/Admin-galerie-phototheque.html','GET','',$auth);
    $check($library[0]===200 && str_contains($library[1],'grande.jpg'), 'Photothèque');
    $gone=$post('/Admin-galerie.html',['csrf_token'=>$token,'galerie_action'=>'delete','id'=>$album['id']],$auth);
    $check($gone[0]===303 && $request('/galerie-nos-travaux.html')[0]===404, 'Suppression');
    $post('/Admin-galerie.html',['csrf_token'=>$token,'galerie_action'=>'restore','id'=>$album['id']],$auth);
    $check($request('/galerie-nos-travaux.html')[0]===200, 'Rétablissement');
    $pdo->exec("UPDATE galerie_images SET deleted_at = '2000-01-01' WHERE id = ".$second);
    $request('/Admin-galerie.html','GET','',$auth);
    $check($repo->image($second)===null && count(glob($fixture.'/var/uploads/galerie/*.webp'))===3, 'Effacement après 30 jours');

    // Fichier absent (retour en arrière) et fichier sans ligne.
    $file=$repo->image($first)['file'];
    foreach (glob($fixture.'/var/uploads/galerie/*.webp') as $path) { rename($path,$path.'.bak'); }
    $check($request('/galerie-nos-travaux.html')[0]===200 && !str_contains($request('/galerie-nos-travaux.html')[1],$file), 'Image absente cachée au public');
    foreach (glob($fixture.'/var/uploads/galerie/*.bak') as $path) { rename($path,substr($path,0,-4)); }
    $pdo->exec('DELETE FROM galerie_images');
    $check(str_contains($request('/Admin-galerie-phototheque.html','GET','',$auth)[1],'Retrouver ces images'), 'Fichiers sans ligne proposés');
    $post('/Admin-galerie-phototheque.html',['csrf_token'=>$token,'galerie_action'=>'recover'],$auth);
    $check((int)$pdo->query('SELECT COUNT(*) FROM galerie_images')->fetchColumn()===1, 'Images retrouvées');

    // Désinstallation puis effacement des données : le dossier part avec les tables.
    $lifecycle=new Portix\Module\ModuleLifecycle($db,$repos->modules(),$fixture);
    $pdo->exec("UPDATE modules SET enabled = 0 WHERE prefix = 'galerie'");
    $plan=$lifecycle->dataPlan('galerie');
    $check($plan['uploads']===3 && count($plan['tables'])===4, 'Plan d’effacement '.json_encode($plan));
    $lifecycle->purgeData('galerie',$plan['name']);
    $check(!is_dir($fixture.'/var/uploads/galerie'), 'Dossier effacé');

    $log=(string)file_get_contents($fixture.'/server.log');
    preg_match_all('/PHP (?:Fatal|Warning|Notice|Deprecated).*/',$log,$errors);
    $check($errors[0]===[], 'Erreurs PHP : '.implode("\n",array_unique(preg_replace('/^.*?PHP /','PHP ',$errors[0]))));
    echo "Module Galerie : OK\n";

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
