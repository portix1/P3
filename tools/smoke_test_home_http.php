<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit(1); }
$source=dirname(__DIR__);
require $source.'/bootstrap/autoload.php';require $source.'/includes/class/settings.class.php';
require $source . "/includes/class/security.class.php";
$fixture=sys_get_temp_dir().'/p3-home-http-'.bin2hex(random_bytes(6));
mkdir($fixture,0770,true);
$skip=['.git','database','sessions','tmp','dist','var/private','var/sys','var/uploads','var/cache','var/modules/home'];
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
    $db=new Portix\Infrastructure\Database($fixture.'/database/home-test.sqlite');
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
    $config->update(['database_file'=>'home-test.sqlite','defaultpage'=>'home','template'=>'six-cordes-ux-clair','title'=>'Home test','debug'=>true]);
    foreach (['Image','HomeRepository'] as $class) { require_once $source.'/var/modules/home/src/'.$class.'.php'; }
    $home=new PortixModule\Home\HomeRepository($db->connection());
    PortixSettings::write('insights',['mode'=>'minimal'],$fixture);
    file_put_contents($fixture.'/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
    if (!$socket) { throw new RuntimeException($error); }
    $address=stream_socket_get_name($socket,false);fclose($socket);
    $base='http://'.$address;
    $server=proc_open([...(getenv('P3_DEBUG_GDB') ? ['gdb','-q','-batch','-ex','handle SIGPIPE nostop noprint pass','-ex','run','-ex','bt 25','-ex','kill','--args'] : []),PHP_BINARY,'-S',$address,'-t',$fixture,$fixture.'/router.php'],[['pipe','r'],['file',$fixture.'/server.log','a'],['file',$fixture.'/server.log','a']],$pipes,$fixture);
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
    $firstCookieName = 'P3SID' . substr(hash('sha256', realpath($fixture)), 0, 24);
    $check(str_starts_with($cookie[1] ?? '', $firstCookieName . '='), 'Cookie name identifies the installation');
    $secondSite = $fixture . '/second-site';
    mkdir($secondSite, 0770, true);
    $copy($source . '/includes', $secondSite . '/includes');
    file_put_contents($secondSite . '/probe.php', '<?php require ' . var_export($source . '/bootstrap/autoload.php', true)
        . '; $_SERVER["REQUEST_URI"] = "/login.html"; Portix\Core\Bootstrap::boot(__DIR__); echo session_name();');
    $secondLogin = $request('/second-site/probe.php', 'GET', '', ['Cookie: ' . $cookie[1]]);
    $check($secondLogin[0] === 200 && $secondLogin[1] !== $firstCookieName
        && preg_grep('/^Set-Cookie: ' . preg_quote($secondLogin[1], '/') . '=/i', $secondLogin[2]),
        'A second installation on the same origin uses a distinct cookie');
    preg_match('/name="csrf_token" value="([^"]+)"/',$login[1],$token);
    $auth=['Content-Type: application/x-www-form-urlencoded','Cookie: '.($cookie[1]??'')];
    $logged=$request('/login.html','POST',http_build_query(['pseudo'=>'admin','pass'=>'test-home-password','csrf_token'=>$token[1]??'']),$auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$logged[2]),$cookie)) { $auth[1]='Cookie: '.$cookie[1]; }
    require __DIR__.'/fixtures/confirm_password.php';
    $passwordedRequest=p3PasswordedRequest($request,'test-home-password');
    $categoryId = $repos->downloads()->createCategory('Guides', 'guides', '');
    $downloadSource = $fixture . '/tmp/download-fixture.pdf';
    file_put_contents($downloadSource, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
    $downloadStorage = new Portix\Storage\DownloadStorage($fixture . '/var/private/downloads');
    $stored = $downloadStorage->storeLocalFile($downloadSource, 'guide-fixture.pdf');
    $downloadId = $repos->downloads()->create([
        ...$stored, 'category_id' => $categoryId, 'title' => 'Guide public de test', 'description' => '', 'status' => 'published',
    ]);
    $editDownload = $request('/Admin-dwl-edit-' . $downloadId . '.html', 'GET', '', $auth);
    $check($editDownload[0] === 200 && str_contains($editDownload[1], 'Sans catégorie'), 'Uncategorized option present on download edit form');
    preg_match('/name="csrf_token" value="([^"]+)"/', $editDownload[1], $downloadToken);
    $request('/Admin-dwl-edit-' . $downloadId . '.html', 'POST', http_build_query([
        'csrf_token' => $downloadToken[1] ?? '', 'download_action' => 'update_file', 'id' => $downloadId,
        'category_id' => '', 'title' => 'Guide public de test', 'description' => '', 'status' => 'published',
    ]), $auth);
    $check($repos->downloads()->find($downloadId)['category_id'] === null, 'Download moved outside its category');
    $downloadUrl = 'dwl-fichier-' . $downloadId . '-guide-fixture.html';
    $publicDownloads = $request('/dwl.html');
    $check($publicDownloads[0] === 200 && str_contains($publicDownloads[1], 'Guide public de test')
        && str_contains($publicDownloads[1], $downloadUrl), 'Uncategorized download is published on main page');

    $downloadResponse = $request('/' . $downloadUrl);
    $check($downloadResponse[0] === 200 && str_starts_with($downloadResponse[1], '%PDF-1.4')
        && str_contains(implode("\n", $downloadResponse[2]), 'guide-fixture.pdf'), 'Public URL serves the original file as an attachment');
    $legacyDownload = $request('/var/modules/download/download.php?id=' . $downloadId);
    $check($legacyDownload[0] === 200 && $legacyDownload[1] === $downloadResponse[1], 'Legacy link still downloads the same file');
    $draftDownload = $repos->downloads()->create([
        ...$stored, 'category_id' => null, 'title' => 'Guide privé', 'description' => '', 'status' => 'draft',
    ]);
    $check($request('/dwl-fichier-' . $draftDownload . '-guide-fixture.html')[0] === 404, 'Draft download is not public');
    $screen=$request('/Admin-config-modules.html','GET','',$auth);
    preg_match('/name="csrf_token" value="([^"]+)"/',$screen[1],$token);
    $check(!is_dir($fixture.'/var/modules/home'),'Core fixture starts without Home');
    $snapshots=[];
    foreach (['VERSION','src/Core/Application.php','src/Core/Bootstrap.php','src/Module/ModuleManifest.php','src/Navigation/AdminNavigation.php','var/editor/portix-content.css'] as $name) { $snapshots[$name]=hash_file('sha256',$fixture.'/'.$name); }
    foreach (glob($fixture.'/var/templates/*/style.min.css')?:[] as $file) { $snapshots[substr($file,strlen($fixture)+1)]=hash_file('sha256',$file); }
    $makeZip=static function(string $name,bool $incompatible=false)use($source,$fixture):string {
        $file=$fixture.'/tmp/'.$name; $zip=new ZipArchive();$zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE);
        $dir=$source.'/var/modules/home';
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS));
        foreach ($it as $item) { if (!$item->isFile() || $item->isLink()) { continue; }
            $relative=substr($item->getPathname(),strlen($dir)+1);
            $bytes=(string)file_get_contents($item->getPathname());
            if ($incompatible && $relative==='desc.xml') { $bytes=preg_replace('~<MinimumP3>[^<]*</MinimumP3>~','<MinimumP3>99.0.0</MinimumP3>',$bytes); }
            $zip->addFromString('home/'.$relative,$bytes);
        }
        $zip->close();return (string)file_get_contents($file);
    };
    $homeVersion=trim((string)file_get_contents($source.'/var/modules/home/MODULE-VERSION'));
    $upload=static function(string $bytes,string $csrf)use($passwordedRequest,$auth,$homeVersion):array {
        $boundary='p3'.bin2hex(random_bytes(12));$body='';
        foreach (['module_action'=>'upload','csrf_token'=>$csrf] as $key=>$value) { $body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"".$key."\"\r\n\r\n".$value."\r\n"; }
        $body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"userfile\"; filename=\"P3-Accueil-".$homeVersion.".zip\"\r\nContent-Type: application/zip\r\n\r\n".$bytes."\r\n--".$boundary."--\r\n";
        return $passwordedRequest('/Admin-config-modules.html','POST',$body,['Content-Type: multipart/form-data; boundary='.$boundary,$auth[1]]);
    };
    $archive=$makeZip('home-install.zip');
    $installed=$upload($archive,$token[1]??'');
    $check($installed[0]===200,'Native module ZIP upload completed');
    $check($db->connection()->query("SELECT enabled FROM modules WHERE prefix='home'")->fetchColumn()==0,'Fresh installation leaves activation explicit');
    $db->connection()->exec("UPDATE modules SET enabled=1 WHERE prefix='home'");
    foreach ($home->categories() as $i=>$category) { $home->save(['kind'=>'articles','category_id'=>$category['id'],'layout'=>['feature','category','cards'][$i%3],'title'=>$category['name'],'enabled'=>1,'descendants'=>1,'weighted'=>1,'item_count'=>2,'position'=>$i],0); }
    // A real local raster exercises both article and category imagery.
    @mkdir($fixture.'/var/uploads/images',0770,true);
    copy($fixture.'/var/templates/six-cordes/assets/guitar-header.webp',$fixture.'/var/uploads/images/home-test.webp');
    $db->connection()->exec("UPDATE articles SET featured_image='var/uploads/images/home-test.webp' WHERE id=(SELECT MIN(id) FROM articles)");
    $db->connection()->exec("UPDATE home_sections SET image_path='var/uploads/images/home-test.webp',image_alt='Test category image' WHERE id=(SELECT MIN(id) FROM home_sections WHERE layout='category')");
    PortixSettings::write('home',['days'=>28,'exploration'=>50,'refresh_minutes'=>60,'tracking'=>true,'secret'=>str_repeat('x',64)],$fixture);
    $zoneCount=count($home->sections(true));
    $installed=$upload($archive,$token[1]??'');
    $check($installed[0]===200,'Native ZIP reinstall completed');
    $check($db->connection()->query("SELECT enabled FROM modules WHERE prefix='home'")->fetchColumn()==1,'Native reinstall preserves activation');
    $check(count($home->sections(true))===$zoneCount,'Native ZIP reinstall preserves editorial zones');
    $check(trim((string)file_get_contents($fixture.'/var/modules/home/MODULE-VERSION'))===$homeVersion,'Correct module package installed');
    $manifestHash=hash_file('sha256',$fixture.'/var/modules/home/desc.xml');
    $rejected=$upload($makeZip('home-incompatible.zip',true),$token[1]??'');
    $check(str_contains($rejected[1],'99.0.0') && hash_file('sha256',$fixture.'/var/modules/home/desc.xml')===$manifestHash,'Incompatible package rejected before replacing the installed module');
    foreach ($snapshots as $name=>$hash) { $check(hash_file('sha256',$fixture.'/'.$name)===$hash,'Installing ZIP leaves engine and theme unchanged: '.$name); }
    $response=$request('/');
    $check($response[0]===200 && str_contains($response[1],'data-home-slot'),'Public home renders');
    $phoneRule='@media(max-width:640px){.p3-home .home-thumbnail{display:none}}';
    $check(str_contains($response[1],'class="home-thumbnail"') && !str_contains($response[1],$phoneRule),'Home images are shown on phones by default');
    PortixSettings::write('home',['days'=>28,'exploration'=>50,'refresh_minutes'=>60,'tracking'=>true,'hide_mobile_images'=>true,'secret'=>str_repeat('x',64)],$fixture);
    $phoneless=$request('/');
    $check($phoneless[0]===200 && str_contains($phoneless[1],$phoneRule) && str_contains($phoneless[1],'class="home-thumbnail"'),'Hiding home images on phones keeps them on larger screens');
    PortixSettings::write('home',['days'=>28,'exploration'=>50,'refresh_minutes'=>60,'tracking'=>true,'secret'=>str_repeat('x',64)],$fixture);
    // 1.6.3 : image principale d'une actualité, du formulaire à l'accueil et aux partages.
    $home->save(['kind'=>'news','layout'=>'cards','title'=>'Actualités illustrées','enabled'=>1,'item_count'=>6,'position'=>200],0);
    $newsZone=(int)$db->connection()->lastInsertId();
    $form=$request('/Admin-news-new.html','GET','',$auth);
    $check($form[0]===200 && preg_match('/<input[^>]*name="featured_image"[^>]*data-p3-image-field/',$form[1])===1,'News form offers a main image');
    preg_match('/name="csrf_token" value="([^"]+)"/',$form[1],$newsToken);
    $newsPost=['csrf_token'=>$newsToken[1]??'','title'=>'Portes ouvertes','intro'=>'<p>Venez nous voir.</p>','content'=>'<p>Texte</p>','status'=>'published','featured_image'=>'https://exemple.org/a.webp'];
    $refused=$request('/Admin-news-new.html','POST',http_build_query($newsPost),$auth);
    $check($refused[0]===200 && str_contains($refused[1],'images d’un autre site') && str_contains($refused[1],'value="https://exemple.org/a.webp"') && $repos->news()->findPublishedBySlug('portes-ouvertes')===null,'External main image refused, input kept');
    $newsPost['featured_image']='var/uploads/images/home-test.webp';
    $check($request('/Admin-news-new.html','POST',http_build_query($newsPost),$auth)[0]===302,'News item with a main image saved');
    $newsItem=$repos->news()->findPublishedBySlug('portes-ouvertes');
    $check(($newsItem['featured_image']??'')==='var/uploads/images/home-test.webp','Main image stored');
    $check(str_contains($request('/Admin-news-edit-'.$newsItem['id'].'.html','GET','',$auth)[1],'name="featured_image" value="var/uploads/images/home-test.webp"'),'Main image shown again in the form');
    $check(preg_match('~<meta property="og:image" content="[^"]*var/uploads/images/home-test\.webp"~',$request('/portes-ouvertes.html')[1])===1,'Main image announced for sharing');
    $previewed=$request('/Admin-news-preview.html','POST',http_build_query($newsPost),$auth);
    preg_match('/^Location: (\S+)/mi',implode("\n",$previewed[2]),$previewUrl);
    $check(str_contains($request('/'.($previewUrl[1]??''),'GET','',$auth)[1],'home-test.webp'),'Preview uses the main image');
    $illustrated=$request('/');
    $check(preg_match('~<a class="home-thumbnail" href="portes-ouvertes\.html"[^>]*><img src="var/uploads/images/home-thumbs/[a-f0-9]{32}\.webp"~',$illustrated[1])===1,'Main image shown on the home page');
    $check(preg_match('~<a class="home-thumbnail" href="bienvenue~',$illustrated[1])===0,'A news item without a main image stays without a picture');
    $repos->news()->delete((int)$newsItem['id']);
    $db->connection()->exec('DELETE FROM home_sections WHERE id='.$newsZone); $home->clearCache();
    $check(!preg_grep('/^Set-Cookie:/i',$response[2]),'Initial measurement does not require a cookie');
    preg_match('/data-home-ticket="([^"]+)"/',$response[1],$match);$ticket=html_entity_decode($match[1]??'',ENT_QUOTES);
    preg_match('/data-home-slot="([^"]+)"/',$response[1],$slot);
    $event=['ticket'=>$ticket,'page'=>str_repeat('a',32),'events'=>[['kind'=>'page'],['kind'=>'visible','slot'=>$slot[1]],['kind'=>'click','slot'=>$slot[1]]]];
    $post=$request('/home-events.html','POST',json_encode($event),['Content-Type: application/json','Origin: '.$base]);
    $check($post[0]===204,'Same-origin event accepted including a nondefault port');
    $check(!preg_grep('/^Set-Cookie:/i',$post[2]),'Telemetry creates no session cookie');
    $request('/home-events.html','POST',json_encode($event),['Content-Type: application/json']);
    $check((int)$db->connection()->query('SELECT SUM(clicks) FROM analytics_home_metrics WHERE section_id>0')->fetchColumn()===1,'HTTP replay deduplicated');
    $bad=$event;$bad['ticket'].='bad';
    $check($request('/home-events.html','POST',json_encode($bad),['Content-Type: application/json'])[0]===422,'Bad signature rejected');
    $check($request('/home-events.html')[0]===405,'GET event refused');
    $anon=$request('/Admin-home.html');
    $check(in_array($anon[0],[200,403],true) && !str_contains($anon[1],'home_action'),'Anonymous cannot access composition controls');
    // A submission on the disposable site must create an administrator-only
    // dashboard alert, without introducing a persistent notification table.
    $reviewArticle = $db->connection()->query("SELECT id, status FROM articles WHERE status = 'published' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $check(is_array($reviewArticle), 'A published fixture article is available for review tests');
    $beforePending = (int) $db->connection()->query("SELECT COUNT(*) FROM articles WHERE status = 'pending'")->fetchColumn();
    $reviewId = (int) $reviewArticle['id'];
    $reviewChange = $db->connection()->prepare("UPDATE articles SET status = ? WHERE id = ?");
    $reviewChange->execute(['pending', $reviewId]);
    // 1.5.0 (G4) : un message non lu apparaît dans « À faire » et sur l'entrée « Messages reçus », pour l'administrateur seulement.
    (new Portix\Repository\ContactRepository($db->connection()))->createConversation('Visiteur','visiteur@example.test','Question','Bonjour');
    foreach (['admin','editor'] as $actor) {
        $login=$request('/login.html');
        preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$login[2]),$cookie);
        preg_match('/name="csrf_token" value="([^"]+)"/',$login[1],$token);
        $headers=['Content-Type: application/x-www-form-urlencoded','Cookie: '.($cookie[1]??'')];
        $logged=$request('/login.html','POST',http_build_query(['pseudo'=>$actor,'pass'=>'test-home-password','csrf_token'=>$token[1]??'']),$headers);
        if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi',implode("\n",$logged[2]),$cookie)) { $headers[1]='Cookie: '.$cookie[1]; }
        $dashboard = $request('/Admin.html', 'GET', '', $headers);
        $check($dashboard[0] === 200, 'Dashboard available to authenticated staff');
        $check(str_contains($dashboard[1], '1 message non lu')===($actor==='admin'), 'Only administrators see unread messages on the dashboard');
        $check(str_contains($dashboard[1], 'class="nav-badge"')===($actor==='admin'), 'Only administrators see the unread badge');
        $reviewLink = 'href="Admin-articles.html?state=pending"';
        if ($actor === 'admin') {
            $check(str_contains($dashboard[1], $reviewLink), 'Administrator sees review link from dashboard');
            $check(str_contains($dashboard[1], ($beforePending + 1) . ' article'), 'Dashboard displays the current review count');
        } else {
            $check(!str_contains($dashboard[1], $reviewLink), 'Editor never sees administrator review alert');
        }
        $configArea=$request('/Admin-configuration.html','GET','',$headers);
        if ($actor==='admin') {
            $check($configArea[0]===200, 'Configuration menu opens freely');
            $configPage=$request('/Admin-config.html','GET','',$headers);
            $check($configPage[0]===200, 'Configuration pages can be read without any password (1.5.0)');
        } else {
            $check($configArea[0]===403, 'Only administrators enter Configuration');
        }
        // 1.4.3 : Configuration est regroupée par tâche ; les réglages de l'accueil, le menu et le bas de page sont dans « Changer l'apparence ».
        $check(str_contains($configArea[1], 'href="Admin-configuration-presentation.html"')===($actor==='admin'), 'Only administrators find the appearance group in Configuration');
        $appearance=$request('/Admin-configuration-presentation.html','GET','',$headers);
        $check(str_contains($appearance[1], 'href="Admin-home-settings.html"')===($actor==='admin'), 'Only administrators find Home settings in Configuration');
        $management=$request('/Admin-management.html','GET','',$headers);
        $check($management[0]===($actor==='admin'?200:403), 'Only administrators enter Administration');
        $followPage=$request('/Admin-management-follow.html','GET','',$headers);
        $check(str_contains($followPage[1], 'href="Admin-home-report.html"')===($actor==='admin'), 'Only administrators find the Home results in Administration');
        $check(!str_contains($management[1], 'href="Admin-management-home.html"'), 'No Prepare-the-home group in Administration (1.5.0)');
        $check(str_contains($appearance[1], 'href="Admin-home.html"')===($actor==='admin'), 'Only administrators find Home composition in Configuration (1.5.0)');
        $oldHome=$request('/Admin-management-home.html','GET','',$headers);
        $check($oldHome[0]===($actor==='admin'?303:403), 'Former Prepare-the-home address redirects for administrators');
        $check(str_contains($appearance[1], 'href="Admin-menu.html"')===($actor==='admin'),
            'Main menu appears only in Configuration for administrators');
        $check(str_contains($appearance[1], 'href="Admin-footer.html"')===($actor==='admin'),
            'Footer menu appears only in Configuration for administrators');
        $check(!str_contains($management[1], 'href="Admin-menu.html"'),
            'Main menu absent from Administration');
        $check(!str_contains($management[1], 'href="Admin-footer.html"'),
            'Footer menu absent from Administration');
        foreach (['Admin-configuration-site.html', 'Admin-configuration-services.html'] as $entry) {
            $check(str_contains($configArea[1], 'href="' . $entry . '"') === ($actor === 'admin'), 'Configuration entry: '.$entry);
            $check(!str_contains($management[1], 'href="' . $entry . '"'), 'Entry absent from Administration: '.$entry);
        }
        foreach (['Admin-configuration-presentation.html', 'Admin-configuration-services.html', 'Admin-configuration-site.html', 'Admin-management-articles.html'] as $menuRoute) {
            $menu = $request('/' . $menuRoute, 'GET', '', $headers);
            $check($menu[0] === ($actor === 'admin' ? 200 : 403), 'Configuration menu permissions: ' . $menuRoute);
            $posted = $request('/' . $menuRoute, 'POST', '{}', [...$headers, 'Accept: application/json']);
            $check($posted[0] === ($actor === 'admin' ? 405 : 403), 'Configuration menu refuses POST: ' . $menuRoute);
            $check($request('/' . $menuRoute)[0] === 403, 'Anonymous configuration menu refused');
        }
        if ($actor === 'admin') {
            $check(substr_count($management[1], 'href="Admin-management-articles.html"') === 2, 'Article group appears once on page and once in sidebar');
            // 1.5.2 (G3) : la page d'espace montre toutes les fonctions sous leur groupe, avec une phrase.
            $check(str_contains($management[1], 'href="Admin-articles-categories.html"'), 'Category leaf is listed under its group on the workspace page');
            $check(str_contains($management[1], 'Ranger les articles par sujet.'), 'Workspace cards carry a one-line description');
            $articleMenu = $request('/Admin-management-articles.html', 'GET', '', $headers);
            $check(str_contains($articleMenu[1], '<h1>Organiser les articles</h1>'), 'Article management menu title');
            foreach (['categories', 'series', 'order'] as $action) {
                $check(str_contains($articleMenu[1], 'href="Admin-articles-' . $action . '.html"'), 'Existing article action linked: ' . $action);
                $leaf = $request('/Admin-articles-' . $action . '.html', 'GET', '', $headers);
                $check($leaf[0] === 200 && str_contains($leaf[1], 'href="Admin-management-articles.html"'), 'Article leaf returns to group: ' . $action);
            }
            $check($request('/Admin-management-module-missing.html', 'GET', '', $headers)[0] === 404, 'Unknown management menu returns 404');
        }
        if ($actor === 'admin') {
            // 1.5.0 (G4) : composer l'accueil est dans « Présenter le site », ses résultats dans « Suivre le site ».
            $document = new DOMDocument();
            @$document->loadHTML($appearance[1]);
            $labels = [];
            foreach ((new DOMXPath($document))->query('//main//a[contains(@class,"management-card")]/strong') as $card) { $labels[] = trim($card->textContent); }
            $check(in_array('Composer l’accueil', $labels, true), 'Home composition is a card of the Prepare-the-site group');
            $document = new DOMDocument();
            @$document->loadHTML($followPage[1]);
            $labels = [];
            foreach ((new DOMXPath($document))->query('//main//a[contains(@class,"management-card")]/strong') as $card) { $labels[] = trim($card->textContent); }
            $check(in_array('Voir les résultats de l’accueil', $labels, true), 'Home results are a card of the Follow-the-site group');
            $composer = $request('/Admin-home.html', 'GET', '', $headers);
            $check(str_contains($composer[1], 'href="Admin-home-report.html"'), 'Composition links to the results');
            $report = $request('/Admin-home-report.html', 'GET', '', $headers);
            $check(str_contains($report[1], 'href="Admin-home.html"'), 'Results link to the composition');
            $check($request('/Admin-configuration-module-missing.html', 'GET', '', $headers)[0] === 404,
                'Unknown configuration module is not a menu');
            $leaf = $request('/Admin-home-settings.html', 'GET', '', $headers);
            $check($leaf[0] === 200 && str_contains($leaf[1], 'Admin-home-settings.html'), 'Home settings remain directly accessible in Configuration');
        }
        foreach (['Admin-config-modules.html', 'Admin-modmgr.html'] as $managerRoute) {
            $manager = $request('/'.$managerRoute, 'GET', '', $headers);
            $check($manager[0]===($actor==='admin'?200:403), 'Module manager permissions: '.$managerRoute);
            if ($actor === 'admin') {
                $check(str_contains($manager[1], 'action="Admin-config-modules.html"'), 'Module forms use the Configuration route');
            }
        }
        foreach (['menu','footer'] as $structural) {
            $check($request('/Admin-'.$structural.'.html','GET','',$headers)[0]===($actor==='admin'?200:403), 'Structural menu GET restricted to administrators');
            if ($actor==='editor') {
                $check($request('/Admin-'.$structural.'.html','POST',http_build_query(['csrf_token'=>'invalid']),$headers)[0]===403, 'Structural menu POST restricted to administrators');
            }
        }
        $actorRequest=p3PasswordedRequest($request,'test-home-password');
        $composition=$request('/Admin-home.html','GET','',$headers);
        $check($composition[0]===($actor==='admin'?200:403), 'Only administrators can compose Home');
        $count=count($home->sections(true));
        if ($actor==='admin') {
            $check(str_contains($composition[1],'home_action'), 'Home composition controls available to administrators');
            preg_match('/name="csrf_token" value="([^"]+)"/',$composition[1],$token);
            $check($actorRequest('/Admin-home.html','POST',http_build_query(['home_action'=>'delete','id'=>1,'confirm_delete'=>1,'csrf_token'=>'wrong']),$headers)[0]===403,'Invalid CSRF refused');
            $check(count($home->sections(true))===$count,'CSRF leaves zones intact');
            $save=['csrf_token'=>$token[1]??'','home_action'=>'save','kind'=>'text','layout'=>'text','title'=>'Test '.$actor,'body'=>'Safe text','enabled'=>1,'position'=>50];
            $check($actorRequest('/Admin-home.html','POST',http_build_query($save),$headers)[0]===200,'Administrator can save a zone');
            $check(count($home->sections(true))===$count+1,'Zone persisted');
            $draft=$home->sections(true);
            foreach ($draft as &$zone) { foreach (['enabled','descendants','weighted'] as $flag) { if (!$zone[$flag]) { unset($zone[$flag]); } } } unset($zone);
            $draft[0]['title']='UNPUBLISHED PREVIEW';
            $before=$home->sections(true);
            $previewPost=['csrf_token'=>$token[1]??'','home_action'=>'preview','sections'=>json_encode($draft)];
            $previewResponse=$request('/Admin-home.html','POST',http_build_query($previewPost),$headers);
            $previewJson=json_decode($previewResponse[1],true);
            $check($previewResponse[0]===200 && ($previewJson['ok']??false) && str_contains($previewJson['html'],'UNPUBLISHED PREVIEW'),'Draft is rendered before publication');
            $check($home->sections(true)===$before,'Preview rolls back every zone change');
            $draft=array_reverse($draft); $previewPost['sections']=json_encode($draft); $previewPost['home_action']='publish';
            $publishResponse=$actorRequest('/Admin-home.html','POST',http_build_query($previewPost),$headers);
            $check($publishResponse[0]===200 && (json_decode($publishResponse[1],true)['ok']??false),'Whole composition is published atomically');
            $check(array_column($home->sections(true),'id')===array_column($draft,'id'),'Published order follows the draft');
            $invalid=$draft; $invalid[0]['kind']='invalid'; $previewPost['sections']=json_encode($invalid);
            $before=$home->sections(true);
            $check($actorRequest('/Admin-home.html','POST',http_build_query($previewPost),$headers)[0]===422,'Invalid draft refused');
            $check($home->sections(true)===$before,'Failed publication preserves all zones');

        } else {
            $check(!str_contains($composition[1],'home_action'), 'No Home controls in denied editor response');
            $save=['csrf_token'=>'invalid','home_action'=>'save','kind'=>'text','layout'=>'text','title'=>'Denied editor','body'=>'Must not persist','enabled'=>1,'position'=>50];
            $check($request('/Admin-home.html','POST',http_build_query($save),$headers)[0]===403, 'Editor cannot save a Home zone by direct POST');
            $check(count($home->sections(true))===$count, 'Rejected editor POST leaves Home unchanged');
            foreach (['preview','publish'] as $action) { $check($request('/Admin-home.html','POST',http_build_query(['home_action'=>$action,'sections'=>'[]','csrf_token'=>'invalid']),$headers)[0]===403,'Editor cannot preview or publish composition'); }
        }
        foreach (['settings','report'] as $view) { $check($request('/Admin-home-'.$view.'.html','GET','',$headers)[0]===($actor==='admin'?200:403),'Settings/reports permissions'); }
        $staffHome=$request('/','GET','',$headers);
        $check(!str_contains($staffHome[1],'home/assets/home.js'),'Staff measurement excluded');
    }
    $reviewChange->execute([(string) $reviewArticle['status'], $reviewId]);
    $dashboardAfterReview = $request('/Admin.html', 'GET', '', $auth);
    $check($dashboardAfterReview[0] === 200, 'Administrator dashboard remains available after relecture');
    $check(str_contains($dashboardAfterReview[1], 'href="Admin-articles.html?state=pending"') === ($beforePending > 0),
        'Dashboard alert disappears when the last request is handled');
    // The preceding HTTP exercises may generate real minimal measurements.
    // Reset only this isolated fixture so the empty-dashboard assertion remains
    // deterministic across PHP versions and request timings.
    $db->connection()->exec('DELETE FROM analytics_v2_counts');
    $db->connection()->exec('DELETE FROM analytics_v2_daily');
    $empty = $request('/Admin-insights.html', 'GET', '', $auth);
    $check($empty[0] === 200 && str_contains($empty[1], 'Aucune mesure sur cette période.'),
        'Empty dashboard is readable (HTTP ' . $empty[0]
        . ', has expected text: ' . (str_contains($empty[1], 'Aucune mesure sur cette période.') ? 'yes' : 'no')
        . ', body bytes: ' . strlen($empty[1]) . ')');
    PortixSettings::write('insights', ['mode' => 'daily'], $fixture);
    $slug = $db->connection()->query("SELECT slug FROM articles WHERE status = 'published' ORDER BY id LIMIT 1")->fetchColumn();
    $articleUrl = '/' . $slug . '.html';
    // Articles 1.5.0: author and dates under the title, then hidden by the display settings.
    $publicArticle = $request($articleUrl . '?ug_audit=1');
    $check($publicArticle[0] === 200 && str_contains($publicArticle[1], 'class="article-byline"') && str_contains($publicArticle[1], 'Publié le <time datetime="'),
        'Public article shows the byline under its title');
    $db->connection()->exec("INSERT INTO article_settings (setting_key, setting_value) VALUES ('show_author','0'),('show_published','0'),('show_updated','0') ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value");
    $check(!str_contains($request($articleUrl . '?ug_audit=1')[1], 'class="article-byline"'), 'Byline hidden when every part is disabled');
    $db->connection()->exec("DELETE FROM article_settings WHERE setting_key IN ('show_author','show_published','show_updated')");
    // Saving a published article: the "signal update" box is offered ticked; unticked, the
    // reader-facing date stays empty; ticked, it is recorded apart from updated_at.
    $articleId = (int) $db->connection()->query("SELECT id FROM articles WHERE slug = " . $db->connection()->quote((string) $slug))->fetchColumn();
    $formFields = static function (string $html): array {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $fields = [];
        foreach ((new DOMXPath($dom))->query('//form[.//input[@name="signal_update"]]//*[@name]') as $node) {
            $name = $node->getAttribute('name');
            if ($node->nodeName === 'input' && in_array($node->getAttribute('type'), ['checkbox', 'radio'], true)) {
                if ($node->hasAttribute('checked')) { $fields[] = [$name, $node->getAttribute('value')]; }
            } elseif ($node->nodeName === 'select') {
                foreach ($node->getElementsByTagName('option') as $option) { if ($option->hasAttribute('selected')) { $fields[] = [$name, $option->getAttribute('value')]; } }
            } elseif ($node->nodeName === 'textarea') {
                $fields[] = [$name, $node->textContent];
            } elseif ($node->nodeName === 'input' && !in_array($node->getAttribute('type'), ['submit', 'button', 'file'], true)) {
                $fields[] = [$name, $node->getAttribute('value')];
            }
        }
        return $fields;
    };
    $encode = static fn (array $fields): string => implode('&', array_map(static fn (array $f): string => rawurlencode($f[0]) . '=' . rawurlencode($f[1]), $fields));
    $editPage = $request('/Admin-articles-edit-' . $articleId . '.html', 'GET', '', $auth);
    $check($editPage[0] === 200 && preg_match('/name="signal_update" value="1" checked/', $editPage[1]) === 1, 'Published article form offers the ticked update box');
    $fields = array_values(array_filter($formFields($editPage[1]), static fn (array $f): bool => $f[0] !== 'signal_update' && $f[0] !== 'submit_review'));
    $request('/Admin-articles-edit-' . $articleId . '.html', 'POST', $encode($fields), array_merge($auth, ['Content-Type: application/x-www-form-urlencoded']));
    $check($db->connection()->query('SELECT content_updated_at FROM articles WHERE id = ' . $articleId)->fetchColumn() === null, 'Unticked save records no reader-facing update');
    $editPage = $request('/Admin-articles-edit-' . $articleId . '.html', 'GET', '', $auth);
    $request('/Admin-articles-edit-' . $articleId . '.html', 'POST', $encode($formFields($editPage[1])), array_merge($auth, ['Content-Type: application/x-www-form-urlencoded']));
    $check((string) $db->connection()->query('SELECT content_updated_at FROM articles WHERE id = ' . $articleId)->fetchColumn() !== '', 'Ticked save records the reader-facing update');
    $db->connection()->exec('UPDATE articles SET content_updated_at = NULL WHERE id = ' . $articleId);
    // 1.5.4 : le texte posé par le contrôleur n'est plus écrasé par les textes de langue (Y1/R1).
    $listPage = $request('/Admin-articles.html', 'GET', '', $auth);
    $check($listPage[0] === 200 && str_contains($listPage[1], 'Mettre à la corbeille')
        && !str_contains($listPage[1], 'Vous allez supprimer définitivement'),
        'Article delete dialog announces the trash instead of a permanent deletion');
    $menuPage = $request('/Admin-articles-menu.html', 'GET', '', $auth);
    $check($menuPage[0] === 200 && str_contains($menuPage[1], 'name="show_author" value="1" checked'), 'Display settings shown in Configuration');
    $db->connection()->exec('DELETE FROM analytics_v2_counts');
    $db->connection()->exec('DELETE FROM analytics_v2_daily');
    $visitor = ['User-Agent: Firefox test visitor', 'Referer: https://example.test/path?private=1'];
    $restartServer = static function () use (&$server, $address, $fixture, $request, $check): void {
        if (is_resource($server)) {
            proc_terminate($server);
            proc_close($server);
        }
        $server = proc_open(
            [...(getenv('P3_DEBUG_GDB') ? ['gdb','-q','-batch','-ex','handle SIGPIPE nostop noprint pass','-ex','run','-ex','bt 25','-ex','kill','--args'] : []),PHP_BINARY,'-S',$address,'-t',$fixture,$fixture.'/router.php'],
            [['pipe','r'],['file',$fixture.'/server.log','a'],['file',$fixture.'/server.log','a']],
            $browserPipes,$fixture
        );
        $check(is_resource($server), 'Fresh browser fixture server starts');
        fclose($browserPipes[0]);
        $ready = false;
        for ($attempt=0; $attempt<30; $attempt++) {
            usleep(100000);
            $response = $request('/', 'HEAD');
            if ($response[0] === 200) { $ready = true; break; }
        }
        $check($ready, 'Fresh browser fixture server is ready');
    };
    $restartServer();
    $first = $request('/', 'GET', '', $visitor);
    $unexpectedCookies = array_values(preg_grep('/^Set-Cookie:/i', $first[2]) ?: []);
    $check($first[0] === 200 && $unexpectedCookies === [],
        'Daily fingerprint sets no cookie (HTTP ' . $first[0]
        . ', cookie headers: ' . count($unexpectedCookies)
        . ', response path: /; cookie names: '
        . implode(', ', array_map(static function (string $header): string {
            return preg_replace('/^Set-Cookie:\s*([^=;]+).*/i', '$1', $header) ?? '';
        }, $unexpectedCookies)) . ')');
    $check($request($articleUrl . '?ug_audit=0', 'GET', '', [...$visitor, 'X-UG-Audit: 0'])[0] === 200, 'Public article is measurable with inactive audit markers');
    $request($articleUrl, 'GET', '', ['User-Agent: Googlebot']);
    $request($articleUrl . '?utm_source=chatgpt.com', 'GET', '', ['User-Agent: Mozilla/5.0 (compatible; Claude-User/1.0; +claude-user@anthropic.com)']);
    $check($request($articleUrl, 'GET', '', ['User-Agent: UniversGuitare-Audit/1.0'])[0] === 200, 'Audit agent can read the article');
    $check($request($articleUrl, 'GET', '', [...$visitor, 'X-UG-Audit: 1'])[0] === 200, 'Audit header can read the article');
    $check($request($articleUrl . '?ug_audit=1', 'GET', '', $visitor)[0] === 200, 'Audit query can read the article');
    $request($articleUrl, 'GET', '', [...$visitor, 'DNT: 1']);
    $request('/does-not-exist-test.html', 'GET', '', $visitor);
    $request($articleUrl, 'HEAD', '', $visitor);
    $request($articleUrl, 'GET', '', [...$visitor, ...$auth]);
    $check((int) $db->connection()->query('SELECT SUM(views) FROM analytics_v2_daily')->fetchColumn() === 2, 'Only valid anonymous views counted');
    $check((int) $db->connection()->query('SELECT SUM(visitors) FROM analytics_v2_daily')->fetchColumn() === 1, 'Same-day return deduplicated');
    $check($db->connection()->query("SELECT dimension FROM analytics_v2_counts WHERE kind = 'entry'")->fetchColumn() === '/', 'First entry preserved');
    $check($db->connection()->query("SELECT dimension FROM analytics_v2_counts WHERE kind = 'article'")->fetchColumn() === $slug, 'Canonical article slug measured');
    $check($db->connection()->query("SELECT dimension FROM analytics_v2_counts WHERE kind = 'referrer'")->fetchColumn() === 'example.test', 'Referrer stored as host only');
    $check($db->connection()->query("SELECT dimension FROM analytics_v2_counts WHERE kind = 'source'")->fetchColumn() === 'site', 'Referrer classified as another site');
    $robotKinds = $db->connection()->query("SELECT dimension, total FROM analytics_v2_counts WHERE kind = 'robot' ORDER BY dimension")->fetchAll(PDO::FETCH_KEY_PAIR);
    $check($robotKinds == ['ai-user' => 1, 'search' => 1], 'Robots and AI agents counted apart by type');
    $check($db->connection()->query("SELECT COUNT(*) FROM analytics_v2_counts WHERE kind = 'utm'")->fetchColumn() == 0, 'AI agent utm_source never counted as a reader source');
    $check((int) $db->connection()->query("SELECT SUM(total) FROM analytics_v2_counts WHERE kind = 'robot_page' AND dimension LIKE 'ai-user|%'")->fetchColumn() === 1, 'Page read by an AI agent recorded');
    $dashboard = $request('/Admin-insights.html', 'GET', '', $auth);
    $check($dashboard[0] === 200 && str_contains($dashboard[1], 'Pages par visiteur journalier estimé') && str_contains($dashboard[1], '2,00'), 'New dashboard displays the daily ratio');
    $check(str_contains($dashboard[1], 'class="insights-chart"') && str_contains($dashboard[1], 'class="insights-daily-views" max="2" value="2"')
        && str_contains($dashboard[1], 'class="insights-daily-visitors" max="2" value="1"'),
        'Daily chart displays both measures on a common scale');
    $check(str_contains($dashboard[1], 'Robots et assistants d’IA') && str_contains($dashboard[1], 'IA consultant une page pour un utilisateur')
        && str_contains($dashboard[1], 'Provenance des visiteurs') && str_contains($dashboard[1], 'Autre site'),
        'Dashboard displays sources and robot passages');
    $chartStyles = $request('/var/modules/insights/assets/daily-chart.css?v=2.0.2');
    $check($chartStyles[0] === 200 && str_contains($chartStyles[1], '.insights-daily-visitors'), 'Chart stylesheet is served');
    $csv = $request('/Admin-insights-export.html', 'GET', '', $auth);
    $check($csv[0] === 200 && str_contains($csv[1], 'visiteurs_journaliers_estimes') && str_contains($csv[1], ';2;1')
        && str_contains($csv[1], 'date_utc;mesure;element;titre;total') && str_contains($csv[1], ';robot;ai-user;;1'),
        'CSV exports daily aggregates and per-day details');
    // 1.5.5 : un clic marqué (utm de partage), un fbclid seul ou la signature du navigateur intégré
    // classent le visiteur en « Réseau social : Facebook », sans créer de page distincte.
    $socialCases = [
        'utm de partage' => [$articleUrl . '?utm_source=facebook&utm_medium=social&utm_campaign=partage', 'Firefox utm', 'facebook / social / partage'],
        'fbclid seul' => [$articleUrl . '?fbclid=IwZXh0bgNhZW0CMTEAAR0', 'Chrome fbclid', null],
        'navigateur intégré' => [$articleUrl, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/493.0.0.45.103]', null],
    ];
    foreach ($socialCases as $label => [$socialPath, $socialAgent, $socialUtm]) {
        $db->connection()->exec('DELETE FROM analytics_v2_counts');
        $db->connection()->exec('DELETE FROM analytics_v2_seen');
        $socialResponse = $request($socialPath, 'GET', '', ['User-Agent: ' . $socialAgent]);
        $check($socialResponse[0] === 200, 'Page marquée lisible : ' . $label);
        $socialRows = $db->connection()->query("SELECT kind, dimension FROM analytics_v2_counts WHERE kind IN ('source','social','utm','entry','article')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $check(($socialRows['source'] ?? '') === 'social' && ($socialRows['social'] ?? '') === 'facebook',
            'Visiteur classé Réseau social : Facebook (' . $label . ')');
        $check(($socialRows['utm'] ?? null) === $socialUtm, 'Libellé de campagne attendu (' . $label . ')');
        $check(($socialRows['article'] ?? '') === $slug && !str_contains((string) ($socialRows['entry'] ?? ''), '?'),
            'Les paramètres ne créent pas de page distincte (' . $label . ')');
    }
    $db->connection()->exec('DELETE FROM analytics_v2_counts');
    $db->connection()->exec('DELETE FROM analytics_v2_seen');
    $visitorsBefore = (int) $db->connection()->query('SELECT COALESCE(SUM(visitors), 0) FROM analytics_v2_daily')->fetchColumn();
    $request($articleUrl, 'GET', '', ['User-Agent: WhatsApp/2.24.20.85 A']);
    $check((int) $db->connection()->query('SELECT COALESCE(SUM(visitors), 0) FROM analytics_v2_daily')->fetchColumn() === $visitorsBefore,
        'Un aperçu de lien WhatsApp ne compte pas comme visiteur');
    echo "Statistiques HTTP : empreinte quotidienne, exclusions, robots et IA, provenance, article, entrée, référent et export vérifiés.\n";

    $searchFile = $fixture . '/var/modules/search/data/search.sqlite';
    if (!is_dir(dirname($searchFile))) {
        mkdir(dirname($searchFile), 0770, true);
    }
    file_put_contents($searchFile, 'index SQLite endommagé');
    $searchLock = fopen($searchFile . '.rebuild.lock', 'c');
    $check(is_resource($searchLock) && flock($searchLock, LOCK_EX), 'Search rebuild lock acquired');
    try {
        $publicSearch = $request('/search.html?q=Installation');
        $check($publicSearch[0] === 200 && str_contains($publicSearch[1], 'class="search-result-count"')
            && !str_contains($publicSearch[1], 'Recherche en mode compatibilité'),
            'Public search returns results without exposing index failure');
    } finally {
        fclose($searchLock);
    }
    $publicSearch = $request('/search.html?q=Installation');
    $check($publicSearch[0] === 200 && str_contains($publicSearch[1], 'class="search-result-count"')
       ,
        'Next public search returns results and repairs the derived index');

    if (in_array('--browser',$argv,true)) {
        // Start Chromium against a fresh HTTP process, not the fixture server
        // already used for dozens of PHP integration requests. The same
        // isolated SQLite fixture is retained; no assertions are skipped.
        $restartServer();
        if (getenv('P3_MEASURE_RENDERING') === '1') {
            require $source . '/tools/measure_request_rendering.php';
            measureRequestRendering($fixture, $articleUrl, $auth, $request);
        }
        putenv('HOME_TEST_URL='.$base);
        passthru('node '.escapeshellarg($source.'/tools/test_home_browser.cjs'),$exit);
        $check($exit===0,'Browser validation');
    }
    $db->connection()->exec("UPDATE modules SET enabled=0 WHERE prefix='home'");
    $check($request('/')[0]===404 && $request('/home-events.html','POST',json_encode($event),['Content-Type: application/json'])[0]===404,'Disabled module does not render or collect');
    $check($request('/Admin-configuration-module-home.html', 'GET', '', $auth)[0] === 404,
        'Disabled module menu is not accessible to the administrator');
    echo "Accueil HTTP : public, rôles, CSRF, persistance, signature, port local et absence de nouveau cookie : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR,$error->getMessage()."\n");
    if (is_resource($server)) {
        $serverState = proc_get_status($server);
        fwrite(STDERR, 'Fixture PHP server running: '
            . (($serverState['running'] ?? false) ? 'yes' : 'no')
            . ', exit code: ' . ($serverState['exitcode'] ?? 'unknown')
            . ', signal: ' . (($serverState['signaled'] ?? false) ? $serverState['termsig'] : 'none') . "\n");
    }
    if (is_file($fixture.'/server.log')) { fwrite(STDERR,substr((string)file_get_contents($fixture.'/server.log'),-(getenv('P3_DEBUG_GDB') ? 12000 : 2400))); }
    $status=1;
} finally {
    if (is_resource($server)) { proc_terminate($server);proc_close($server); }
    $home=null;$db?->close();
    if (is_dir($fixture)) { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach ($it as $file) { $file->isDir()?@rmdir($file->getPathname()):@unlink($file->getPathname()); }@rmdir($fixture); }
}

exit($status);
