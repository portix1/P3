<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit(1); }
// Module Newsletter : inscription, confirmation, envoi par lots, droits et pages publiques, sur une copie jetable.
$source=dirname(__DIR__);
require $source.'/bootstrap/autoload.php';require $source.'/includes/class/settings.class.php';
require $source . "/includes/class/security.class.php";
$fixture=sys_get_temp_dir().'/p3-newsletter-'.bin2hex(random_bytes(6));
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
    $db=new Portix\Infrastructure\Database($fixture.'/database/newsletter-test.sqlite');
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
    $config->update(['database_file'=>'newsletter-test.sqlite','defaultpage'=>'home','template'=>'six-cordes-ux-clair','title'=>'Newsletter test','lang'=>'fr','site_url'=>'https://exemple.test','mail_sender_email'=>'info@exemple.test','mail_sender_name'=>'Exemple','debug'=>true]);
    file_put_contents($fixture.'/router.php', '<?php $_SERVER["HTTP_HOST"]="exemple.test"; $_SERVER["HTTPS"]="on"; $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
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


    // 1. Le magasin et l'envoi, sans courrier réel : un transport factice garde les messages.
    require_once $fixture.'/var/modules/newsletter/boot.php';
    $time=time();$mails=[];$accept=true;
    $transport=static function(string $to,string $subject,string $body,string $headers)use(&$mails,&$accept):bool { $mails[]=compact('to','subject','body','headers');return $accept; };
    $clock=static function()use(&$time):int { return $time; };
    $CONFIG=$config->all();
    $translator=newsletterTranslator($fixture,$CONFIG);
    $sender=newsletterSender($fixture,$CONFIG,$translator,$transport,$clock);
    $store=$sender->store();
    $check($sender->blocker()==='', 'Envois possibles : '.$sender->blocker());
    $check(str_contains($store->file(),'var/private/module-data/newsletter/'), 'Base à part');

    $id=$store->request(' Ana@Exemple.org ','accord','form');
    $check($id!==null && $store->request('ana@exemple.org','accord','form')===$id && $store->request('pas-une-adresse','x','form')===null, 'Demande unique et adresse valide');
    $check($sender->confirmNow($id) && count($mails)===1 && $mails[0]['to']==='ana@exemple.org', 'Confirmation envoyée');
    $text=quoted_printable_decode($mails[0]['body']);
    $check(preg_match('~newsletter-confirmer\.html\?c=([a-f0-9]{64})~',$text,$m)===1, 'Lien de confirmation');
    $check(!str_contains($mails[0]['headers'],'List-Unsubscribe') && str_contains($mails[0]['headers'],'Message-ID: <') && str_contains($mails[0]['headers'],'@exemple.test>'), 'En-têtes de confirmation');
    $check(!str_contains(implode('',$store->pdo()->query('SELECT confirm_hash FROM subscribers')->fetchAll(PDO::FETCH_COLUMN)),$m[1]), 'Jeton gardé seulement haché');
    $check($store->confirm($m[1]) && !$store->confirm($m[1]) && $store->counts()['active']===1, 'Confirmation à usage unique');
    $store->request('vieux@exemple.org','accord','form');$sender->run(5,100,'cron');
    preg_match('~\?c=([a-f0-9]{64})~',quoted_printable_decode(end($mails)['body']),$old);
    $time+=8*86400;
    $check(!$store->confirm($old[1]), 'Jeton périmé refusé');
    $store->purge();$check($store->counts()['pending']===0, 'Demande non confirmée effacée après 7 jours');

    // La confirmation part tout de suite, même plafonds atteints ; un refus est gardé, montré et retentable.
    $store->saveSettings(1,1,false,'','');$accept=false;$late=$store->request('tard@exemple.org','accord','form');
    $check(!$sender->confirmNow($late) && $store->get('confirm_error')==='newsletter_error_refused', 'Refus gardé');
    $accept=true;$check($store->request('tard@exemple.org','accord','form')===$late && $sender->confirmNow($late) && $store->get('confirm_error')==='', 'Nouvel essai immédiat');
    $check($store->request('tard@exemple.org','accord','form')===null, 'Pas de renvoi avant un quart d’heure');
    $time+=901;$check($store->request('tard@exemple.org','accord','form')===$late, 'Renvoi après un quart d’heure');
    $store->remove($late);$store->saveSettings(40,100,false,'','');

    // Liste collée par l'administrateur : les confirmations partent tout de suite, dans la limite des plafonds.
    $mails=[];$ids=[$store->request('liste1@exemple.org','x','list'),$store->request('liste2@exemple.org','x','list')];
    $check($store->sentSince(3600)>=0 && $sender->confirmList($ids,5)===2 && count($mails)===2, 'Liste confirmée tout de suite');
    foreach ($ids as $listed) { $store->remove($listed); }
    $store->saveSettings(1,1,false,'','');$capped=$store->request('liste3@exemple.org','x','list');
    $check($sender->confirmList([$capped],5)===0 && (int)$store->pdo()->query('SELECT confirm_due FROM subscribers WHERE id='.$capped)->fetchColumn()===1, 'Plafond respecté, reste en file');
    $store->remove($capped);$store->saveSettings(40,100,false,'','');

    // Envoi par lots : plafond horaire respecté, reprise plus tard, personne deux fois.
    $pdo=$store->pdo();
    for ($i=1;$i<=9;$i++) { $store->request("a$i@exemple.org",'accord','form'); }
    $pdo->exec("UPDATE subscribers SET state='active', confirm_due=0, confirmed_at=requested_at");
    $store->saveSettings(3,100,false,'','');
    $letter=$store->saveLetter(null,'Nouvelles d’été','Aperçu','<h2>Bonjour</h2><p onclick="x">Voir <a href="contact.html">ici</a>.</p><script>x</script>','admin');
    $mail=$sender->message()->letter('Nouvelles d’été','Aperçu',PortixHtmlSanitizer::clean($store->letter($letter)['body']));
    $check(str_contains($mail['html'],'https://exemple.test/contact.html') && !str_contains($mail['html'],'<script') && !str_contains($mail['html'],'onclick'), 'Adresses complètes, rien de dangereux');
    $store->schedule($letter,$mail['html'],$mail['text'],'Exemple','info@exemple.test',null);
    $time+=7200;$mails=[];
    $check($sender->run(5,100,'cron')===3 && count($mails)===3 && $store->waiting($letter)===7, 'Premier lot limité à 3');
    $check($sender->run(5,100,'cron')===0, 'Plafond atteint');
    $check(str_contains($mails[0]['headers'],'List-Unsubscribe-Post: List-Unsubscribe=One-Click') && preg_match('~newsletter-partir\.html\?d=([a-f0-9]{64})&l='.$letter.'~',quoted_printable_decode($mails[0]['body']),$u)===1, 'Désinscription en un clic');
    $time+=3601;$sender->run(5,100,'cron');
    // Trois refus de suite : pause d'une heure, sans perdre d'adresse.
    $time+=3601;$accept=false;$sender->run(5,100,'cron');
    $state=$store->letter($letter);
    $check($state['state']==='paused' && $state['pause_reason']==='refused' && $store->waiting($letter)===4 && (int)$state['refused']===0, 'Pause après trois refus '.$state['state']);
    $check($sender->run(5,100,'cron')===0, 'Rien avant une heure');
    $accept=true;$time+=3601;$sender->run(5,100,'cron');$time+=3601;$sender->run(5,100,'cron');
    $state=$store->letter($letter);
    $check($state['state']==='sent' && (int)$state['total']===10 && (int)$state['sent']===10 && (int)$state['refused']===0, 'Fin de l’envoi '.json_encode([$state['state'],$state['total'],$state['sent'],$state['refused']]));
    $check((int)$pdo->query('SELECT COUNT(*) FROM deliveries')->fetchColumn()===0, 'Seuls les compteurs restent');

    // Désinscription : adresse effacée, empreinte gardée, liste collée ignorée, nouvelle demande personnelle admise.
    $check($store->unsubscribe($u[1],$letter) && !$store->unsubscribe($u[1],$letter) && (int)$store->letter($letter)['unsubscribed']===1, 'Désinscription');
    $gone=$mails[0]['to'];
    $check((int)$pdo->query('SELECT COUNT(*) FROM subscribers WHERE email='.$pdo->quote($gone))->fetchColumn()===0 && $store->isSuppressed($gone), 'Adresse effacée, empreinte gardée');
    $check($store->request($gone,'x','list')===null && $store->request($gone,'x','form')!==null, 'Liste ignorée, demande personnelle admise');
    $pdo->exec("INSERT INTO subscribers (email,state,unsubscribe_key,source,requested_at) VALUES ('=cmd@x.org','active','k','list','2026-01-01 00:00:00')");
    $check(str_contains($store->exportCsv(),"'=cmd@x.org"), 'CSV sans formule');
    $store->backup();$check(glob($store->directory().'/copie-*.sqlite')!==[], 'Copie du jour');
    $store->erase();unset($sender,$store,$pdo);
    $check(glob($fixture.'/var/private/module-data/newsletter/*')===[], 'Tout effacé');

    // 2. Par le serveur web.
    $auth=$signIn('admin');
    $csrf=static function(string $path,array $who) use($request,$check): string {
        $page=$request($path,'GET','',$who);
        $check($page[0]===200 && preg_match('/name="csrf_token" value="([^"]+)"/',$page[1],$m)===1, 'Page illisible : '.$path.' '.$page[0].' '.substr(strip_tags($page[1]),0,600));
        return $m[1];
    };
    $post=static fn(string $path,array $data,array $who=['Content-Type: application/x-www-form-urlencoded']) => $request($path,'POST',http_build_query($data),$who);
    $clean=static function(array $page,string $what)use($check):void {
        $check($page[0]===200, $what.' '.$page[0].' '.substr(strip_tags($page[1]),0,600));
        $check(preg_match('/>\s*newsletter_[a-z_]+|Warning:|Fatal error|Deprecated:|Notice:/',$page[1])!==1, $what.' : clé non traduite ou erreur PHP');
    };
    $list=$request('/Admin-newsletter.html','GET','',$auth);$clean($list,'Lettres');
    $check(str_contains($list[1],'Écrire une lettre'), 'Écran des lettres');
    foreach (['.html?screen=new','-subscribers.html','-settings.html','-settings-check.html'] as $screen) { $clean($request('/Admin-newsletter'.$screen,'GET','',$auth),'Écran '.$screen); }
    $settings=$request('/Admin-newsletter-settings.html','GET','',$auth);
    $token=$csrf('/Admin-newsletter-settings.html',$auth);
    $check(preg_match('~newsletter-tache\.html\?k=([a-f0-9]{64})~',$settings[1],$k)===1, 'Adresse secrète');
    // Page de Configuration : le réglage attend la validation par mot de passe, puis s'applique.
    $post('/Admin-newsletter-settings.html',['csrf_token'=>$token,'newsletter_action'=>'settings','per_hour'=>50,'per_day'=>200,'footer'=>1,'consent'=>'','privacy'=>''],$auth);
    $pending=(int)$db->connection()->query("SELECT id FROM pending_tasks WHERE route='Admin-newsletter-settings'")->fetchColumn();
    $check($pending>0 && !is_file($fixture.'/var/private/module-data/newsletter/pied'), 'Réglage mis en attente');
    $check($post('/Admin-config-pending.html',['csrf_token'=>$token,'pending_action'=>'apply','p3_confirm_password'=>'test-home-password'],$auth)[0]===200, 'Validation');
    $post('/Admin-newsletter-settings.html',['csrf_token'=>$token,'p3_task'=>$pending],$auth);
    $check(is_file($fixture.'/var/private/module-data/newsletter/pied') && (new PortixModule\Newsletter\NewsletterStore($fixture))->settings()['per_hour']===50, 'Réglage appliqué');
    $clean($post('/Admin-newsletter.html',['csrf_token'=>$token,'newsletter_action'=>'testmail'],$auth),'Essai immédiat');
    $new=$post('/Admin-newsletter.html?screen=new',['csrf_token'=>$token,'newsletter_action'=>'save','subject'=>'Première <lettre>','preheader'=>'p','body'=>'<p>Salut</p>'],$auth);
    $check($new[0]===303 && preg_match('~Location: Admin-newsletter\.html\?screen=edit&id=(\d+)~',implode("\n",$new[2]),$l)===1, 'Brouillon '.$new[0].' '.substr(strip_tags($new[1]),0,400));
    $edit=$request('/Admin-newsletter.html?screen=edit&id='.$l[1],'GET','',$auth);$clean($edit,'Éditeur');
    $check(str_contains($edit[1],'Première &lt;lettre&gt;') && !str_contains($edit[1],'Première <lettre>'), 'Sujet échappé');
    $preview=$request('/Admin-newsletter.html?screen=preview&id='.$l[1],'GET','',$auth);
    $check($preview[0]===200 && str_contains($preview[1],'Salut') && preg_match('/X-Frame-Options: SAMEORIGIN/i',implode("\n",$preview[2]))===1, 'Aperçu en cadre');
    $sent=$post('/Admin-newsletter.html?screen=edit&id='.$l[1],['csrf_token'=>$token,'newsletter_action'=>'send','password'=>'faux','subject'=>'x','body'=>'x'],$auth);
    $check($sent[0]===200 && str_contains($sent[1],'error-box'), 'Mauvais mot de passe refusé '.$sent[0]);
    $check($post('/Admin-newsletter.html?screen=edit&id='.$l[1],['newsletter_action'=>'send','password'=>'test-home-password'],$auth)[0]!==303, 'Sans jeton : refusé');

    // Public : inscription, pied de page, confirmation, départ, tâche.
    $page=$request('/newsletter.html');$clean($page,'Page publique');
    $check(str_contains($page[1],'newsletter-inscription.html') && str_contains($page[1],'name="website"'), 'Formulaire public');
    $home=$request('/contact.html');$clean($home,'Contact');
    $check(str_contains($home[1],'newsletter-footer'), 'Formulaire au pied de page '.var_export(is_file($fixture.'/var/private/module-data/newsletter/pied'),true).' '.substr(preg_replace('/\s+/',' ',strip_tags(preg_replace('~<(style|script)[\s\S]*?</\1>~','',$home[1]))),0,900));
    $answer=$post('/newsletter-inscription.html',['email'=>'lea@exemple.org','website'=>'']);
    $clean($answer,'Inscription');
    $again=$post('/newsletter-inscription.html',['email'=>'lea@exemple.org','website'=>'']);
    $strip=static fn(string $html):string => preg_replace('/(csrf_token" value="|nonce-)[^"\']+/','',$html);
    $check($strip($again[1])===$strip($answer[1]), 'Même réponse pour toute adresse');
    $public=new PortixModule\Newsletter\NewsletterStore($fixture);
    $check($public->counts()['pending']===1, 'Demande enregistrée');
    $post('/newsletter-inscription.html',['email'=>'robot@exemple.org','website'=>'spam']);
    $check($public->counts()['pending']===1, 'Piège à robots');
    $check($request('/newsletter-confirmer.html?c='.str_repeat('a',64))[0]===200, 'Jeton inconnu sans erreur');
    $tokenValue=str_repeat('b',64);
    $public->pdo()->prepare('UPDATE subscribers SET confirm_due=0, confirm_hash=?, confirm_sent_at=?')->execute([hash('sha256',$tokenValue),gmdate('Y-m-d H:i:s')]);
    $ask=$request('/newsletter-confirmer.html?c='.$tokenValue);$clean($ask,'Confirmer');
    $check($public->counts()['active']===0, 'Ouvrir le lien ne confirme pas');
    $clean($post('/newsletter-confirmer.html?c='.$tokenValue,[]),'Confirmée');
    $check($public->counts()['active']===1, 'Confirmée par le bouton');
    $key=$public->pdo()->query('SELECT unsubscribe_key FROM subscribers')->fetchColumn();
    $clean($request('/newsletter-partir.html?d='.$key),'Partir');
    $check($public->counts()['active']===1, 'Ouvrir le lien ne désinscrit pas');
    $clean($post('/newsletter-partir.html?d='.$key.'&l=0',['List-Unsubscribe'=>'One-Click']),'Un clic');
    $check($public->counts()['active']===0, 'Désinscrit');
    $check($request('/newsletter-tache.html?k=faux')[0]===404, 'Mauvaise clé');
    $task=$request('/newsletter-tache.html?k='.$public->secret('cron_key'));
    $check($task[0]===200 && str_starts_with($task[1],'OK, '), 'Tâche par adresse '.$task[0].' '.substr($task[1],0,200));
    $check(str_contains($request('/sitemap.xml')[1],'newsletter.html'), 'Plan du site');

    // Droits : le rédacteur simple n'entre pas ; en publication directe il écrit mais n'envoie pas.
    sleep(2); // le mot de passe faux ci-dessus impose une courte attente avant toute connexion.
    $editor=$signIn('editor');
    $refused=$request('/Admin-newsletter.html','GET','',$editor);
    $check($refused[0]===403 && !str_contains($refused[1],'Connexion requise'), 'Rédacteur sans publication refusé '.$refused[0]);
    $publisher=$signIn("publisher");
    $clean($request('/Admin-newsletter.html','GET','',$publisher),'Rédacteur publiant');
    $check(str_contains($request('/Admin-newsletter.html','GET','',$publisher)[1],'screen=new') && $request('/Admin-newsletter-subscribers.html','GET','',$publisher)[0]===403 && $request('/Admin-newsletter-settings.html','GET','',$publisher)[0]===403, 'Abonnés et réglages réservés');
    $ptoken=$csrf('/Admin-newsletter.html?screen=new',$publisher);
    $mine=$post('/Admin-newsletter.html?screen=new',['csrf_token'=>$ptoken,'newsletter_action'=>'save','subject'=>'La mienne','preheader'=>'','body'=>'<p>a</p>'],$publisher);
    $check($mine[0]===303 && preg_match('~screen=edit&id=(\d+)~',implode("\n",$mine[2]),$p)===1, 'Rédacteur écrit');
    $denied=$post('/Admin-newsletter.html?screen=edit&id='.$p[1],['csrf_token'=>$ptoken,'newsletter_action'=>'send','password'=>'test-home-password'],$publisher);
    $check($denied[0]!==303 && (new PortixModule\Newsletter\NewsletterStore($fixture))->letter((int)$p[1])['state']==='draft', 'Rédacteur n’envoie pas');
    $good=$post('/Admin-newsletter.html?screen=edit&id='.$l[1],['csrf_token'=>$token,'newsletter_action'=>'send','password'=>'test-home-password'],$auth);
    $check($good[0]===200 && str_contains($good[1],'aucun abonné'), 'Envoi sans abonné refusé '.$good[0]);

    // La tâche planifiée en ligne de commande, telle que l'hébergeur la lance.
    $output=[];exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture.'/var/modules/newsletter/cron.php').' 2>&1',$output,$code);
    $check($code===0 && str_starts_with(implode('',$output),'OK, '), 'Cron en ligne de commande : '.$code.' '.implode(' ',$output));

    // 3. Revenir à un point de retour ne réinscrit personne : la base de la newsletter n'y est pas.
    $public=new PortixModule\Newsletter\NewsletterStore($fixture);
    $public->pdo()->exec("INSERT INTO subscribers (email,state,unsubscribe_key,source,requested_at) VALUES ('retour@exemple.org','active','".str_repeat('c',64)."','form','2026-01-01 00:00:00')");
    $point=Portix\Maintenance\UpdateSafety::createRollbackPoint($fixture);
    $public->unsubscribe(str_repeat('c',64));
    unset($public);$db->close();
    Portix\Maintenance\UpdateSafety::restoreRollbackPoint($fixture,basename($point));
    $after=new PortixModule\Newsletter\NewsletterStore($fixture);
    $check(!is_dir($point.'/var/private/module-data') && $after->isSuppressed('retour@exemple.org')
        && (int)$after->pdo()->query("SELECT COUNT(*) FROM subscribers WHERE email='retour@exemple.org'")->fetchColumn()===0, 'Désinscription conservée après retour');
    unset($after);
    echo "Newsletter : OK\n";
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
