<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit(1); }
// Module Agenda : règles de dates, parcours d'administration et pages publiques, sur une copie jetable.
$source=dirname(__DIR__);
require $source.'/bootstrap/autoload.php';require $source.'/includes/class/settings.class.php';
require $source . "/includes/class/security.class.php";
$fixture=sys_get_temp_dir().'/p3-agenda-'.bin2hex(random_bytes(6));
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
    $db=new Portix\Infrastructure\Database($fixture.'/database/agenda-test.sqlite');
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
    $config->update(['database_file'=>'agenda-test.sqlite','defaultpage'=>'home','template'=>'six-cordes-ux-clair','title'=>'Agenda test','debug'=>true]);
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
    foreach (['Agenda','AgendaRepository','AgendaForm','AgendaIcs'] as $class) { require_once $source.'/var/modules/agenda/src/'.$class.'.php'; }
    $pdo=$db->connection();
    $_LANG=[]; require $source.'/var/modules/agenda/lang/fr.php';
    $agenda=new PortixModule\Agenda\Agenda(new Portix\Support\Translator($_LANG),'fr');
    $repo=new PortixModule\Agenda\AgendaRepository($pdo);

    // Règles.
    $check(PortixModule\Agenda\Agenda::isDay('2028-02-29') && !PortixModule\Agenda\Agenda::isDay('2027-02-29'), '29 février');
    $check(PortixModule\Agenda\Agenda::parsePrice('12,5')===1250 && PortixModule\Agenda\Agenda::parsePrice('12.50 €')===1250 && PortixModule\Agenda\Agenda::parsePrice('douze')===null, 'Prix');
    $rows=static fn(int $n): array => array_map(static fn(int $i): array => ['day'=>sprintf('2031-03-%02d',$i)], range(1,$n));
    $check(count($agenda->group($rows(7)))===1 && count($agenda->group($rows(8)))===2, 'Regroupement par semaine dès 8 dates');
    $ics=PortixModule\Agenda\AgendaIcs::build(['uid'=>'t','title'=>"A; B, C\nD ".str_repeat('é',80),'day'=>'2031-07-01','time'=>'20:30','location'=>'Ici','description'=>'','url'=>'https://exemple.test/a.html']);
    $check(str_contains($ics,'SUMMARY:A\; B\, C\nD ') && str_contains($ics,"\r\n ") && !str_contains($ics,'DTEND'), 'Calendrier échappé, replié, sans fin inventée');
    foreach (explode("\r\n",$ics) as $line) { $check(strlen($line)<=75, 'Ligne de calendrier trop longue'); }
    $all=PortixModule\Agenda\AgendaIcs::build(['uid'=>'p','title'=>'Expo','day'=>'2031-12-31','end_day'=>'2032-01-02','location'=>'','description'=>'','url'=>'x']);
    $check(str_contains($all,'DTSTART;VALUE=DATE:20311231') && str_contains($all,'DTEND;VALUE=DATE:20320103'), 'Période en journées entières');

    // Rendez-vous réguliers : une ligne par mois dans la liste dès quatre séances à venir.
    foreach (['Agenda','AgendaPermissions','AgendaPublic'] as $class) { require_once $source.'/var/modules/agenda/src/'.$class.'.php'; }
    $visitor=new ReflectionClass(PortixModule\Agenda\AgendaPublic::class);
    $seance=static fn(int $id,string $day,array $extra=[]): array => $extra+['id'=>$id,'day'=>$day,'time'=>'19:00','title'=>'T','cancelled'=>0,'sold_out'=>0,'postponed_from'=>null];
    $collapse=$visitor->getMethod('collapse');
    $weekly=[$seance(1,'2031-03-04'),$seance(1,'2031-03-11',['cancelled'=>1]),$seance(1,'2031-03-18'),$seance(1,'2031-03-25'),$seance(1,'2031-04-01'),$seance(1,'2031-04-08')];
    $shown=$collapse->invoke($visitor->newInstanceWithoutConstructor(),$weekly);
    $check(array_column($shown,'day')===['2031-03-04','2031-03-11','2031-04-01'] && $shown[0]['more']===2 && $shown[2]['more']===1, 'Séances régulières regroupées, annulation gardée visible');
    $weekend=[$seance(2,'2031-03-07'),$seance(2,'2031-03-08'),$seance(2,'2031-03-09')];
    $check(count($collapse->invoke($visitor->newInstanceWithoutConstructor(),$weekend))===3, 'Trois soirées restent trois lignes');

    // Administration.
    $csrf=static function(string $path) use($request,&$auth,$check): string {
        $page=$request($path,'GET','',$auth);
        $check($page[0]===200 && preg_match('/name="csrf_token" value="([^"]+)"/',$page[1],$m)===1, 'Page illisible : '.$path.' '.$page[0]);
        return $m[1];
    };
    $list=$request('/Admin-agenda.html','GET','',$auth);
    $check(str_contains($list[1],'Annoncer un événement'), 'Liste d’administration : titre');
    $check(str_contains($list[1],'admin-area-writing'), 'Liste d’administration : espace Rédaction');
    preg_match('/.{80}agenda_[a-z_]+(?!=).{40}/s', preg_replace('/name="[^"]*"|value="agenda_[a-z_]*"|\\?agenda_(action|admin|settings)[a-z_]*/', '', $list[1]), $raw);
    $check(preg_match('/>[^<]*agenda_[a-z]/', $list[1])!==1, 'Liste d’administration : clé non traduite '.($raw[0]??''));
    $check(count($repo->categories())===5, 'Catégories de départ');
    $token=$csrf('/Admin-agenda-new.html');
    $day=(new DateTimeImmutable('+40 days'))->format('Y-m-d');
    $form=['csrf_token'=>$token,'agenda_action'=>'publish','title'=>'Soirée d’essai <b>','mode'=>'dates','place_id'=>'new','place_name'=>'Salle des essais','place_address'=>'Rue du Test 1','price_kind'=>'single','price'=>'8,50','booking'=>'contact','body'=>'<p>Un <strong>essai</strong></p><script>alert(1)</script>','category_id'=>'1'];
    $post=static fn(string $path,array $data,?array $headers=null) => $request($path,'POST',http_build_query($data),$headers ?? $auth);
    $refused=$post('/Admin-agenda-new.html',$form);
    $check($refused[0]===200 && str_contains($refused[1],'Il manque une date.') && str_contains($refused[1],'value="8,50"') && str_contains($refused[1],'value="Salle des essais"'), 'Publication sans date refusée, saisie gardée');
    $check((int)$pdo->query('SELECT COUNT(*) FROM agenda_places')->fetchColumn()===0, 'Aucun lieu créé par un refus');
    $form['dates']=[['day'=>$day,'time'=>'20:30'],['day'=>(new DateTimeImmutable('+41 days'))->format('Y-m-d'),'time'=>'15:00','sold_out'=>'1']];
    $saved=$post('/Admin-agenda-new.html',$form);
    $check($saved[0]===303, 'Publication : '.$saved[0].' '.substr(strip_tags($saved[1]),0,600));
    $event=$repo->findPublished('soiree-d-essai-b') ?? $repo->find(1);
    $check($event!==null && $event['status']==='published' && count($event['dates'])===2 && (int)$event['price_cents']===850 && !str_contains($event['body'],'<script'), 'Événement enregistré et nettoyé');
    $slug=$event['slug'];

    // Pages publiques.
    $public=$request('/agenda.html');
    $check($public[0]===200 && str_contains($public[1],'Soirée d’essai &lt;b&gt;') && str_contains($public[1],'agenda-'.$slug.'.html') && !str_contains($public[1],'agenda_'), 'Liste publique : '.$public[0]);
    $sheet=$request('/agenda-'.$slug.'.html');
    $check($sheet[0]===200 && str_contains($sheet[1],'maps/search/?api=1&amp;query=Salle%20des%20essais') && str_contains($sheet[1],'contact.html?sujet=') && str_contains($sheet[1],'"@type":"Event"') && str_contains($sheet[1],'SoldOut') && str_contains($sheet[1],'8,50'), 'Fiche publique : '.$sheet[0]);
    preg_match('~href="(contact\.html\?sujet=[^"]+)"~',$sheet[1],$link);
    $contact=$request('/'.html_entity_decode($link[1]));
    $check($contact[0]===200 && str_contains($contact[1],'value="Réservation : Soirée d’essai') && str_contains($contact[1],'Je souhaite réserver'), 'Contact préparé');
    $hostile=$request('/contact.html?sujet=%22%3E%3Cscript%3E&message=%3C%2Ftextarea%3E%3Cimg%20src%3Dx%3E');
    $check($hostile[0]===200 && !str_contains($hostile[1],'<script>') && !str_contains($hostile[1],'<img src=x'), 'Contact : préremplissage neutralisé');
    $calendar=$request('/agenda-calendrier-'.$event['dates'][0]['id'].'.html');
    $check($calendar[0]===200 && str_starts_with($calendar[1],'BEGIN:VCALENDAR') && str_contains(implode("\n",$calendar[2]),'text/calendar'), 'Fichier calendrier');
    $check($request('/agenda-calendrier-999.html')[0]===404, 'Calendrier inconnu');
    $map=$request('/sitemap.xml');
    $check(str_contains($map[1],'agenda-'.$slug.'.html'), 'Plan du site');
    $check($request('/agenda-archives.html')[0]===200 && $request('/agenda-archives-abcd.html')[0]===404, 'Archives');

    // Modification simultanée.
    $edit='/Admin-agenda-edit-'.$event['id'].'.html';
    $stale=$post($edit,['csrf_token'=>$token,'agenda_action'=>'save','updated_at'=>'2000-01-01 00:00:00']+$form);
    $check($stale[0]===200 && str_contains($stale[1],'modifié entre-temps'), 'Version périmée refusée');
    $form['place_id']=(string)$event['place_id'];
    $form['dates'][0]['id']=$event['dates'][0]['id']; $form['dates'][1]['id']=$event['dates'][1]['id'];
    $check($post($edit,['agenda_action'=>'save','updated_at'=>$event['updated_at']]+$form)[0]===303, 'Enregistrement');
    $check(array_column($repo->find((int)$event['id'])['dates'],'id')===array_column($event['dates'],'id'), 'Les séances gardent leur numéro');
    $copy_=$request('/Admin-agenda-new.html?copie='.$event['id'],'GET','',$auth);
    $check($copy_[0]===200 && str_contains($copy_[1],'value="20:30"') && !str_contains($copy_[1],'value="'.$day.'"'), 'Duplication sans date');

    // Recherche : à venir avant les anciens, articles inchangés, module désactivé absent.
    $insert=static function(string $title,string $day,string $status='published') use($repo): void {
        $repo->save(null,['title'=>$title,'category_id'=>null,'place_id'=>1,'summary'=>'','body'=>'<p>Zanzibar</p>','image'=>'','image_alt'=>'','mode'=>'dates','period_start'=>null,'period_end'=>null,'hours'=>'','price_kind'=>'free','price_cents'=>null,'price_door_cents'=>null,'price_note'=>'','booking'=>'none','booking_url'=>'','practical'=>'','status'=>$status],
            [['id'=>null,'day'=>$day,'time'=>'20:00','note'=>'','sold_out'=>0,'cancelled'=>0,'postponed_from'=>null]],null,'','admin');
    };
    $insert('Zanzibar ancien','2020-01-05'); $insert('Zanzibar plus récent','2022-01-05'); $insert('Soirée lointaine','2099-01-05'); $insert('Soirée proche','2098-01-05'); $insert('Zanzibar brouillon','2097-01-05','draft');
    $found=$request('/search.html?q=zanzibar');
    $positions=array_map(static fn(string $t)=>strpos($found[1],$t.'</a>'),['Soirée proche','Soirée lointaine','Zanzibar plus récent','Zanzibar ancien']);
    $sorted=$positions; sort($sorted);
    $check($found[0]===200 && !in_array(false,$positions,true) && $positions===$sorted, 'Recherche : ordre des événements '.json_encode($positions));
    $check(!str_contains($found[1],'Zanzibar brouillon') && str_contains($found[1],'value="agenda"') && str_contains($found[1],'Événement'), 'Recherche : brouillon absent, filtre et nature');
    $only=$request('/search.html?q=zanzibar&type=article');
    $check($only[0]===200 && !str_contains($only[1],'Zanzibar ancien'), 'Recherche : filtre Articles');
    $check(str_contains($request('/search.html?q=zanzibar&type=agenda')[1],'Zanzibar ancien'), 'Recherche : filtre Événements');
    $pdo->exec("UPDATE agenda_events SET status='draft' WHERE title='Zanzibar ancien'");
    $check(!str_contains($request('/search.html?q=zanzibar')[1],'Zanzibar ancien'), 'Recherche : index rafraîchi');
    $repos->modules()->setEnabled('agenda',false);
    $off=$request('/search.html?q=zanzibar');
    $check($off[0]===200 && !str_contains($off[1],'Zanzibar plus') && !str_contains($off[1],'value="agenda"'), 'Recherche : module désactivé');
    $repos->modules()->setEnabled('agenda',true);

    // Accueil.
    $repos->modules()->setEnabled('home',true);
    foreach (['Image','HomeRepository'] as $class) { require_once $source.'/var/modules/home/src/'.$class.'.php'; }
    $pdo->exec('DELETE FROM home_sections');
    $pdo->exec("INSERT INTO home_sections (kind,title,category_id,layout,image_path,image_alt,body,item_count,descendants,weighted,position,enabled) VALUES ('module:agenda','',0,'cards','','','',3,0,0,0,1)");
    $homePage=$request('/');
    $check($homePage[0]===200 && str_contains($homePage[1],'Prochains événements') && str_contains($homePage[1],'et 1 autre date') && str_contains($homePage[1],'agenda-'.$slug.'.html'), 'Zone d’accueil : '.$homePage[0]);
    $compose=$request('/Admin-home.html','GET','',$auth);
    $check($compose[0]===200 && str_contains($compose[1],'Prochains événements'), 'Composer l’accueil');
    $check($request('/Admin-home-new.html','GET','',$auth)[1]!=='' && str_contains($request('/Admin-home-new.html','GET','',$auth)[1],'value="module:agenda"'), 'Type de zone proposé');

    // Droits.
    $editorLogin=$request('/login.html');
    preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$editorLogin[2]),$c);
    preg_match('/name="csrf_token" value="([^"]+)"/',$editorLogin[1],$t);
    $editor=['Content-Type: application/x-www-form-urlencoded','Cookie: '.$c[1]];
    $in=$request('/login.html','POST',http_build_query(['pseudo'=>'editor','pass'=>'test-home-password','csrf_token'=>$t[1]]),$editor);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$in[2]),$c)) { $editor[1]='Cookie: '.$c[1]; }
    foreach (['/Admin-agenda.html','/Admin-agenda-new.html','/Admin-agenda-settings.html',$edit] as $path) {
        $r=$request($path,'GET','',$editor); $check($r[0]===403 || !str_contains($r[1],'agenda-form'), 'Rédacteur refusé : '.$path);
        $r=$request($path); $check(!str_contains($r[1],'agenda-form') && !str_contains($r[1],'agenda-admin-list'), 'Visiteur refusé : '.$path);
    }
    $post('/Admin-agenda.html',['csrf_token'=>$token,'agenda_action'=>'delete','id'=>$event['id']],$editor);
    $check($repo->find((int)$event['id'])['deleted_at']===null, 'POST direct du rédacteur sans effet');

    // Supprimer, récupérer, effacer.
    $act=static fn(string $action) => $post('/Admin-agenda.html',['csrf_token'=>$token,'agenda_action'=>$action,'id'=>$event['id']]);
    $check($act('delete')[0]===303 && $request('/agenda-'.$slug.'.html')[0]===404 && !str_contains($request('/')[1],'agenda-'.$slug), 'Supprimé : absent partout');
    $check($request('/agenda-calendrier-'.$event['dates'][0]['id'].'.html')[0]===404, 'Calendrier d’un événement supprimé');
    $check($act('restore')[0]===303 && $repo->find((int)$event['id'])['status']==='draft' && $request('/agenda-'.$slug.'.html')[0]===404, 'Récupéré en brouillon');
    $act('delete');
    $act('purge');
    $check($repo->find((int)$event['id'])!==null, 'Effacer demande le mot de passe');
    $passwordedRequest('/Admin-agenda.html','POST',http_build_query(['csrf_token'=>$token,'agenda_action'=>'purge','id'=>$event['id']]),$auth);
    $check($repo->find((int)$event['id'])===null, 'Effacé avec le mot de passe');

    // Réglages.
    $settings=$request('/Admin-agenda-settings.html','GET','',$auth);
    $check($settings[0]===200 && str_contains($settings[1],'Salle des essais') && !str_contains($settings[1],'agenda_save'), 'Réglages : '.$settings[0]);
    $placeForm=['csrf_token'=>$token,'agenda_action'=>'place_save','place_name'=>'Second lieu','place_address'=>''];
    $post('/Admin-agenda-settings.html',$placeForm);
    $check(count($repo->places())===1, 'Un lieu attend la validation');
    $passwordedRequest('/Admin-agenda-settings.html','POST',http_build_query($placeForm),$auth);
    $check(count($repo->places())===2, 'Lieu ajouté après le mot de passe');

    // Adresses en conflit.
    $now=gmdate('Y-m-d H:i:s');
    $articles=$repos->news();
    $pdo->prepare("INSERT INTO news (title,slug,intro,body,status,created_by,published_at,created_at,updated_at) VALUES ('Ancienne','agenda-2026','','<p>Texte ancien</p>','published','admin',?,?,?)")->execute([$now,$now,$now]);
    $old=$request('/agenda-2026.html');
    $check($old[0]===200 && str_contains($old[1],'Texte ancien'), 'Actualité « agenda-2026 » toujours lisible');
    $repos->modules()->setEnabled('agenda',false);
    $check($request('/agenda.html')[0]===404, 'Module désactivé');
    $check(!str_contains($request('/')[1],'home-kind-module') && $request('/')[0]===200, 'Zone absente module désactivé');
    $pdo->exec("UPDATE news SET slug='agenda' WHERE slug='agenda-2026'");
    try { $repos->modules()->setEnabled('agenda',true); $check(false,'Activation acceptée malgré le conflit'); }
    catch (RuntimeException $error) { $check(str_contains($error->getMessage(),'Ancienne'), 'Message du conflit'); }
    $log=(string)file_get_contents($fixture.'/server.log');
    $check(!preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/',$log), 'Erreurs PHP : '.substr($log,-1500));
    echo "Module Agenda : OK\n";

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
